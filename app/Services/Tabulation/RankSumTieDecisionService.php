<?php

namespace App\Services\Tabulation;

use App\Models\AuditLog;
use App\Models\Contest;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RankSumTieDecisionService
{
    public function retainExistingRanks(
        Contest $contest,
        Collection $previousResults,
        array $previousDecisionSums,
        int $userId,
        string $ip,
        ContestTabulationService $tabulation
    ): void {
        $results = $contest->finalResults()->get();
        $groups = $results->where('needs_committee_decision', true)->groupBy('rank_sum');
        $previousDecisionSums = array_map('intval', $previousDecisionSums);

        foreach ($groups as $rankSum => $group) {
            if (in_array((int) $rankSum, $previousDecisionSums, true)) {
                continue;
            }

            $previous = $previousResults->where('is_disqualified', false)
                ->filter(fn ($result): bool => $result->rank_sum !== null && (float) $result->rank_sum === (float) $rankSum);
            $ids = $group->pluck('contestant_id')->map(fn ($id) => (int) $id)->sort()->values()->all();
            $previousIds = $previous->pluck('contestant_id')->map(fn ($id) => (int) $id)->sort()->values()->all();
            if (count($ids) < 2 || $ids !== $previousIds) {
                continue;
            }

            $ranks = [];
            foreach ($previous as $result) {
                $rank = $result->final_rank;
                if (! is_numeric($rank) || (float) $rank !== (float) (int) $rank || (int) $rank < 1) {
                    continue 2;
                }
                $ranks[$result->contestant_id] = (int) $rank;
            }

            $start = $results->where('is_disqualified', false)
                ->filter(fn ($result): bool => $result->rank_sum !== null && $result->rank_sum < $rankSum)->count() + 1;
            if (! $this->validRanks($ranks, $start, count($ids))) {
                continue;
            }

            $this->resolve(
                $contest, (int) $rankSum, $ranks, 'validator',
                'Previously assigned ranks retained during confirmation.',
                $userId, $ip, $tabulation
            );
        }
    }

    public function apply(Contest $contest, array $calculated, bool $discardStale = true): array
    {
        $fingerprint = $this->fingerprint($contest, $calculated);
        $groups = collect($calculated)->where('needs_committee_decision', true)->groupBy('rank_sum');
        $decisions = DB::table('rank_sum_tie_decisions')->where('contest_id', $contest->id)->get();

        foreach ($decisions as $decision) {
            $group = $groups->get((string) $decision->rank_sum, collect());
            $ranks = json_decode($decision->ranks, true, flags: JSON_THROW_ON_ERROR);
            $ids = $group->pluck('contestant_id')->map(fn ($id) => (string) $id)->sort()->values()->all();
            $savedIds = array_map('strval', array_keys($ranks));
            sort($savedIds);
            $start = collect($calculated)->where('is_disqualified', false)
                ->filter(fn (array $entry): bool => $entry['rank_sum'] !== null && $entry['rank_sum'] < $decision->rank_sum)
                ->count() + 1;

            if ($decision->fingerprint !== $fingerprint || $ids !== $savedIds || count($ids) < 2
                || ! $this->validRanks($ranks, $start, count($ids))) {
                if ($discardStale) {
                    DB::table('rank_sum_tie_decisions')->where('id', $decision->id)->delete();
                }

                continue;
            }

            foreach ($calculated as &$entry) {
                if (isset($ranks[$entry['contestant_id']]) && $entry['needs_committee_decision']) {
                    $entry['final_rank'] = (int) $ranks[$entry['contestant_id']];
                    $entry['needs_committee_decision'] = false;
                }
            }
            unset($entry);
        }

        return $calculated;
    }

    public function resolve(Contest $contest, int $rankSum, array $ranks, string $source, string $note, int $userId, string $ip, ContestTabulationService $tabulation): void
    {
        DB::transaction(function () use ($contest, $rankSum, $ranks, $source, $note, $userId, $ip, $tabulation): void {
            $contest = Contest::query()->lockForUpdate()->findOrFail($contest->id);
            if (in_array($contest->status, ['locked', 'published'], true)) {
                throw ValidationException::withMessages(['contest' => 'Unlock the contest before resolving ties.']);
            }

            $tabulation->recompute($contest);
            $results = $contest->finalResults()->get();
            $group = $results->where('rank_sum', $rankSum)->where('needs_committee_decision', true);
            $ids = $group->pluck('contestant_id')->map(fn ($id) => (string) $id)->sort()->values()->all();
            $submittedIds = array_map('strval', array_keys($ranks));
            sort($submittedIds);
            $start = $results->where('is_disqualified', false)
                ->filter(fn ($result): bool => $result->rank_sum !== null && $result->rank_sum < $rankSum)->count() + 1;
            if (count($ids) < 2 || $ids !== $submittedIds || ! $this->validRanks($ranks, $start, count($ids))) {
                throw ValidationException::withMessages(['ranks' => 'Ranks 1 to 3 must be unique. Remaining entries in the tie share rank 4. Results may have changed; refresh the page.']);
            }

            $calculated = $results->map(fn ($result): array => [
                'contestant_id' => $result->contestant_id,
                'rank_sum' => $result->rank_sum,
                'is_disqualified' => $result->is_disqualified,
            ])->all();
            DB::table('rank_sum_tie_decisions')->updateOrInsert(
                ['contest_id' => $contest->id, 'rank_sum' => $rankSum],
                [
                    'fingerprint' => $this->fingerprint($contest, $calculated),
                    'ranks' => json_encode($ranks, JSON_THROW_ON_ERROR),
                    'decision_source' => $source,
                    'note' => $note,
                    'user_id' => $userId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
            $tabulation->recompute($contest);
            AuditLog::create([
                'user_id' => $userId, 'action' => 'resolved_rank_sum_tie',
                'model' => Contest::class, 'model_id' => (string) $contest->id,
                'old' => null, 'new' => ['rank_sum' => $rankSum, 'ranks' => $ranks, 'source' => $source, 'note' => $note],
                'ip' => $ip,
            ]);
        });
    }

    public function reopen(Contest $contest, int $rankSum, int $userId, string $ip, ContestTabulationService $tabulation): void
    {
        DB::transaction(function () use ($contest, $rankSum, $userId, $ip, $tabulation): void {
            $contest = Contest::query()->lockForUpdate()->findOrFail($contest->id);
            if (in_array($contest->status, ['locked', 'published'], true)) {
                throw ValidationException::withMessages(['contest' => 'Unlock the contest before reopening a tie decision.']);
            }
            $deleted = DB::table('rank_sum_tie_decisions')->where('contest_id', $contest->id)->where('rank_sum', $rankSum)->delete();
            abort_if($deleted === 0, 404);
            $tabulation->recompute($contest);
            AuditLog::create([
                'user_id' => $userId, 'action' => 'reopened_rank_sum_tie',
                'model' => Contest::class, 'model_id' => (string) $contest->id,
                'old' => ['rank_sum' => $rankSum], 'new' => null, 'ip' => $ip,
            ]);
        });
    }

    private function validRanks(array $ranks, int $start, int $count): bool
    {
        if ($start < 1 || $start > 3 || count($ranks) !== $count) {
            return false;
        }

        $values = array_map('intval', array_values($ranks));
        sort($values);
        foreach ($values as $index => $rank) {
            if ($rank !== min($start + $index, 4)) {
                return false;
            }
        }

        return true;
    }

    private function fingerprint(Contest $contest, array $calculated): string
    {
        $results = collect($calculated)->map(fn (array $entry): array => [
            'contestant_id' => (int) $entry['contestant_id'],
            'rank_sum' => $entry['rank_sum'] === null ? null : (float) $entry['rank_sum'],
            'is_disqualified' => (bool) $entry['is_disqualified'],
        ])->sortBy('contestant_id')->values()->all();

        $scores = $contest->scores()->orderBy('id')->get(['id', 'contestant_id', 'judge_id', 'phase', 'criterion_id', 'raw_score'])->toArray();
        $sheets = DB::table('judge_score_sheets')->where('contest_id', $contest->id)
            ->orderBy('id')->get(['id', 'judge_id', 'phase_key', 'status'])->toArray();
        $assignments = DB::table('contest_judge')->where('contest_id', $contest->id)
            ->orderBy('judge_id')->orderBy('phase_key')->get(['judge_id', 'phase_key'])->toArray();
        $penalties = $contest->finalResults()->whereNotNull('dq_reason')
            ->orderBy('contestant_id')->get(['contestant_id', 'dq_reason'])->toArray();
        $criteria = $contest->criteria()->orderBy('id')->get()->toArray();
        if ($criteria === []) {
            $criteria = $contest->category->criteria()->orderBy('id')->get()->toArray();
        }

        return hash('sha256', json_encode([$results, $scores, $sheets, $assignments, $penalties, $criteria], JSON_THROW_ON_ERROR));
    }
}
