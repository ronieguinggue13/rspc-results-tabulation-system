<?php

namespace App\Services\Tabulation;

use App\Models\Contest;
use App\Models\PhaseCode;
use DomainException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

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

    private function phaseCodeForContestant(\App\Models\Contestant $contestant, int $phase, int $suffix): string
    {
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
