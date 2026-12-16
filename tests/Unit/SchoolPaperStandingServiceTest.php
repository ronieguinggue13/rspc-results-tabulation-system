<?php

namespace Tests\Unit;

use App\Services\Tabulation\SchoolPaperStandingService;
use PHPUnit\Framework\TestCase;

class SchoolPaperStandingServiceTest extends TestCase
{
    public function test_school_paper_standings_support_all_required_lenses(): void
    {
        $service = new SchoolPaperStandingService;

        $standings = $service->calculate([
            $this->fixtureResult(1, 'ADN', 'Agusan del Norte', 'Elementary', 'English', 1),
            $this->fixtureResult(1, 'ADN', 'Agusan del Norte', 'Elementary', 'Filipino', 3),
            $this->fixtureResult(2, 'ADS', 'Agusan del Sur', 'Elementary', 'English', 2),
            $this->fixtureResult(2, 'ADS', 'Agusan del Sur', 'Secondary', 'English', 1),
            $this->fixtureResult(3, 'BAY', 'Bayugan City', 'Secondary', 'Filipino', 5),
        ]);

        $this->assertSame('ADS', $standings['overall'][0]['division_code']);
        $this->assertSame(2, $standings['elementary'][0]['top_five_count']);
        $this->assertSame('ADN', $standings['elementary_english'][0]['division_code']);
        $this->assertSame('ADN', $standings['elementary_filipino'][0]['division_code']);
        $this->assertSame('ADS', $standings['secondary_english'][0]['division_code']);
        $this->assertSame('BAY', $standings['secondary_filipino'][0]['division_code']);
        $this->assertSame('ADS', $standings['secondary'][0]['division_code']);
        $this->assertCount(7, $standings);
    }

    public function test_publications_are_ranked_by_placements_and_rank_sum_across_all_lenses(): void
    {
        $results = [];
        foreach ([
            ['Beacon', 'Elementary', 'English', 1, false],
            ['Beacon', 'Secondary', 'Filipino', 4, false],
            ['Gazette', 'Elementary', 'Filipino', 2, false],
            ['Gazette', 'Secondary', 'English', 3, false],
            ['Chronicle', 'Secondary', 'English', 1, false],
            ['Daily', 'Elementary', 'English', 2, false],
            ['Echo', 'Secondary', 'Filipino', 3, false],
            ['Forum', 'Elementary', 'Filipino', 4, false],
            ['Disqualified', 'Elementary', 'English', 1, true],
            ['Sixth', 'Elementary', 'English', 6, false],
        ] as [$paper, $level, $language, $rank, $disqualified]) {
            $results[] = $this->fixtureResult(1, 'ADN', 'Agusan del Norte', $level, $language, $rank) + [
                'paper_id' => $paper,
                'paper_name' => $paper,
            ];
            $results[array_key_last($results)]['is_disqualified'] = $disqualified;
        }

        $standings = (new SchoolPaperStandingService)->calculatePapers($results);
        $this->assertCount(7, $standings);
        $this->assertCount(5, $standings['overall']);
        $this->assertSame('Beacon', $standings['overall'][0]['paper_name']);
        $this->assertSame('Gazette', $standings['overall'][1]['paper_name']);
        $this->assertSame(2, $standings['overall'][0]['top_five_count']);
        $this->assertSame(5, $standings['overall'][0]['rank_sum']);
        $this->assertSame('Beacon', $standings['elementary_english'][0]['paper_name']);
        $this->assertSame('Gazette', $standings['elementary_filipino'][0]['paper_name']);
        $this->assertSame('Chronicle', $standings['secondary_english'][0]['paper_name']);
        $this->assertSame('Echo', $standings['secondary_filipino'][0]['paper_name']);
        $this->assertNotContains('Disqualified', array_column($standings['overall'], 'paper_name'));
        $this->assertNotContains('Sixth', array_column($standings['overall'], 'paper_name'));
    }

    private function fixtureResult(
        int $divisionId,
        string $divisionCode,
        string $divisionName,
        string $level,
        string $language,
        int $rank
    ): array {
        return [
            'division_id' => $divisionId,
            'division_code' => $divisionCode,
            'division_name' => $divisionName,
            'level' => $level,
            'language' => $language,
            'rank' => $rank,
            'is_disqualified' => false,
        ];
    }
}
