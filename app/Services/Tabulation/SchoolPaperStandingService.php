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
        return $this->calculateStandings($contestResults, false);
    }

    public function calculatePapers(array $contestResults): array
    {
        return $this->calculateStandings($contestResults, true);
    }

    private function calculateStandings(array $contestResults, bool $byPaper): array
    {
        $standings = [];

        foreach (self::LENSES as $lens) {
            $standings[$lens] = $this->calculateLens($contestResults, $lens, $byPaper);
        }

        return $standings;
    }

    private function calculateLens(array $contestResults, string $lens, bool $byPaper): array
    {
        $groups = [];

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
                || ($byPaper && ! isset($result['paper_id'], $result['paper_name']))
            ) {
                throw new InvalidArgumentException($byPaper
                    ? 'Each school-paper result must include a publication, division, level, language, and rank.'
                    : 'Each school-paper result must include division, level, language, and rank.');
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

            $groupKey = (string) ($byPaper ? $result['paper_id'] : $result['division_id']);
            $identity = $byPaper
                ? [
                    'paper_id' => $result['paper_id'],
                    'paper_name' => $result['paper_name'],
                    'division_codes' => [],
                ]
                : [
                    'division_id' => $result['division_id'],
                    'division_code' => $result['division_code'],
                    'division_name' => $result['division_name'],
                ];
            $groups[$groupKey] ??= $identity + [
                'top_five_count' => 0,
                'rank_sum' => 0,
                'best_rank' => null,
                'rank_1' => 0,
                'rank_2' => 0,
                'rank_3' => 0,
                'rank_4' => 0,
                'rank_5' => 0,
            ];

            if ($byPaper) {
                $groups[$groupKey]['division_codes'][$result['division_code']] = true;
            }
            $groups[$groupKey]['top_five_count']++;
            $groups[$groupKey]['rank_sum'] += $rank;
            $groups[$groupKey]['rank_'.$rank]++;
            $groups[$groupKey]['best_rank'] = $groups[$groupKey]['best_rank'] === null
                ? $rank
                : min($groups[$groupKey]['best_rank'], $rank);
        }

        $ranked = array_values($groups);

        usort($ranked, static function (array $first, array $second) use ($byPaper): int {
            return $second['top_five_count'] <=> $first['top_five_count']
                ?: $first['rank_sum'] <=> $second['rank_sum']
                ?: ($first['best_rank'] ?? PHP_INT_MAX) <=> ($second['best_rank'] ?? PHP_INT_MAX)
                ?: ($byPaper
                    ? strcasecmp((string) $first['paper_name'], (string) $second['paper_name'])
                    : strcmp((string) $first['division_code'], (string) $second['division_code']));
        });

        $ranked = array_slice($ranked, 0, 5);
        $previousTieKey = null;
        $rank = 0;

        foreach ($ranked as $index => &$group) {
            if ($byPaper) {
                $group['division_codes'] = array_keys($group['division_codes']);
                sort($group['division_codes']);
            }
            $tieKey = $group['top_five_count'].'|'.$group['rank_sum'].'|'.$group['best_rank'];

            if ($index === 0 || $tieKey !== $previousTieKey) {
                $rank = $index + 1;
            }

            $group['standing_rank'] = $rank;
            $previousTieKey = $tieKey;
        }

        unset($group);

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
