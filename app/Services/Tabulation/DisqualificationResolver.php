<?php

namespace App\Services\Tabulation;

use InvalidArgumentException;

class DisqualificationResolver
{
    private const DISQUALIFYING_REASONS = [
        'plagiarism',
        'late_laptop_submission',
        'unauthorized_equipment',
        'identifying_marks',
    ];

    public function resolve(array $reasonByContestant, array $criteria): array
    {
        $infomercialCriteria = [];

        foreach ($criteria as $criterion) {
            if (! isset($criterion['id'], $criterion['name'])) {
                throw new InvalidArgumentException('Each criterion must define an id and name.');
            }

            if (str_starts_with(strtolower(trim((string) $criterion['name'])), 'infomercial')) {
                $infomercialCriteria[] = $criterion['id'];
            }
        }

        $disqualifiedIds = [];
        $reasonsByContestant = [];
        $zeroedCriteriaByContestant = [];

        foreach ($reasonByContestant as $contestantId => $reasons) {
            $reasons = is_array($reasons) ? $reasons : [$reasons];

            if ($reasons === []) {
                throw new InvalidArgumentException('A disqualification record must include at least one reason.');
            }

            foreach ($reasons as $reason) {
                if (! is_string($reason)) {
                    throw new InvalidArgumentException('Disqualification reasons must be strings.');
                }

                if (in_array($reason, self::DISQUALIFYING_REASONS, true)) {
                    $disqualifiedIds[(string) $contestantId] = $contestantId;
                    $reasonsByContestant[(string) $contestantId][] = $reason;

                    continue;
                }

                if ($reason === 'copyrighted_music_in_infomercial') {
                    if (count($infomercialCriteria) !== 1) {
                        throw new InvalidArgumentException('Exactly one Infomercial criterion is required for this penalty.');
                    }

                    $zeroedCriteriaByContestant[(string) $contestantId][] = $infomercialCriteria[0];
                    $reasonsByContestant[(string) $contestantId][] = $reason;

                    continue;
                }

                throw new InvalidArgumentException('Unsupported disqualification reason.');
            }
        }

        return [
            'disqualified_ids' => array_values($disqualifiedIds),
            'reasons_by_contestant' => $reasonsByContestant,
            'zeroed_criteria_by_contestant' => $zeroedCriteriaByContestant,
        ];
    }
}
