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
