<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Contest;
use App\Models\Judge;
use App\Models\JudgeScoreSheet;
use App\Models\Score;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class JudgeScoreSheetService
{
    public function save(
        Contest $contest,
        Judge $judge,
        ?int $phase,
        array $input,
        string $ipAddress,
        bool $allowSubmittedEdit = false,
        ?int $actorUserId = null
    ): JudgeScoreSheet {
        if ($contest->status === 'locked' || $contest->status === 'published') {
            throw ValidationException::withMessages([
                'contest' => 'A locked or published contest cannot be scored.',
            ]);
        }

        if ($phase !== null && ! $contest->canScorePhase($phase)) {
            throw ValidationException::withMessages([
                'phase' => 'This phase is verified, not yet available, or the contest is locked.',
            ]);
        }

        $sheet = JudgeScoreSheet::query()->where([
            'contest_id' => $contest->id,
            'judge_id' => $judge->id,
            'phase_key' => $phase ?? 0,
        ])->first();

        if ($sheet?->status === 'submitted' && ! $allowSubmittedEdit) {
            throw ValidationException::withMessages([
                'sheet' => 'This judge score sheet has already been submitted.',
            ]);
        }

        $contestantIds = $contest->contestants()->pluck('contestants.id')->all();
        $criteria = $this->criteriaFor($contest);
        $scores = $input['scores'] ?? [];
        $action = $input['action'];
        $oldScores = [];
        $newScores = [];

        if ($action === 'submit') {
            foreach ($contestantIds as $contestantId) {
                foreach ($criteria as $criterion) {
                    $value = $scores[$contestantId][$criterion->id] ?? null;

                    if ($value === null || $value === '') {
                        throw ValidationException::withMessages([
                            "scores.{$contestantId}.{$criterion->id}" => 'This score is required when submitting.',
                        ]);
                    }
                }
            }
        }

        return DB::transaction(function () use (
            $contest,
            $judge,
            $phase,
            $scores,
            $criteria,
            $contestantIds,
            $action,
            $ipAddress,
            $actorUserId,
            &$oldScores,
            &$newScores
        ): JudgeScoreSheet {
            $sheet = JudgeScoreSheet::query()->updateOrCreate(
                [
                    'contest_id' => $contest->id,
                    'judge_id' => $judge->id,
                    'phase_key' => $phase ?? 0,
                ],
                [
                    'phase' => $phase,
                    'status' => $action === 'submit' ? 'submitted' : 'draft',
                    'submitted_at' => $action === 'submit' ? now() : null,
                ]
            );

            foreach ($contestantIds as $contestantId) {
                foreach ($criteria as $criterion) {
                    $value = $scores[$contestantId][$criterion->id] ?? null;

                    if ($value === null || $value === '') {
                        continue;
                    }

                    if (! is_numeric($value) || (float) $value < 0 || (float) $value > (float) $criterion->max_points) {
                        throw ValidationException::withMessages([
                            "scores.{$contestantId}.{$criterion->id}" => "Score must be between 0 and {$criterion->max_points}.",
                        ]);
                    }

                    $score = Score::query()->firstOrNew([
                        'contest_id' => $contest->id,
                        'contestant_id' => $contestantId,
                        'judge_id' => $judge->id,
                        'phase_key' => $phase ?? 0,
                        'criterion_id' => $criterion->id,
                    ]);

                    $oldScores[] = $score->exists ? $score->raw_score : null;
                    $score->phase = $phase;
                    $score->raw_score = (float) $value;
                    $score->save();
                    $newScores[] = (float) $value;
                }
            }

            AuditLog::create([
                'user_id' => $actorUserId ?? $judge->user_id,
                'action' => $action === 'submit' ? 'submitted_score_sheet' : 'saved_score_draft',
                'model' => JudgeScoreSheet::class,
                'model_id' => (string) $sheet->id,
                'old' => $oldScores === [] ? null : ['scores' => $oldScores],
                'new' => ['scores' => $newScores, 'status' => $sheet->status],
                'ip' => $ipAddress,
            ]);

            return $sheet;
        });
    }

    private function criteriaFor(Contest $contest)
    {
        $criteria = $contest->criteria()->orderBy('sort')->get();

        return $criteria->isNotEmpty()
            ? $criteria
            : $contest->category->criteria()->orderBy('sort')->get();
    }
}
