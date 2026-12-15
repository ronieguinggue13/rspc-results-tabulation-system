<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Contest;
use App\Models\JudgeScoreSheet;
use Illuminate\Database\Query\Builder;

class ScoreSheetEncoderService
{
    public function forContest(Contest $contest): array
    {
        $sheets = JudgeScoreSheet::query()
            ->where('contest_id', $contest->id)
            ->whereExists(fn (Builder $query) => $query
                ->selectRaw('1')
                ->from('contest_judge')
                ->whereColumn('contest_judge.contest_id', 'judge_score_sheets.contest_id')
                ->whereColumn('contest_judge.judge_id', 'judge_score_sheets.judge_id')
                ->whereColumn('contest_judge.phase_key', 'judge_score_sheets.phase_key'))
            ->with('judge')
            ->get();

        if ($sheets->isEmpty()) {
            return [];
        }

        $logs = AuditLog::query()
            ->where('model', JudgeScoreSheet::class)
            ->whereIn('model_id', $sheets->modelKeys())
            ->whereIn('action', ['saved_score_draft', 'submitted_score_sheet'])
            ->with('user')
            ->orderBy('id')
            ->get()
            ->groupBy('model_id');

        $result = [];
        foreach ($sheets as $sheet) {
            $names = $logs->get((string) $sheet->id, collect())
                ->unique(fn (AuditLog $log): string => (string) ($log->user_id ?? 'unknown'))
                ->map(fn (AuditLog $log): string => $log->user?->name ?? 'Unknown encoder')
                ->values()
                ->all();
            $result[$sheet->judge_id.'|'.($sheet->phase ?? 0)] = [
                'judge' => $sheet->judge->name,
                'phase' => $sheet->phase,
                'status' => $sheet->status,
                'encoders' => $names,
            ];
        }

        return $result;
    }
}
