<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Contest;
use App\Models\ContestCategory;
use App\Models\Judge;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EventWideJudgeAssignmentService
{
    public function assign(array $judgeIds, int $userId, string $ip): array
    {
        return DB::transaction(function () use ($judgeIds, $userId, $ip): array {
            $this->lockSettings();
            foreach ($judgeIds as $judgeId) {
                if (! DB::table('event_wide_judges')->where('judge_id', $judgeId)->exists()) {
                    DB::table('event_wide_judges')->insert([
                        'judge_id' => $judgeId,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $this->auditPolicy($judgeId, $userId, $ip, 'enabled_event_wide_judge');
                }
            }

            $added = 0;
            $skipped = 0;
            $contests = Contest::query()->with('category')->orderBy('id')->lockForUpdate()->get();
            foreach ($contests as $contest) {
                $result = $this->assignToContest($contest, $judgeIds, $userId, $ip);
                $added += $result['added'];
                $skipped += $result['skipped'];
            }

            return ['added' => $added, 'skipped' => $skipped];
        });
    }

    public function assignToNewContest(Contest $contest): void
    {
        DB::transaction(function () use ($contest): void {
            $this->lockSettings();
            $judgeIds = DB::table('event_wide_judges')->pluck('judge_id')->all();
            if ($judgeIds !== []) {
                $this->assignToContest($contest, $judgeIds, null, null);
            }
        });
    }

    public function assignToCategory(ContestCategory $category, array $judgeIds, int $userId, string $ip): array
    {
        return $this->assignToCategories([$category->id], $judgeIds, $userId, $ip);
    }

    public function assignToCategories(array $categoryIds, array $judgeIds, int $userId, string $ip): array
    {
        return DB::transaction(function () use ($categoryIds, $judgeIds, $userId, $ip): array {
            $contests = Contest::query()->whereIn('category_id', $categoryIds)
                ->with('category')->orderBy('id')->lockForUpdate()->get();

            if (array_diff($categoryIds, $contests->pluck('category_id')->unique()->all()) !== []) {
                throw ValidationException::withMessages([
                    'category' => 'An event has no contest configurations to assign.',
                ]);
            }

            $added = 0;
            $skipped = 0;
            foreach ($contests as $contest) {
                $result = $this->assignToContest($contest, $judgeIds, $userId, $ip, 'assigned_event_judges');
                $added += $result['added'];
                $skipped += $result['skipped'];
            }

            return ['added' => $added, 'skipped' => $skipped];
        });
    }

    public function stopFutureAssignments(Judge $judge, int $userId, string $ip): bool
    {
        return DB::transaction(function () use ($judge, $userId, $ip): bool {
            $this->lockSettings();
            $deleted = DB::table('event_wide_judges')->where('judge_id', $judge->id)->delete();
            if ($deleted === 0) {
                return false;
            }

            $this->auditPolicy($judge->id, $userId, $ip, 'disabled_event_wide_judge');

            return true;
        });
    }

    private function lockSettings(): void
    {
        // Serialize policy changes with automatic assignment when contests are created.
        DB::table('event_wide_assignment_settings')->where('id', 1)->lockForUpdate()->firstOrFail();
    }

    private function assignToContest(Contest $contest, array $judgeIds, ?int $userId, ?string $ip, string $action = 'assigned_event_wide_judges'): array
    {
        $contest->loadMissing('category');
        // A locking read avoids a stale verification snapshot after waiting for the contest lock.
        $contest->setRelation('phaseVerifications', $contest->phaseVerifications()->lockForUpdate()->get());
        $phases = $contest->category->type === 'individual' ? $contest->individualPhases() : [null];
        $assignments = DB::table('contest_judge')->where('contest_id', $contest->id)->lockForUpdate()->get(['judge_id', 'phase']);
        $existing = $assignments->mapWithKeys(fn ($row): array => [$row->judge_id.'|'.($row->phase ?? 0) => true]);
        $added = [];
        $skipped = 0;

        foreach ($judgeIds as $judgeId) {
            foreach ($phases as $phase) {
                if (in_array($contest->status, ['locked', 'published'], true)
                    || ($phase !== null && $contest->isPhaseVerified($phase))
                    || ($phase === null && $contest->validator_confirmed_at !== null)) {
                    $skipped++;

                    continue;
                }

                if ($existing->has($judgeId.'|'.($phase ?? 0))) {
                    continue;
                }

                $contest->judges()->attach($judgeId, ['phase' => $phase]);
                $added[] = ['judge_id' => (int) $judgeId, 'phase' => $phase];
            }
        }

        if ($added !== []) {
            AuditLog::create([
                'user_id' => $userId,
                'action' => $action,
                'model' => Contest::class,
                'model_id' => (string) $contest->id,
                'new' => ['judges' => $added],
                'ip' => $ip,
            ]);
        }

        return ['added' => count($added), 'skipped' => $skipped];
    }

    private function auditPolicy(int $judgeId, int $userId, string $ip, string $action): void
    {
        AuditLog::create([
            'user_id' => $userId,
            'action' => $action,
            'model' => Judge::class,
            'model_id' => (string) $judgeId,
            'ip' => $ip,
        ]);
    }
}
