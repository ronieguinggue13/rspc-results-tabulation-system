<?php

namespace Tests\Unit;

use App\Services\Tabulation\TimeDeductionCalculator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class TimeDeductionCalculatorTest extends TestCase
{
    public function test_radio_time_deduction_boundaries_apply_to_overtime_and_undertime(): void
    {
        $calculator = new TimeDeductionCalculator;

        foreach ([
            [0, 0],
            [10, 1],
            [11, 2],
            [20, 2],
            [21, 3],
            [40, 3],
            [41, 4],
            [60, 4],
            [61, 5],
            [-11, 2],
        ] as [$seconds, $expected]) {
            $this->assertSame($expected, $calculator->calculate('radio', $seconds)['deduction_points']);
        }
    }

    public function test_tv_time_bands_and_award_ineligibility_boundaries(): void
    {
        $calculator = new TimeDeductionCalculator;

        foreach ([
            [15, 1],
            [16, 2],
            [45, 2],
            [46, 3],
            [90, 3],
            [91, 4],
            [120, 4],
            [121, 5],
            [135, 5],
        ] as [$seconds, $expected]) {
            $result = $calculator->calculate('tv', $seconds);
            $this->assertSame($expected, $result['deduction_points']);
            $this->assertSame([], $result['ineligible_awards']);
        }

        $this->assertSame(
            ['Best Technical', 'Best TV Production'],
            $calculator->calculate('tv', 136)['ineligible_awards']
        );
        $this->assertSame(2, $calculator->calculate('tv', -16)['deduction_points']);
        $this->assertSame([], $calculator->calculate('tv', -136)['ineligible_awards']);
    }

    public function test_desktop_publishing_deducts_overtime_only(): void
    {
        $calculator = new TimeDeductionCalculator;

        foreach ([
            [0, 0],
            [-60, 0],
            [300, 1],
            [301, 2],
            [600, 2],
            [601, 3],
            [900, 3],
            [901, 4],
            [1200, 4],
            [1201, 5],
        ] as [$seconds, $expected]) {
            $this->assertSame(
                $expected,
                $calculator->calculate('collaborative_desktop_publishing', $seconds)['deduction_points']
            );
        }

        $this->assertSame(
            'overall_score',
            $calculator->calculate('collaborative_desktop_publishing', 300)['deduction_target']
        );
    }

    public function test_unknown_contest_type_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new TimeDeductionCalculator)->calculate('online_publishing', 10);
    }
}
