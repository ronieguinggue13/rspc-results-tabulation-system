<?php

namespace App\Services\Tabulation;

use InvalidArgumentException;

class RankSumCalculator
{
    public function calculate(
        array $phaseRanksByContestant,
        array $disqualifiedIds = [],
        array $phases = [1, 2, 3]
    ): array
    {
        $disqualified = array_fill_keys(array_map('strval', $disqualifiedIds), true);
        $rankSums = [];

        foreach ($phaseRanksByContestant as $contestantId => $phaseRanks) {
            if (isset($disqualified[(string) $contestantId])) {
                continue;
            }

            if (! is_array($phaseRanks)) {
                throw new InvalidArgumentException('Each contestant must have a rank for every configured phase.');
            }

            $normalizedRanks = [];

            foreach ($phases as $phase) {
                $rank = $phaseRanks[$phase] ?? null;

                if (! is_int($rank) || $rank < 1) {
                    throw new InvalidArgumentException('Each contestant must have a positive integer rank for every configured phase.');
                }

                $normalizedRanks[$phase] = $rank;
            }

            $rankSums[] = [
                'contestant_id' => $contestantId,
                'rank_sum' => array_sum($normalizedRanks),
            ];
        }

        usort($rankSums, static fn (array $first, array $second): int => $first['rank_sum'] <=> $second['rank_sum']);

        $results = [];
        $nextRank = 1;
        $rankGroups = [];

        foreach ($rankSums as $entry) {
            $rankGroups[$entry['rank_sum']][] = $entry;
        }

        foreach ($rankGroups as $group) {
            $needsCommitteeDecision = count($group) > 1 && $nextRank <= 3;
            foreach ($group as $entry) {
                $results[] = [
                    'contestant_id' => $entry['contestant_id'],
                    'rank_sum' => $entry['rank_sum'],
                    'final_rank' => $needsCommitteeDecision ? null : $nextRank,
                    'needs_committee_decision' => $needsCommitteeDecision,
                    'is_disqualified' => false,
                ];
            }
            $nextRank += count($group);
        }

        foreach (array_keys($disqualified) as $contestantId) {
            $results[] = [
                'contestant_id' => $contestantId,
                'rank_sum' => null,
                'final_rank' => null,
                'needs_committee_decision' => false,
                'is_disqualified' => true,
            ];
        }

        return $results;
    }
}
