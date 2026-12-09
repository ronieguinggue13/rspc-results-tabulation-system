<?php

namespace App\Services\Tabulation;

use InvalidArgumentException;

class TimeDeductionCalculator
{
    public function calculate(string $contestType, int $secondsOverUnder): array
    {
        $absoluteSeconds = abs($secondsOverUnder);
        $ineligibleAwards = [];

        switch ($contestType) {
            case 'radio':
                $deduction = $this->deductionForBands($absoluteSeconds, [
                    [10, 1],
                    [20, 2],
                    [40, 3],
                    [60, 4],
                    [PHP_INT_MAX, 5],
                ]);
                $target = 'adherence_to_time';
                break;

            case 'tv':
                $deduction = $this->deductionForBands($absoluteSeconds, [
                    [15, 1],
                    [45, 2],
                    [90, 3],
                    [120, 4],
                    [PHP_INT_MAX, 5],
                ]);
                $target = 'adherence_to_time';

                if ($secondsOverUnder > 135) {
                    $ineligibleAwards = ['Best Technical', 'Best TV Production'];
                }

                break;

            case 'collaborative_desktop_publishing':
                $deduction = $secondsOverUnder > 0
                    ? $this->deductionForBands($secondsOverUnder, [
                        [300, 1],
                        [600, 2],
                        [900, 3],
                        [1200, 4],
                        [PHP_INT_MAX, 5],
                    ])
                    : 0;
                $target = 'overall_score';
                break;

            default:
                throw new InvalidArgumentException('Unsupported contest type for time deductions.');
        }

        return [
            'contest_type' => $contestType,
            'seconds_over_under' => $secondsOverUnder,
            'deduction_points' => $deduction,
            'deduction_target' => $target,
            'ineligible_awards' => $ineligibleAwards,
        ];
    }

    private function deductionForBands(int $seconds, array $bands): int
    {
        foreach ($bands as [$upperBound, $points]) {
            if ($seconds <= $upperBound) {
                return $seconds === 0 ? 0 : $points;
            }
        }

        throw new InvalidArgumentException('The time deduction bands do not cover the entered duration.');
    }
}
