<?php

namespace App\Services;

use App\Models\Contest;
use App\Models\FinalResult;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DashboardProgressService
{
    public function forUser(User $user, string $groupFilter = 'all'): array
    {
        $canViewAllContests = $user->hasAnyRole(['super_admin', 'RTWG_admin', 'tabulator']);
        $judgeOnly = ! $canViewAllContests && $user->hasRole('judge');
        $judgeId = $judgeOnly ? $user->judge?->id : null;

        if (! $canViewAllContests && (! $judgeOnly || $judgeId === null)) {
            return $this->emptyDashboard();
        }

        $contestQuery = Contest::query()
            ->with([
                'category.criteria' => fn ($query) => $query->whereNull('contest_id'),
                'criteria',
            ])
            ->withCount('contestants');

        if ($groupFilter !== 'all') {
            $contestQuery->whereHas('category', fn ($query) => $query->where('type', $groupFilter));
        }

        if ($judgeOnly) {
            $contestQuery->whereHas('judges', fn ($query) => $query->where('judges.id', $judgeId));
        }

        $contests = $contestQuery
            ->orderBy('category_id')
            ->orderBy('level')
            ->orderBy('language')
            ->get();

        if ($contests->isEmpty()) {
            return $this->emptyDashboard();
        }

        $criteriaIdsByContest = [];

        foreach ($contests as $contest) {
            $criteria = $contest->criteria->isNotEmpty()
                ? $contest->criteria
                : $contest->category->criteria;

            $criteriaIdsByContest[$contest->id] = $criteria->modelKeys();
        }

        $assignmentQuery = DB::table('contest_judge')
            ->whereIn('contest_id', $contests->modelKeys());

        if ($judgeOnly) {
            $assignmentQuery->where('judge_id', $judgeId);
        }

        $assignments = $assignmentQuery->get();
        $assignmentsByContest = $assignments->groupBy('contest_id');
        $scoreCounts = $this->scoreCountsByAssignment($criteriaIdsByContest, $judgeId);
        $contestRows = [];
        $completedSheetCount = 0;

        foreach ($contests as $contest) {
            $contestAssignments = $assignmentsByContest->get($contest->id, collect());
            $criteriaCount = count($criteriaIdsByContest[$contest->id]);
            $requiredScores = $contest->contestants_count * $criteriaCount;
            $completedForContest = 0;

            foreach ($contestAssignments as $assignment) {
                $assignmentKey = $this->assignmentKey(
                    $assignment->contest_id,
                    $assignment->judge_id,
                    $assignment->phase_key
                );
                $scoreCount = $scoreCounts[$assignmentKey] ?? 0;

                if ($requiredScores > 0 && $scoreCount === $requiredScores) {
                    $completedForContest++;
                }
            }

            $completedSheetCount += $completedForContest;
            $assignedSheetCount = $contestAssignments->count();
            $assignedPhases = $judgeOnly
                ? $contestAssignments
                    ->pluck('phase')
                    ->map(fn ($phase): string => $phase === null ? 'Non-phased' : 'Phase '.$phase)
                    ->unique()
                    ->sort()
                    ->values()
                    ->all()
                : [];

            $contestRows[] = [
                'id' => $contest->id,
                'category' => $contest->category->name,
                'category_type' => $contest->category->type,
                'level' => $contest->level,
                'language' => $contest->language,
                'status' => $contest->status,
                'completed_sheets' => $completedForContest,
                'assigned_sheets' => $assignedSheetCount,
                'progress_percent' => $assignedSheetCount > 0
                    ? (int) round($completedForContest / $assignedSheetCount * 100)
                    : 0,
                'assigned_phases' => $assignedPhases,
            ];
        }

        $contestIds = $contests->modelKeys();

        return [
            'summary' => [
                'contest_count' => count($contestRows),
                'completed_sheets' => $completedSheetCount,
                'assigned_sheets' => $assignments->count(),
                'pending_ties' => FinalResult::query()
                    ->whereIn('contest_id', $contestIds)
                    ->where('needs_committee_decision', true)
                    ->count(),
                'locked_contests' => $contests->where('status', 'locked')->count(),
            ],
            'contests' => $contestRows,
            'is_judge_view' => $judgeOnly,
        ];
    }

    private function scoreCountsByAssignment(array $criteriaIdsByContest, ?int $judgeId): array
    {
        if (collect($criteriaIdsByContest)->flatten()->isEmpty()) {
            return [];
        }

        $query = DB::table('scores')
            ->select('contest_id', 'judge_id', 'phase_key')
            ->selectRaw('COUNT(*) AS score_count')
            ->where(function ($query) use ($criteriaIdsByContest): void {
                foreach ($criteriaIdsByContest as $contestId => $criterionIds) {
                    if ($criterionIds === []) {
                        continue;
                    }

                    $query->orWhere(function ($query) use ($contestId, $criterionIds): void {
                        $query->where('contest_id', $contestId)
                            ->whereIn('criterion_id', $criterionIds);
                    });
                }
            })
            ->groupBy('contest_id', 'judge_id', 'phase_key');

        if ($judgeId !== null) {
            $query->where('judge_id', $judgeId);
        }

        return $query->get()
            ->mapWithKeys(fn ($row): array => [
                $this->assignmentKey($row->contest_id, $row->judge_id, $row->phase_key) => (int) $row->score_count,
            ])
            ->all();
    }

    private function assignmentKey(int|string $contestId, int|string $judgeId, int|string $phaseKey): string
    {
        return $contestId.':'.$judgeId.':'.$phaseKey;
    }

    private function emptyDashboard(): array
    {
        return [
            'summary' => [
                'contest_count' => 0,
                'completed_sheets' => 0,
                'assigned_sheets' => 0,
                'pending_ties' => 0,
                'locked_contests' => 0,
            ],
            'contests' => [],
            'is_judge_view' => false,
        ];
    }
}
