<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Contest;
use App\Models\Judge;
use App\Models\JudgeScoreComponent;
use App\Models\JudgeScoreSheet;
use App\Models\Score;
use App\Support\ScoreComponents;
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

        if ($phase !== null && ! $contest->canEnterPhaseScores($phase)) {
            throw ValidationException::withMessages([
                'phase' => 'This phase is verified, invalid, or the contest is locked.',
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

        $contestants = $contest->contestants()->get(['contestants.id', 'contestants.full_name']);
        $noEntryIds = in_array($contest->category->type, ['individual', 'group'], true)
            ? $contestants->where('full_name', 'NO ENTRY')->pluck('id')->all()
            : [];
        $contestantIds = $contestants->whereNotIn('id', $noEntryIds)->pluck('id')->all();
        $criteria = $this->criteriaFor($contest);
        $scores = $input['scores'] ?? [];
        $components = $input['components'] ?? [];
        $action = $input['action'];
        $oldScores = [];
        $newScores = [];

        foreach ($noEntryIds as $contestantId) {
            if (array_key_exists($contestantId, $scores) || array_key_exists($contestantId, $components)) {
                throw ValidationException::withMessages([
                    'scores' => 'NO ENTRY scores are automatic and cannot be entered. Refresh the score sheet.',
                ]);
            }
        }

        return DB::transaction(function () use (
            $contest,
            $judge,
            $phase,
            $scores,
            $components,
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

            $existingComponents = $sheet->components()->get()
                ->groupBy(fn (JudgeScoreComponent $component): string => $component->contestant_id.'-'.$component->criterion_id);

            foreach ($contestantIds as $contestantId) {
                foreach ($criteria as $criterion) {
                    $value = $scores[$contestantId][$criterion->id] ?? null;
                    $componentLabels = ScoreComponents::labels($contest, $criterion);
                    $score = Score::query()->firstOrNew([
                        'contest_id' => $contest->id,
                        'contestant_id' => $contestantId,
                        'judge_id' => $judge->id,
                        'phase_key' => $phase ?? 0,
                        'criterion_id' => $criterion->id,
                    ]);

                    if ($componentLabels !== []) {
                        $key = $contestantId.'-'.$criterion->id;
                        $previousComponents = $existingComponents->get($key, collect());
                        $submittedComponents = $components[$contestantId][$criterion->id] ?? [];
                        $validPositions = range(1, count($componentLabels));
                        $requiredPositions = array_diff($validPositions, ScoreComponents::optionalPositions($contest, $criterion));

                        if (array_diff(array_map('strval', array_keys($submittedComponents)), array_map('strval', $validPositions)) !== []) {
                            throw ValidationException::withMessages([
                                "components.{$contestantId}.{$criterion->id}" => 'An invalid score component was supplied.',
                            ]);
                        }

                        $values = [];
                        foreach ($validPositions as $position) {
                            $componentValue = $submittedComponents[$position] ?? null;

                            if ($componentValue !== null && $componentValue !== '') {
                                if (! is_numeric($componentValue) || (float) $componentValue < 0 || (float) $componentValue > (float) $criterion->max_points) {
                                    throw ValidationException::withMessages([
                                        "components.{$contestantId}.{$criterion->id}.{$position}" => "Score must be between 0 and {$criterion->max_points}.",
                                    ]);
                                }
                                if (ScoreComponents::usesPublishingSections($contest, $criterion)
                                    && round((float) $componentValue, 2) !== (float) $componentValue) {
                                    throw ValidationException::withMessages([
                                        "components.{$contestantId}.{$criterion->id}.{$position}" => 'Section scores may have at most two decimal places.',
                                    ]);
                                }
                                $values[$position] = (float) $componentValue;
                            } else {
                                $values[$position] = null;
                            }
                        }

                        $filled = array_filter($values, fn ($componentValue): bool => $componentValue !== null);
                        $isLegacy = $score->exists && $previousComponents->isEmpty() && $filled === [];

                        $missingRequired = array_diff($requiredPositions, array_keys($filled));

                        if ($action === 'submit' && ! $isLegacy && $missingRequired !== []) {
                            throw ValidationException::withMessages([
                                "components.{$contestantId}.{$criterion->id}" => "Enter all required {$criterion->name} scores before submitting.",
                            ]);
                        }

                        if ($filled !== [] || $previousComponents->isNotEmpty()) {
                            foreach ($values as $position => $componentValue) {
                                JudgeScoreComponent::query()->updateOrCreate([
                                    'judge_score_sheet_id' => $sheet->id,
                                    'contestant_id' => $contestantId,
                                    'criterion_id' => $criterion->id,
                                    'position' => $position,
                                ], ['raw_score' => $componentValue]);
                            }
                        }

                        if ($missingRequired !== []) {
                            continue;
                        }

                        $precision = ScoreComponents::usesPublishingSections($contest, $criterion) ? 4 : 2;
                        $value = round(array_sum($filled) / count($filled), $precision);
                    }

                    if ($value === null || $value === '') {
                        if ($action === 'submit') {
                            throw ValidationException::withMessages([
                                "scores.{$contestantId}.{$criterion->id}" => 'This score is required when submitting.',
                            ]);
                        }

                        continue;
                    }

                    if (! is_numeric($value) || (float) $value < 0 || (float) $value > (float) $criterion->max_points) {
                        throw ValidationException::withMessages([
                            "scores.{$contestantId}.{$criterion->id}" => "Score must be between 0 and {$criterion->max_points}.",
                        ]);
                    }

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
                'new' => ['scores' => $newScores, 'components' => $components, 'status' => $sheet->status],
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
