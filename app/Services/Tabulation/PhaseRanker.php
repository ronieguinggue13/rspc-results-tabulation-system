<?php

namespace App\Services\Tabulation;

use InvalidArgumentException;

class PhaseRanker
{
    public function rank(
        int $phase,
        array $contestantIds,
        array $criteria,
        array $judgeScoresByContestant,
        array $disqualifiedIds = [],
        array $zeroedCriteriaByContestant = []
    ): array {
        if ($phase < 1 || $phase > 3) {
            throw new InvalidArgumentException('The phase must be between 1 and 3.');
        }

        if ($criteria === []) {
            throw new InvalidArgumentException('At least one criterion is required.');
        }

        $criterionMaxScores = [];

        foreach ($criteria as $criterion) {
            if (
                ! isset($criterion['id'], $criterion['max_points'])
                || ! is_numeric($criterion['max_points'])
            ) {
                throw new InvalidArgumentException('Each criterion must define an id and max_points.');
            }

            $criterionId = (string) $criterion['id'];
            $maxScore = (float) $criterion['max_points'];

            if (
                $criterionId === ''
                || isset($criterionMaxScores[$criterionId])
                || ! is_finite($maxScore)
                || $maxScore <= 0
            ) {
                throw new InvalidArgumentException('Criterion identifiers or maximum scores are invalid.');
            }

            $criterionMaxScores[$criterionId] = ['max_points' => $maxScore];
        }

        $uniqueContestantIds = [];

        foreach ($contestantIds as $contestantId) {
            $key = (string) $contestantId;

            if ($key === '' || isset($uniqueContestantIds[$key])) {
                throw new InvalidArgumentException('Contestant identifiers must be non-empty and unique.');
            }

            $uniqueContestantIds[$key] = $contestantId;
        }

        $disqualified = array_fill_keys(array_map('strval', $disqualifiedIds), true);
        $zeroedCriteria = [];

        foreach ($zeroedCriteriaByContestant as $contestantId => $criterionIds) {
            if (! isset($uniqueContestantIds[(string) $contestantId]) || ! is_array($criterionIds)) {
                throw new InvalidArgumentException('Criterion overrides must reference a registered contestant.');
            }

            foreach ($criterionIds as $criterionId) {
                $criterionKey = (string) $criterionId;

                if (! isset($criterionMaxScores[$criterionKey])) {
                    throw new InvalidArgumentException('A zeroed criterion must exist in the criterion set.');
                }

                $zeroedCriteria[(string) $contestantId][$criterionKey] = true;
            }
        }

        $eligibleResults = [];
        $disqualifiedResults = [];

        foreach ($uniqueContestantIds as $contestantKey => $contestantId) {
            if (isset($disqualified[$contestantKey])) {
                $disqualifiedResults[] = [
                    'contestant_id' => $contestantId,
                    'phase' => $phase,
                    'total_score' => null,
                    'judge_count' => 0,
                    'rank' => null,
                    'is_disqualified' => true,
                ];

                continue;
            }

            $judgeSheets = $judgeScoresByContestant[$contestantKey] ?? null;

            if (! is_array($judgeSheets) || $judgeSheets === []) {
                throw new InvalidArgumentException('Each eligible contestant must have at least one judge score sheet.');
            }

            $judgeTotals = [];

            foreach ($judgeSheets as $judgeSheet) {
                if (! is_array($judgeSheet)) {
                    throw new InvalidArgumentException('Each judge score sheet must be a criterion-to-score map.');
                }

                $submittedCriterionIds = array_map('strval', array_keys($judgeSheet));

                if (
                    count($submittedCriterionIds) !== count($criterionMaxScores)
                    || array_diff(array_keys($criterionMaxScores), $submittedCriterionIds) !== []
                ) {
                    throw new InvalidArgumentException('Each judge must score every criterion exactly once.');
                }

                $total = 0.0;

                foreach ($criterionMaxScores as $criterionId => $criterion) {
                    $rawScore = $judgeSheet[$criterionId] ?? null;

                    if (! is_numeric($rawScore) || ! is_finite((float) $rawScore)) {
                        throw new InvalidArgumentException('Raw scores must be finite numeric values.');
                    }

                    $score = (float) $rawScore;

                    if ($score < 0 || $score > $criterion['max_points']) {
                        throw new InvalidArgumentException('A raw score is outside the criterion maximum score range.');
                    }

                    if (! isset($zeroedCriteria[$contestantKey][$criterionId])) {
                        $total += $score;
                    }
                }

                $judgeTotals[] = $total;
            }

            $eligibleResults[] = [
                'contestant_id' => $contestantId,
                'phase' => $phase,
                'total_score' => round(array_sum($judgeTotals) / count($judgeTotals), 2),
                'judge_count' => count($judgeTotals),
                'rank' => null,
                'is_disqualified' => false,
            ];
        }

        usort($eligibleResults, static fn (array $first, array $second): int => $second['total_score'] <=> $first['total_score']);

        $previousScore = null;
        $rank = 0;

        foreach ($eligibleResults as $index => &$result) {
            if ($index === 0 || $result['total_score'] !== $previousScore) {
                $rank = $index + 1;
            }

            $result['rank'] = $rank;
            $previousScore = $result['total_score'];
        }

        unset($result);

        return [...$eligibleResults, ...$disqualifiedResults];
    }
}
