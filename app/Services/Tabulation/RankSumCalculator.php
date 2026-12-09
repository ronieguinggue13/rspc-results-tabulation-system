<?php

namespace App\Services\Tabulation;

use InvalidArgumentException;

class RankSumCalculator
{
    public function __construct(private readonly TieBreaker $tieBreaker) {}

    public function calculate(array $phaseRanksByContestant, array $disqualifiedIds = []): array
    {
        $disqualified = array_fill_keys(array_map('strval', $disqualifiedIds), true);
        $rankSums = [];

        foreach ($phaseRanksByContestant as $contestantId => $phaseRanks) {
            if (isset($disqualified[(string) $contestantId])) {
                continue;
            }

            if (! is_array($phaseRanks)) {
                throw new InvalidArgumentException('Each contestant must have a rank for phases 1, 2, and 3.');
            }

            $normalizedRanks = [];

            foreach ([1, 2, 3] as $phase) {
                $rank = $phaseRanks[$phase] ?? null;

                if (! is_int($rank) || $rank < 1) {
                    throw new InvalidArgumentException('Each contestant must have a positive integer rank for phases 1, 2, and 3.');
                }

                $normalizedRanks[$phase] = $rank;
            }

            $rankSums[] = [
                'contestant_id' => $contestantId,
                'rank_sum' => array_sum($normalizedRanks),
                'phase_ranks' => $normalizedRanks,
            ];
        }

        usort($rankSums, function (array $first, array $second): int {
            return $first['rank_sum'] <=> $second['rank_sum']
                ?: $this->tieBreaker->compare($first['phase_ranks'], $second['phase_ranks']);
        });

        $results = [];
        $nextRank = 1;
        $rankGroups = [];

        foreach ($rankSums as $entry) {
            $rankGroups[$entry['rank_sum']][] = $entry;
        }

        foreach ($rankGroups as $group) {
            $index = 0;

            while ($index < count($group)) {
                $tiedEntries = [$group[$index]];
                $nextIndex = $index + 1;

                while (
                    $nextIndex < count($group)
                    && $this->tieBreaker->compare(
                        $group[$index]['phase_ranks'],
                        $group[$nextIndex]['phase_ranks']
                    ) === 0
                ) {
                    $tiedEntries[] = $group[$nextIndex];
                    $nextIndex++;
                }

                $needsCommitteeDecision = count($tiedEntries) > 1;

                foreach ($tiedEntries as $entry) {
                    $results[] = [
                        'contestant_id' => $entry['contestant_id'],
                        'rank_sum' => $entry['rank_sum'],
                        'final_rank' => $needsCommitteeDecision ? null : $nextRank,
                        'needs_committee_decision' => $needsCommitteeDecision,
                        'is_disqualified' => false,
                    ];
                }

                $nextRank += count($tiedEntries);
                $index = $nextIndex;
            }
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
