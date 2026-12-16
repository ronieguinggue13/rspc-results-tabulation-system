<?php

namespace App\Services\Tabulation;

use App\Models\Contest;
use App\Models\Contestant;
use App\Models\PhaseCode;
use DomainException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PhaseCodeGenerator
{
    private const MAX_SUFFIX = 60;

    /**
     * @return Collection<int, PhaseCode>
     */
    public function generateForContest(Contest $contest): Collection
    {
        return DB::transaction(function () use ($contest): Collection {
            $contest = Contest::query()
                ->with('category')
                ->lockForUpdate()
                ->findOrFail($contest->getKey());
            $contestants = $contest->contestants()
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($contestants->count() > self::MAX_SUFFIX) {
                throw new DomainException(
                    "Contest {$contest->id} has more than ".self::MAX_SUFFIX.' entries; phase codes cannot be unique.'
                );
            }

            $phases = $contest->category->type === 'individual' ? [1, 2, 3] : [1];

            foreach ($phases as $phase) {
                $existingCodes = PhaseCode::query()
                    ->where('contest_id', $contest->id)
                    ->where('phase', $phase)
                    ->whereIn('contestant_id', $contestants->modelKeys())
                    ->get()
                    ->keyBy('contestant_id');
                $missingContestants = $contestants->reject(
                    static fn ($contestant): bool => $existingCodes->has($contestant->id)
                );
                $usedSuffixes = $existingCodes->pluck('suffix')->map(
                    static fn ($suffix): int => (int) $suffix
                )->all();
                $availableSuffixes = array_values(array_diff(range(1, self::MAX_SUFFIX), $usedSuffixes));

                if ($missingContestants->count() > count($availableSuffixes)) {
                    throw new DomainException(
                        "Contest {$contest->id}, phase {$phase} has exhausted its phase-code range."
                    );
                }

                $suffixes = $this->shuffle($availableSuffixes);

                foreach ($missingContestants->values() as $index => $contestant) {
                    $suffix = $suffixes[$index];

                    PhaseCode::create([
                        'contest_id' => $contest->id,
                        'contestant_id' => $contestant->id,
                        'phase' => $phase,
                        'suffix' => $suffix,
                        'code' => $this->phaseCodeForContestant($contestant, $phase, $suffix),
                    ]);
                }
            }

            return PhaseCode::query()
                ->where('contest_id', $contest->id)
                ->orderBy('phase')
                ->orderBy('contestant_id')
                ->get();
        });
    }

    /**
     * @return Collection<int, PhaseCode>
     */
    public function regeneratePhaseForContest(Contest $contest, int $phase): Collection
    {
        return DB::transaction(function () use ($contest, $phase): Collection {
            $contest = Contest::query()
                ->with('category')
                ->lockForUpdate()
                ->findOrFail($contest->getKey());

            if ($contest->category->type === 'school_paper') {
                throw ValidationException::withMessages([
                    'phase' => 'School-paper blind codes are shared across events and cannot be reassigned for one event.',
                ]);
            }

            if (in_array($contest->status, ['locked', 'published'], true)) {
                throw ValidationException::withMessages([
                    'contest' => 'Blind codes cannot be reassigned after the contest is locked or published.',
                ]);
            }

            $validPhases = $contest->category->type === 'individual' ? [1, 2, 3] : [1];
            if (! in_array($phase, $validPhases, true)) {
                throw ValidationException::withMessages([
                    'phase' => 'Blind codes are not available for this contest phase.',
                ]);
            }

            $contestants = $contest->contestants()
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($contestants->count() > self::MAX_SUFFIX) {
                throw new DomainException(
                    "Contest {$contest->id} has more than ".self::MAX_SUFFIX.' entries; phase codes cannot be unique.'
                );
            }

            $scorePhases = $contest->category->type === 'individual' ? [$phase] : [0, $phase];
            $hasScoringData = $contest->scores()->whereIn('phase_key', $scorePhases)->exists()
                || $contest->phaseResults()->where('phase', $phase)->exists()
                || $contest->phaseVerifications()->where('phase', $phase)->exists()
                || $contest->contestants()
                    ->where(fn ($query) => $query
                        ->whereHas('timeRecord')
                        ->orWhereHas('finalResult'))
                    ->exists();
            if ($hasScoringData) {
                throw ValidationException::withMessages([
                    'phase' => 'Blind codes cannot be reassigned after scoring or result records exist for the contest.',
                ]);
            }

            $existingCodes = PhaseCode::query()
                ->where('contest_id', $contest->id)
                ->where('phase', $phase)
                ->get()
                ->keyBy('contestant_id');

            $shift = random_int(1, self::MAX_SUFFIX - 1);
            $newSuffixes = [];
            $usedSuffixes = [];

            foreach ($contestants as $contestant) {
                $existingCode = $existingCodes->get($contestant->id);
                if ($existingCode === null) {
                    continue;
                }

                $suffix = (((int) $existingCode->suffix - 1 + $shift) % self::MAX_SUFFIX) + 1;
                $newSuffixes[$contestant->id] = $suffix;
                $usedSuffixes[$suffix] = true;
            }

            $availableSuffixes = array_values(array_diff(range(1, self::MAX_SUFFIX), array_keys($usedSuffixes)));
            $availableSuffixes = $this->shuffle($availableSuffixes);

            foreach ($contestants as $contestant) {
                if (! isset($newSuffixes[$contestant->id])) {
                    $newSuffixes[$contestant->id] = array_pop($availableSuffixes);
                }
            }

            PhaseCode::query()
                ->where('contest_id', $contest->id)
                ->where('phase', $phase)
                ->delete();

            if ($contest->category->type === 'group') {
                foreach ($contestants as $contestant) {
                    $contestant->update(['pen_name' => (string) Str::uuid()]);
                }
            }

            foreach ($contestants as $contestant) {
                $suffix = $newSuffixes[$contestant->id];
                $code = $this->phaseCodeForContestant($contestant, $phase, $suffix);
                PhaseCode::query()->create([
                    'contest_id' => $contest->id,
                    'contestant_id' => $contestant->id,
                    'phase' => $phase,
                    'suffix' => $suffix,
                    'code' => $code,
                ]);
                if ($contest->category->type === 'group') {
                    $contestant->update(['pen_name' => $code]);
                }
            }

            return PhaseCode::query()
                ->where('contest_id', $contest->id)
                ->where('phase', $phase)
                ->orderBy('contestant_id')
                ->get();
        });
    }

    private function phaseCodeForContestant(Contestant $contestant, int $phase, int $suffix): string
    {
        if ($contestant->school_paper_id !== null && $phase === 1) {
            return $contestant->schoolPaper()->firstOrFail()->blind_code;
        }

        $registrationId = (string) $contestant->registration_id;
        $letterCode = str_contains($registrationId, '-')
            ? substr($registrationId, 0, (int) strpos($registrationId, '-'))
            : 'RSPC';

        return sprintf('P%d-%s-%04d', $phase, strtoupper($letterCode), $suffix);
    }

    private function shuffle(array $values): array
    {
        for ($index = count($values) - 1; $index > 0; $index--) {
            $swapIndex = random_int(0, $index);
            [$values[$index], $values[$swapIndex]] = [$values[$swapIndex], $values[$index]];
        }

        return $values;
    }
}
