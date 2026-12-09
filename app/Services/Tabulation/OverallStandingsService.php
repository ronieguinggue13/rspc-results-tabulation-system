<?php

namespace App\Services\Tabulation;

use InvalidArgumentException;

class OverallStandingsService
{
    public function calculate(array $contestResults, ?array $placementPoints = null): array
    {
        $placementPoints ??= config('tabulation.placement_points');

        if (! is_array($placementPoints)) {
            throw new InvalidArgumentException('Placement points must be configured as a rank-to-points map.');
        }

        $pointsByRank = [];

        foreach ([1, 2, 3] as $rank) {
            $points = $placementPoints[$rank] ?? $placementPoints[(string) $rank] ?? null;

            if (! is_numeric($points) || ! is_finite((float) $points) || (float) $points < 0) {
                throw new InvalidArgumentException('Placement points must define non-negative numeric values for ranks 1–3.');
            }

            $pointsByRank[$rank] = (float) $points;
        }

        $divisions = [];
        $awardedContests = [];

        foreach ($contestResults as $result) {
            if (
                ! is_array($result)
                || ! isset(
                    $result['division_id'],
                    $result['division_code'],
                    $result['division_name'],
                    $result['contest_id'],
                    $result['contest_type']
                )
                || ! array_key_exists('rank', $result)
                || ! array_key_exists('is_disqualified', $result)
            ) {
                throw new InvalidArgumentException('Each contest result must include division, contest, rank, and disqualification data.');
            }

            if (! in_array($result['contest_type'], ['individual', 'group', 'school_paper'], true)) {
                throw new InvalidArgumentException('A contest result has an unsupported contest type.');
            }

            $divisionKey = (string) $result['division_id'];

            $divisions[$divisionKey] ??= [
                'division_id' => $result['division_id'],
                'division_code' => $result['division_code'],
                'division_name' => $result['division_name'],
                'total_points' => 0.0,
                'contest_breakdown' => [],
            ];

            if (
                $result['contest_type'] === 'school_paper'
                || (bool) $result['is_disqualified']
                || ! is_numeric($result['rank'])
            ) {
                continue;
            }

            $rank = (int) $result['rank'];

            if ((float) $result['rank'] !== (float) $rank || ! isset($pointsByRank[$rank])) {
                continue;
            }

            $contestKey = (string) $result['contest_id'];

            if (isset($awardedContests[$divisionKey][$contestKey])) {
                throw new InvalidArgumentException('A division can receive points only once per contest.');
            }

            $awardedContests[$divisionKey][$contestKey] = true;
            $points = $pointsByRank[$rank];
            $divisions[$divisionKey]['total_points'] += $points;
            $divisions[$divisionKey]['contest_breakdown'][] = [
                'contest_id' => $result['contest_id'],
                'rank' => $rank,
                'points_awarded' => $points,
            ];
        }

        $standings = array_values($divisions);

        foreach ($standings as &$division) {
            $division['total_points'] = round($division['total_points'], 2);
            usort(
                $division['contest_breakdown'],
                static fn (array $first, array $second): int => (string) $first['contest_id'] <=> (string) $second['contest_id']
            );
        }

        unset($division);

        usort($standings, static function (array $first, array $second): int {
            return $second['total_points'] <=> $first['total_points']
                ?: strcmp((string) $first['division_code'], (string) $second['division_code']);
        });

        $previousTotal = null;
        $rank = 0;

        foreach ($standings as $index => &$division) {
            if ($index === 0 || $division['total_points'] !== $previousTotal) {
                $rank = $index + 1;
            }

            $division['rank'] = $rank;
            $previousTotal = $division['total_points'];
        }

        unset($division);

        return $standings;
    }
}
