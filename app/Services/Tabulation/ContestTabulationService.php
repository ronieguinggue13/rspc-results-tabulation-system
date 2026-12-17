<?php

namespace App\Services\Tabulation;

use App\Models\AuditLog;
use App\Models\Contest;
use App\Models\FinalResult;
use App\Models\JudgeScoreSheet;
use App\Models\OverallPoint;
use App\Models\PhaseResult;
use App\Models\Score;
use App\Services\PlacementPointsService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ContestTabulationService
{
    public function __construct(
        private readonly PhaseRanker $phaseRanker,
        private readonly RankSumCalculator $rankSumCalculator,
        private readonly GroupRanker $groupRanker,
        private readonly PlacementPointsService $placementPoints,
    ) {}

    public function recompute(Contest $contest): void
    {
        $criteria = $contest->criteria()->orderBy('sort')->get();

        if ($criteria->isEmpty()) {
            $criteria = $contest->category->criteria()->orderBy('sort')->get();
        }

        if ($criteria->isEmpty()) {
            throw ValidationException::withMessages([
                'criteria' => 'Configure at least one criterion before recomputing.',
            ]);
        }

        $criterionRows = $criteria->map(static fn ($criterion): array => [
            'id' => $criterion->id,
            'max_points' => (float) $criterion->max_points,
            'name' => $criterion->name,
        ])->all();

        $contestantIds = $contest->contestants()->pluck('contestants.id')->all();

        if ($contestantIds === []) {
            throw ValidationException::withMessages([
                'contestants' => 'Register at least one contestant before recomputing.',
            ]);
        }

        $disqualifiedIds = FinalResult::query()
            ->where('contest_id', $contest->id)
            ->where('is_disqualified', true)
            ->pluck('contestant_id')
            ->all();

        $zeroedCriteriaByContestant = $this->zeroedCriteriaByContestant($contest, $criteria);

        DB::transaction(function () use (
            $contest,
            $criterionRows,
            $contestantIds,
            $disqualifiedIds,
            $zeroedCriteriaByContestant
        ): void {
            $contest = Contest::query()->lockForUpdate()->findOrFail($contest->id);
            if (in_array($contest->status, ['locked', 'published'], true)) {
                throw ValidationException::withMessages([
                    'contest' => 'Unlock the contest before recomputing its results.',
                ]);
            }

            if ($contest->category->type === 'individual') {
                $this->recomputeIndividual(
                    $contest,
                    $criterionRows,
                    $contestantIds,
                    $disqualifiedIds,
                    $zeroedCriteriaByContestant
                );
            } elseif ($contest->category->type === 'group') {
                $this->recomputeGroup(
                    $contest,
                    $criterionRows,
                    $contestantIds,
                    $disqualifiedIds,
                    $zeroedCriteriaByContestant
                );
            } else {
                $this->recomputeSchoolPaper(
                    $contest,
                    $criterionRows,
                    $contestantIds,
                    $disqualifiedIds,
                    $zeroedCriteriaByContestant
                );
            }
        });

        AuditLog::create([
            'user_id' => null,
            'action' => 'recomputed_tabulation',
            'model' => Contest::class,
            'model_id' => (string) $contest->id,
            'old' => null,
            'new' => ['status' => 'recomputed'],
            'ip' => null,
        ]);
    }

    public function recomputePhase(Contest $contest, int $phase): void
    {
        $results = $this->previewPhase($contest, $phase);

        DB::transaction(function () use ($contest, $phase, $results): void {
            foreach ($results as $result) {
                PhaseResult::query()->updateOrCreate(
                    [
                        'contest_id' => $contest->id,
                        'contestant_id' => (int) $result['contestant_id'],
                        'phase' => $phase,
                    ],
                    [
                        'total_score' => $result['total_score'],
                        'rank' => $result['rank'],
                    ]
                );
            }
        });

        AuditLog::create([
            'user_id' => null,
            'action' => 'recomputed_phase_tabulation',
            'model' => Contest::class,
            'model_id' => (string) $contest->id,
            'old' => null,
            'new' => ['phase' => $phase, 'status' => 'recomputed'],
            'ip' => null,
        ]);
    }

    public function previewPhase(Contest $contest, int $phase): array
    {
        if ($contest->category->type !== 'individual' || ! in_array($phase, $contest->individualPhases(), true)) {
            throw ValidationException::withMessages([
                'phase' => 'This phase is not enabled for the selected individual contest.',
            ]);
        }

        $criteria = $contest->criteria()->orderBy('sort')->get();

        if ($criteria->isEmpty()) {
            $criteria = $contest->category->criteria()->orderBy('sort')->get();
        }

        if ($criteria->isEmpty()) {
            throw ValidationException::withMessages([
                'criteria' => 'Configure at least one criterion before previewing scores.',
            ]);
        }

        $contestantIds = $contest->contestants()->pluck('contestants.id')->all();

        if ($contestantIds === []) {
            throw ValidationException::withMessages([
                'contestants' => 'Register at least one contestant before previewing scores.',
            ]);
        }

        $criterionRows = $criteria->map(static fn ($criterion): array => [
            'id' => $criterion->id,
            'max_points' => (float) $criterion->max_points,
            'name' => $criterion->name,
        ])->all();
        $disqualifiedIds = FinalResult::query()
            ->where('contest_id', $contest->id)
            ->where('is_disqualified', true)
            ->pluck('contestant_id')
            ->all();

        return $this->rankIndividualPhase(
            $contest,
            $phase,
            $contestantIds,
            $criterionRows,
            $disqualifiedIds,
            $this->zeroedCriteriaByContestant($contest, $criteria)
        );
    }

    public function previewGroup(Contest $contest): array
    {
        if ($contest->category->type !== 'group') {
            throw ValidationException::withMessages([
                'contest' => 'Only group contest scores can be previewed here.',
            ]);
        }

        $criteria = $contest->criteria()->orderBy('sort')->get();
        if ($criteria->isEmpty()) {
            $criteria = $contest->category->criteria()->orderBy('sort')->get();
        }
        if ($criteria->isEmpty()) {
            throw ValidationException::withMessages(['criteria' => 'Configure at least one criterion before previewing scores.']);
        }
        $contestantIds = $contest->contestants()->pluck('contestants.id')->all();
        if ($contestantIds === []) {
            throw ValidationException::withMessages(['contestants' => 'Register at least one contestant before previewing scores.']);
        }
        $criterionRows = $criteria->map(static fn ($criterion): array => [
            'id' => $criterion->id,
            'max_points' => (float) $criterion->max_points,
            'name' => $criterion->name,
        ])->all();
        $disqualifiedIds = $contest->finalResults()->where('is_disqualified', true)->pluck('contestant_id')->all();
        $preview = $this->calculateGroup($contest, $criterionRows, $contestantIds, $disqualifiedIds, $this->zeroedCriteriaByContestant($contest, $criteria));
        $preview['results'] = app(RankSumTieDecisionService::class)->apply($contest, $preview['results'], discardStale: false);

        return $preview;
    }

    private function recomputeIndividual(
        Contest $contest,
        array $criterionRows,
        array $contestantIds,
        array $disqualifiedIds,
        array $zeroedCriteriaByContestant
    ): void {
        $phaseRanksByContestant = [];
        $noEntryIds = $this->noEntryIds($contest);

        $phases = $contest->individualPhases();

        foreach ($phases as $phase) {
            $phaseResults = $this->rankIndividualPhase(
                $contest,
                $phase,
                $contestantIds,
                $criterionRows,
                $disqualifiedIds,
                $zeroedCriteriaByContestant
            );

            foreach ($phaseResults as $result) {
                $contestantId = (int) $result['contestant_id'];

                PhaseResult::query()->updateOrCreate(
                    [
                        'contest_id' => $contest->id,
                        'contestant_id' => $contestantId,
                        'phase' => $phase,
                    ],
                    [
                        'total_score' => $result['total_score'],
                        'rank' => $result['rank'],
                    ]
                );

                if (! $result['is_disqualified'] && ! in_array($contestantId, $noEntryIds, true)) {
                    $phaseRanksByContestant[$contestantId][$phase] = $result['rank'];
                }
            }
        }

        $calculated = $this->rankSumCalculator->calculate(
            $phaseRanksByContestant,
            $disqualifiedIds,
            $phases
        );

        $eligibleNoEntryIds = array_values(array_diff($noEntryIds, $disqualifiedIds));
        if ($eligibleNoEntryIds !== []) {
            $rank = count($phaseRanksByContestant) + (count($eligibleNoEntryIds) + 1) / 2;
            foreach ($eligibleNoEntryIds as $contestantId) {
                $calculated[] = [
                    'contestant_id' => $contestantId,
                    'rank_sum' => $rank * count($phases),
                    'final_rank' => $rank,
                    'needs_committee_decision' => false,
                    'is_disqualified' => false,
                ];
            }
        }

        $calculated = app(RankSumTieDecisionService::class)->apply($contest, $calculated);
        $this->persistFinalResults($contest, $calculated);
        $this->persistOverallPoints($contest, $calculated);
    }

    private function recomputeGroup(
        Contest $contest,
        array $criterionRows,
        array $contestantIds,
        array $disqualifiedIds,
        array $zeroedCriteriaByContestant
    ): void {
        $calculated = $this->calculateGroup($contest, $criterionRows, $contestantIds, $disqualifiedIds, $zeroedCriteriaByContestant)['results'];
        $calculated = app(RankSumTieDecisionService::class)->apply($contest, $calculated);
        $this->persistFinalResults($contest, $calculated);
        $this->persistOverallPoints($contest, $calculated);
    }

    private function calculateGroup(
        Contest $contest,
        array $criterionRows,
        array $contestantIds,
        array $disqualifiedIds,
        array $zeroedCriteriaByContestant
    ): array {
        $judgeRankings = [];
        $allJudgeTotals = [];
        $noEntryIds = $this->noEntryIds($contest);
        $scoredIds = array_values(array_diff($contestantIds, $noEntryIds));
        $eligibleNoEntryIds = array_values(array_diff($noEntryIds, $disqualifiedIds));
        $judges = $contest->judges()->whereNull('contest_judge.phase')->orderBy('judges.name')->orderBy('judges.id')->get();

        if ($judges->isEmpty()) {
            throw ValidationException::withMessages([
                'judges' => 'Assign at least one judge before recomputing.',
            ]);
        }

        foreach ($judges as $judge) {
            $judgeScores = $this->submittedJudgeScoresForJudge($contest, null, $judge->id, $scoredIds);
            $judgeTotals = [];

            foreach ($scoredIds as $contestantId) {
                if (in_array($contestantId, $disqualifiedIds, true)) {
                    continue;
                }

                $criterionScores = $judgeScores[(string) $contestantId] ?? null;

                if ($criterionScores === null) {
                    $sheetStatus = JudgeScoreSheet::query()
                        ->where('contest_id', $contest->id)
                        ->where('judge_id', $judge->id)
                        ->where('phase_key', 0)
                        ->value('status');
                    $contestLabel = $contest->category->name.' ('.$contest->level.' / '.$contest->language.')';
                    $message = $sheetStatus !== 'submitted'
                        ? "Judge {$judge->name} has not submitted a score sheet for {$contestLabel}."
                        : "Judge {$judge->name}'s submitted score sheet for {$contestLabel} is missing team "
                            .$contest->contestants()->findOrFail($contestantId)->pen_name
                            .'. Ask an administrator to complete and resubmit the sheet.';

                    throw ValidationException::withMessages([
                        'scores' => $message,
                    ]);
                }

                $judgeTotals[$contestantId] = $this->scoreTotal(
                    $criterionRows,
                    $criterionScores,
                    $zeroedCriteriaByContestant[$contestantId] ?? []
                );
            }

            arsort($judgeTotals);
            $allJudgeTotals[$judge->id] = $judgeTotals;
            $previousScore = null;
            $rank = 0;

            foreach ($judgeTotals as $contestantId => $total) {
                if ($previousScore === null || $total !== $previousScore) {
                    $rank = count($judgeRankings[$judge->id] ?? []) + 1;
                }

                $judgeRankings[$judge->id][$contestantId] = $rank;
                $previousScore = $total;
            }
        }

        $ranked = $judgeRankings === [] && $disqualifiedIds === []
            ? []
            : $this->groupRanker->rank($judgeRankings, $disqualifiedIds);
        $calculated = array_map(static fn (array $entry): array => [
            'contestant_id' => $entry['contestant_id'],
            'rank_sum' => $entry['rank_total'],
            'final_rank' => $entry['rank'],
            'needs_committee_decision' => false,
            'is_disqualified' => $entry['is_disqualified'],
        ], $ranked);

        $counts = collect($calculated)->where('is_disqualified', false)->countBy('rank_sum');
        foreach ($calculated as &$entry) {
            if (! $entry['is_disqualified'] && $entry['final_rank'] <= 3 && $counts[$entry['rank_sum']] > 1) {
                $entry['final_rank'] = null;
                $entry['needs_committee_decision'] = true;
            }
        }
        unset($entry);

        if ($eligibleNoEntryIds !== []) {
            $rank = count(array_diff($scoredIds, $disqualifiedIds)) + (count($eligibleNoEntryIds) + 1) / 2;
            foreach ($eligibleNoEntryIds as $contestantId) {
                $calculated[] = [
                    'contestant_id' => $contestantId,
                    'rank_sum' => $rank * $judges->count(),
                    'final_rank' => $rank,
                    'needs_committee_decision' => false,
                    'is_disqualified' => false,
                ];
                foreach ($judges as $judge) {
                    $allJudgeTotals[$judge->id][$contestantId] = 0.0;
                    $judgeRankings[$judge->id][$contestantId] = $rank;
                }
            }
        }

        return [
            'results' => $calculated,
            'judges' => $judges,
            'judgeTotals' => $allJudgeTotals,
            'judgeRankings' => $judgeRankings,
        ];
    }

    private function rankIndividualPhase(
        Contest $contest,
        int $phase,
        array $contestantIds,
        array $criterionRows,
        array $disqualifiedIds,
        array $zeroedCriteriaByContestant
    ): array {
        $noEntryIds = $this->noEntryIds($contest);
        $scoredIds = array_values(array_diff($contestantIds, $noEntryIds));
        $eligibleNoEntryIds = array_values(array_diff($noEntryIds, $disqualifiedIds));
        $results = $this->phaseRanker->rank(
            $phase,
            $scoredIds,
            $criterionRows,
            $this->submittedJudgeScores($contest, $phase, $scoredIds),
            $disqualifiedIds,
            array_intersect_key($zeroedCriteriaByContestant, array_flip($scoredIds))
        );

        $rank = count(array_filter($results, fn (array $result): bool => ! $result['is_disqualified']))
            + (count($eligibleNoEntryIds) + 1) / 2;
        foreach ($noEntryIds as $contestantId) {
            $disqualified = in_array($contestantId, $disqualifiedIds, true);
            $results[] = [
                'contestant_id' => $contestantId,
                'phase' => $phase,
                'total_score' => $disqualified ? null : 0.0,
                'judge_count' => 0,
                'rank' => $disqualified ? null : $rank,
                'is_disqualified' => $disqualified,
            ];
        }

        return $results;
    }

    private function noEntryIds(Contest $contest): array
    {
        return $contest->contestants()->where('full_name', 'NO ENTRY')->pluck('contestants.id')->all();
    }

    private function recomputeSchoolPaper(
        Contest $contest,
        array $criterionRows,
        array $contestantIds,
        array $disqualifiedIds,
        array $zeroedCriteriaByContestant
    ): void {
        $judgeIds = $contest->judges()->whereNull('contest_judge.phase')->pluck('judges.id')->all();

        if ($judgeIds === []) {
            throw ValidationException::withMessages([
                'judges' => 'Assign at least one judge before recomputing.',
            ]);
        }

        $results = [];

        foreach ($contestantIds as $contestantId) {
            if (in_array($contestantId, $disqualifiedIds, true)) {
                continue;
            }

            $totals = [];

            foreach ($judgeIds as $judgeId) {
                $scores = $this->submittedJudgeScoresForJudge($contest, null, $judgeId, [$contestantId]);
                $criterionScores = $scores[(string) $contestantId] ?? null;

                if ($criterionScores === null) {
                    throw ValidationException::withMessages([
                        'scores' => 'Every judge must submit every school-paper score before recomputing.',
                    ]);
                }

                $totals[] = $this->scoreTotal(
                    $criterionRows,
                    $criterionScores,
                    $zeroedCriteriaByContestant[$contestantId] ?? []
                );
            }

            $results[] = [
                'contestant_id' => $contestantId,
                'total_score' => round(array_sum($totals) / count($totals), 2),
            ];
        }

        usort($results, static fn (array $a, array $b): int => $b['total_score'] <=> $a['total_score']);

        $previousScore = null;
        $rank = 0;
        $calculated = [];

        foreach ($results as $index => $result) {
            if ($index === 0 || $result['total_score'] !== $previousScore) {
                $rank = $index + 1;
            }

            $calculated[] = [
                'contestant_id' => $result['contestant_id'],
                'rank_sum' => $result['total_score'],
                'final_rank' => $rank <= 5 ? $rank : null,
                'needs_committee_decision' => false,
                'is_disqualified' => false,
            ];
            $previousScore = $result['total_score'];
        }

        foreach ($disqualifiedIds as $contestantId) {
            $calculated[] = [
                'contestant_id' => $contestantId,
                'rank_sum' => null,
                'final_rank' => null,
                'needs_committee_decision' => false,
                'is_disqualified' => true,
            ];
        }

        $this->persistFinalResults($contest, $calculated);
    }

    private function submittedJudgeScores(
        Contest $contest,
        int $phase,
        array $contestantIds
    ): array {
        $judgeIds = $contest->judges()
            ->where('contest_judge.phase', $phase)
            ->pluck('judges.id')
            ->all();

        if ($judgeIds === []) {
            throw ValidationException::withMessages([
                'judges' => "Assign at least one judge to phase {$phase}.",
            ]);
        }

        $judgeScoresByContestant = array_fill_keys(
            array_map('strval', $contestantIds),
            []
        );

        foreach ($judgeIds as $judgeId) {
            $judgeScores = $this->submittedJudgeScoresForJudge(
                $contest,
                $phase,
                $judgeId,
                $contestantIds
            );

            foreach ($contestantIds as $contestantId) {
                $criterionScores = $judgeScores[(string) $contestantId] ?? null;

                if ($criterionScores === null) {
                    throw ValidationException::withMessages([
                        'scores' => "Every judge must submit all contestant scores for phase {$phase}.",
                    ]);
                }

                $judgeScoresByContestant[(string) $contestantId][] = $criterionScores;
            }
        }

        return $judgeScoresByContestant;
    }

    private function submittedJudgeScoresForJudge(
        Contest $contest,
        ?int $phase,
        int $judgeId,
        array $contestantIds
    ): array {
        $sheet = JudgeScoreSheet::query()
            ->where('contest_id', $contest->id)
            ->where('judge_id', $judgeId)
            ->where('phase_key', $phase ?? 0)
            ->where('status', 'submitted')
            ->first();

        if (! $sheet) {
            return [];
        }

        $scores = Score::query()
            ->where('contest_id', $contest->id)
            ->where('judge_id', $judgeId)
            ->where('phase_key', $phase ?? 0)
            ->whereIn('contestant_id', $contestantIds)
            ->get();

        $byContestant = [];

        foreach ($scores as $score) {
            $byContestant[(string) $score->contestant_id][$score->criterion_id] = (float) $score->raw_score;
        }

        return $byContestant;
    }

    private function scoreTotal(
        array $criteria,
        array $criterionScores,
        array $zeroedCriterionIds
    ): float {
        $total = 0.0;
        $zeroed = array_fill_keys(array_map('strval', $zeroedCriterionIds), true);

        foreach ($criteria as $criterion) {
            $criterionId = (string) $criterion['id'];

            if (! isset($criterionScores[$criterion['id']])) {
                continue;
            }

            $raw = (float) $criterionScores[$criterion['id']];

            if (! is_finite($raw) || $raw < 0 || $raw > (float) $criterion['max_points']) {
                throw ValidationException::withMessages([
                    'scores' => "A criterion score is outside the allowed 0–{$criterion['max_points']} range.",
                ]);
            }

            if (! isset($zeroed[$criterionId])) {
                $total += $raw;
            }
        }

        return round($total, 2);
    }

    private function zeroedCriteriaByContestant(Contest $contest, Collection $criteria): array
    {
        $zeroed = [];

        foreach ($contest->finalResults()->get() as $result) {
            if ($result->dq_reason === 'copyrighted_music_in_infomercial') {
                foreach ($criteria as $criterion) {
                    if (str_starts_with(strtolower($criterion->name), 'infomercial')) {
                        $zeroed[(string) $result->contestant_id][] = $criterion->id;
                    }
                }
            }
        }

        return $zeroed;
    }

    private function persistOverallPoints(Contest $contest, array $results): void
    {
        OverallPoint::query()
            ->where('contest_id', $contest->id)
            ->delete();

        $points = $this->placementPoints->getPointsMap();

        foreach ($results as $result) {
            if (
                $result['is_disqualified']
                || ! is_numeric($result['final_rank'])
                || ! isset($points[(int) $result['final_rank']])
            ) {
                continue;
            }

            $contestant = $contest->contestants()
                ->whereKey($result['contestant_id'])
                ->first();

            if (! $contestant || $contestant->full_name === 'NO ENTRY') {
                continue;
            }

            OverallPoint::create([
                'division_id' => $contestant->division_id,
                'contest_id' => $contest->id,
                'rank' => (int) $result['final_rank'],
                'points_awarded' => $points[(int) $result['final_rank']],
            ]);
        }
    }

    private function persistFinalResults(Contest $contest, array $results): void
    {
        foreach ($results as $result) {
            $existing = FinalResult::query()
                ->where('contest_id', $contest->id)
                ->where('contestant_id', $result['contestant_id'])
                ->first();

            FinalResult::query()->updateOrCreate(
                [
                    'contest_id' => $contest->id,
                    'contestant_id' => $result['contestant_id'],
                ],
                [
                    'rank_sum' => $result['rank_sum'],
                    'final_rank' => $result['final_rank'],
                    'needs_committee_decision' => $result['needs_committee_decision'],
                    'tiebreak_note' => $existing?->tiebreak_note,
                    'is_disqualified' => $result['is_disqualified'],
                    'dq_reason' => $existing?->dq_reason,
                ]
            );
        }

        FinalResult::query()
            ->where('contest_id', $contest->id)
            ->whereNotIn(
                'contestant_id',
                array_column($results, 'contestant_id')
            )
            ->delete();
    }
}
