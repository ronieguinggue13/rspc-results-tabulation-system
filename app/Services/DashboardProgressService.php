<?php

namespace App\Services;

use App\Models\Contest;
use App\Models\FinalResult;
use App\Models\User;

class DashboardProgressService
{
    public function __construct(private readonly JudgeSheetProgressService $sheetProgress) {}

    public function forUser(User $user): array
    {
        $canViewAllContests = $user->hasAnyRole(['super_admin', 'RTWG_admin', 'tabulator']);
        $judgeOnly = ! $canViewAllContests && $user->hasRole('judge');
        $judgeId = $judgeOnly ? $user->judge?->id : null;

        if (! $canViewAllContests && (! $judgeOnly || $judgeId === null)) {
            return $this->emptyDashboard();
        }

        $contestQuery = Contest::query()
            ->with(['category', 'phaseVerifications']);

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

        $progress = $this->sheetProgress->forContests($contests, $judgeId);
        $contestRows = [];
        $completedSheetCount = 0;
        $assignedSheetCount = 0;

        foreach ($contests as $contest) {
            $contestProgress = $progress[$contest->id];
            $overall = $contestProgress['overall'];
            $completedSheetCount += $overall['scored'];
            $assignedSheetCount += $overall['assigned'];
            $assignedPhases = $judgeOnly
                ? collect($contestProgress['phases'])
                    ->filter(fn (array $phase): bool => $phase['assigned'] > 0)
                    ->keys()
                    ->map(fn (int $phase): string => $phase === 0 ? 'Non-phased' : 'Phase '.$phase)
                    ->all()
                : [];

            $contestRows[] = [
                'id' => $contest->id,
                'category' => $contest->category->name,
                'category_type' => $contest->category->type,
                'level' => $contest->level,
                'language' => $contest->language,
                'status' => $contest->status,
                'completed_sheets' => $overall['scored'],
                'assigned_sheets' => $overall['assigned'],
                'progress_percent' => $overall['scored_percent'],
                'assigned_phases' => $assignedPhases,
                'sheet_progress' => $contestProgress,
            ];
        }

        $contestIds = $contests->modelKeys();

        return [
            'summary' => [
                'contest_count' => count($contestRows),
                'completed_sheets' => $completedSheetCount,
                'assigned_sheets' => $assignedSheetCount,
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
