<?php

namespace App\Services\Tabulation;

use InvalidArgumentException;

class SchoolPaperStandingService
{
    public const LENSES = [
        'overall',
        'elementary',
        'elementary_english',
        'elementary_filipino',
        'secondary',
        'secondary_english',
        'secondary_filipino',
    ];

    public function calculate(array $contestResults): array
    {
        $standings = [];

        foreach (self::LENSES as $lens) {
            $standings[$lens] = $this->calculateLens($contestResults, $lens);
        }

        return $standings;
    }

    private function calculateLens(array $contestResults, string $lens): array
    {
        $divisions = [];

        foreach ($contestResults as $result) {
            if (
                ! is_array($result)
                || ! isset(
                    $result['division_id'],
                    $result['division_code'],
                    $result['division_name'],
                    $result['level'],
                    $result['language'],
                    $result['rank']
                )
                || ! is_numeric($result['rank'])
            ) {
                throw new InvalidArgumentException('Each school-paper result must include division, level, language, and rank.');
            }

            if (! $this->matchesLens($lens, $result['level'], $result['language'])) {
                continue;
            }

            if ((bool) ($result['is_disqualified'] ?? false)) {
                continue;
            }

            $rank = (int) $result['rank'];

            if ($rank < 1 || $rank > 5) {
                continue;
            }

            $divisionKey = (string) $result['division_id'];
            $divisions[$divisionKey] ??= [
                'division_id' => $result['division_id'],
                'division_code' => $result['division_code'],
                'division_name' => $result['division_name'],
                'top_five_count' => 0,
                'rank_sum' => 0,
                'best_rank' => null,
                'rank_1' => 0,
                'rank_2' => 0,
                'rank_3' => 0,
                'rank_4' => 0,
                'rank_5' => 0,
            ];

            $divisions[$divisionKey]['top_five_count']++;
            $divisions[$divisionKey]['rank_sum'] += $rank;
            $divisions[$divisionKey]['rank_'.$rank]++;
            $divisions[$divisionKey]['best_rank'] = $divisions[$divisionKey]['best_rank'] === null
                ? $rank
                : min($divisions[$divisionKey]['best_rank'], $rank);
        }

        $ranked = array_values($divisions);

        usort($ranked, static function (array $first, array $second): int {
            return $second['top_five_count'] <=> $first['top_five_count']
                ?: $first['rank_sum'] <=> $second['rank_sum']
                ?: ($first['best_rank'] ?? PHP_INT_MAX) <=> ($second['best_rank'] ?? PHP_INT_MAX)
                ?: strcmp((string) $first['division_code'], (string) $second['division_code']);
        });

        $ranked = array_slice($ranked, 0, 5);
        $previousTieKey = null;
        $rank = 0;

        foreach ($ranked as $index => &$division) {
            $tieKey = $division['top_five_count'].'|'.$division['rank_sum'].'|'.$division['best_rank'];

            if ($index === 0 || $tieKey !== $previousTieKey) {
                $rank = $index + 1;
            }

            $division['standing_rank'] = $rank;
            $previousTieKey = $tieKey;
        }

        unset($division);

        return $ranked;
    }

    private function matchesLens(string $lens, string $level, string $language): bool
    {
        return match ($lens) {
            'overall' => true,
            'elementary' => $level === 'Elementary',
            'elementary_english' => $level === 'Elementary' && $language === 'English',
            'elementary_filipino' => $level === 'Elementary' && $language === 'Filipino',
            'secondary' => $level === 'Secondary',
            'secondary_english' => $level === 'Secondary' && $language === 'English',
            'secondary_filipino' => $level === 'Secondary' && $language === 'Filipino',
            default => throw new InvalidArgumentException('Unsupported school-paper standing lens.'),
        };
    }
}
