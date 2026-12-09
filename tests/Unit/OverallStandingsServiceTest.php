<?php

namespace Tests\Unit;

use App\Services\Tabulation\OverallStandingsService;
use PHPUnit\Framework\TestCase;

class OverallStandingsServiceTest extends TestCase
{
    public function test_standings_apply_configured_points_and_exclude_school_paper_and_disqualified_results(): void
    {
        $standings = (new OverallStandingsService)->calculate([
            $this->makeContestResult(1, 'ADN', 'Agusan del Norte', 101, 'individual', 1),
            $this->makeContestResult(2, 'ADS', 'Agusan del Sur', 102, 'group', 2),
            $this->makeContestResult(3, 'BAY', 'Bayugan City', 103, 'school_paper', 1),
            $this->makeContestResult(4, 'BIS', 'Bislig City', 104, 'individual', 1, true),
            $this->makeContestResult(5, 'BXU', 'Butuan City', 105, 'group', 4),
            $this->makeContestResult(6, 'DIN', 'Dinagat Islands', 106, 'individual', 3),
        ], [1 => 12, 2 => 8, 3 => 4]);

        $byCode = array_column($standings, null, 'division_code');

        $this->assertSame(12.0, $byCode['ADN']['total_points']);
        $this->assertSame(8.0, $byCode['ADS']['total_points']);
        $this->assertSame(0.0, $byCode['BAY']['total_points']);
        $this->assertSame(0.0, $byCode['BIS']['total_points']);
        $this->assertSame(0.0, $byCode['BXU']['total_points']);
        $this->assertSame(4.0, $byCode['DIN']['total_points']);
        $this->assertSame(1, $byCode['ADN']['rank']);
        $this->assertSame(2, $byCode['ADS']['rank']);
        $this->assertSame(3, $byCode['DIN']['rank']);
        $this->assertSame(4, $byCode['BAY']['rank']);
        $this->assertSame(4, $byCode['BIS']['rank']);
        $this->assertSame(4, $byCode['BXU']['rank']);
        $this->assertSame(101, $byCode['ADN']['contest_breakdown'][0]['contest_id']);
        $this->assertSame(1, $byCode['ADN']['contest_breakdown'][0]['rank']);
    }

    private function makeContestResult(
        int $divisionId,
        string $divisionCode,
        string $divisionName,
        int $contestId,
        string $contestType,
        ?int $rank,
        bool $isDisqualified = false
    ): array {
        return [
            'division_id' => $divisionId,
            'division_code' => $divisionCode,
            'division_name' => $divisionName,
            'contest_id' => $contestId,
            'contest_type' => $contestType,
            'rank' => $rank,
            'is_disqualified' => $isDisqualified,
        ];
    }
}
