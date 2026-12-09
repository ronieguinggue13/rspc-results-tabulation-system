<?php

namespace App\Services\Tabulation;

use InvalidArgumentException;

class GroupRanker
{
    public function rank(array $rankingsByJudge, array $disqualifiedIds = []): array
    {
        $disqualified = [];

        foreach ($disqualifiedIds as $contestantId) {
            $disqualified[(string) $contestantId] = $contestantId;
        }

        if ($rankingsByJudge === []) {
            if ($disqualified === []) {
                throw new InvalidArgumentException('At least one judge ranking is required.');
            }

            return array_map(
                static fn ($contestantId): array => [
                    'contestant_id' => $contestantId,
                    'rank_total' => null,
                    'rank' => null,
                    'is_disqualified' => true,
                ],
                array_values($disqualified)
            );
        }

        $expectedContestants = null;
        $rankTotals = [];

        foreach ($rankingsByJudge as $judgeId => $contestantRanks) {
            if (! is_array($contestantRanks) || $contestantRanks === []) {
                throw new InvalidArgumentException('Each judge must provide rankings for the eligible teams.');
            }

            $currentContestants = [];

            foreach ($contestantRanks as $contestantId => $rank) {
                $contestantKey = (string) $contestantId;

                if ($contestantKey === '' || ! is_int($rank) || $rank < 1) {
                    throw new InvalidArgumentException('Contestant identifiers and team ranks must be valid positive integers.');
                }

                if (! isset($disqualified[$contestantKey])) {
                    $currentContestants[$contestantKey] = $contestantId;
                }
            }

            $currentKeys = array_keys($currentContestants);
            sort($currentKeys);

            if ($expectedContestants === null) {
                $expectedContestants = $currentKeys;
            } elseif ($currentKeys !== $expectedContestants) {
                throw new InvalidArgumentException('Every judge must rank the same eligible teams.');
            }

            $eligibleRanks = [];

            foreach ($contestantRanks as $contestantId => $rank) {
                $contestantKey = (string) $contestantId;

                if (isset($currentContestants[$contestantKey])) {
                    $eligibleRanks[$contestantKey] = $rank;
                }
            }

            foreach ($eligibleRanks as $contestantKey => $originalRank) {
                $rank = count(array_filter(
                    $eligibleRanks,
                    static fn (int $otherRank): bool => $otherRank < $originalRank
                )) + 1;
                $contestantId = $currentContestants[$contestantKey];

                $rankTotals[$contestantKey]['contestant_id'] = $contestantId;
                $rankTotals[$contestantKey]['rank_total'] = ($rankTotals[$contestantKey]['rank_total'] ?? 0) + $rank;
            }
        }

        $eligibleResults = array_values(array_map(
            static fn (array $entry): array => $entry + [
                'rank' => null,
                'is_disqualified' => false,
            ],
            $rankTotals
        ));

        usort($eligibleResults, static fn (array $first, array $second): int => $first['rank_total'] <=> $second['rank_total']);

        $previousTotal = null;
        $rank = 0;

        foreach ($eligibleResults as $index => &$result) {
            if ($index === 0 || $result['rank_total'] !== $previousTotal) {
                $rank = $index + 1;
            }

            $result['rank'] = $rank;
            $previousTotal = $result['rank_total'];
        }

        unset($result);

        $disqualifiedResults = array_map(
            static fn ($contestantId): array => [
                'contestant_id' => $contestantId,
                'rank_total' => null,
                'rank' => null,
                'is_disqualified' => true,
            ],
            array_values($disqualified)
        );

        return [...$eligibleResults, ...$disqualifiedResults];
    }
}
