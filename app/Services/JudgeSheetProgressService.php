<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class JudgeSheetProgressService
{
    public function forContests(Collection $contests, ?int $judgeId = null): array
    {
        if ($contests->isEmpty()) {
            return [];
        }

        $contests->loadMissing(['category', 'phaseVerifications']);
        $assignments = DB::table('contest_judge as assignments')
            ->leftJoin('judge_score_sheets as sheets', function ($join): void {
                $join->on('sheets.contest_id', '=', 'assignments.contest_id')
                    ->on('sheets.judge_id', '=', 'assignments.judge_id')
                    ->on('sheets.phase_key', '=', 'assignments.phase_key');
            })
            ->whereIn('assignments.contest_id', $contests->modelKeys())
            ->when($judgeId !== null, fn ($query) => $query->where('assignments.judge_id', $judgeId))
            ->select('assignments.contest_id', 'assignments.phase_key', 'sheets.status', 'sheets.submitted_at')
            ->get()
            ->groupBy('contest_id');

        $progress = [];

        foreach ($contests as $contest) {
            $phases = $contest->category->type === 'individual' ? $contest->individualPhases() : [0];
            $phaseProgress = [];
            $totalAssigned = 0;
            $totalScored = 0;
            $totalValidated = 0;

            foreach ($phases as $phase) {
                $phaseAssignments = $assignments->get($contest->id, collect())
                    ->where('phase_key', $phase);
                $verifiedAt = $phase === 0
                    ? (in_array($contest->status, ['locked', 'published'], true) ? $contest->validator_confirmed_at : null)
                    : $contest->phaseVerifications->firstWhere('phase', $phase)?->verified_at;
                $submitted = $phaseAssignments->where('status', 'submitted');
                $validated = $verifiedAt === null ? 0 : $submitted->filter(
                    fn ($sheet): bool => $sheet->submitted_at !== null
                        && Carbon::parse($sheet->submitted_at)->lessThanOrEqualTo($verifiedAt)
                )->count();
                $assigned = $phaseAssignments->count();
                $scored = $submitted->count();

                $phaseProgress[$phase] = $this->counts($assigned, $scored, $validated);
                $totalAssigned += $assigned;
                $totalScored += $scored;
                $totalValidated += $validated;
            }

            $progress[$contest->id] = [
                'phases' => $phaseProgress,
                'overall' => $this->counts($totalAssigned, $totalScored, $totalValidated),
            ];
        }

        return $progress;
    }

    private function counts(int $assigned, int $scored, int $validated): array
    {
        return [
            'assigned' => $assigned,
            'scored' => $scored,
            'validated' => $validated,
            'scored_percent' => $assigned > 0 ? round($scored / $assigned * 100, 1) : null,
            'validated_percent' => $assigned > 0 ? round($validated / $assigned * 100, 1) : null,
        ];
    }
}
