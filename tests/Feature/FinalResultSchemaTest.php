<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Contestant;
use App\Models\FinalResult;
use App\Models\PhaseResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FinalResultSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_final_results_have_a_cast_committee_decision_flag(): void
    {
        $this->assertTrue(Schema::hasColumn('final_results', 'needs_committee_decision'));

        $result = new FinalResult(['needs_committee_decision' => 1]);

        $this->assertTrue($result->needs_committee_decision);
    }

    public function test_default_placement_points_are_configured_as_ten_seven_and_five(): void
    {
        $this->assertSame([1 => 10, 2 => 7, 3 => 5], config('tabulation.placement_points'));
    }

    public function test_final_result_score_column_supports_decimals(): void
    {
        $type = Schema::getColumnType('final_results', 'rank_sum');

        $this->assertSame(DB::getDriverName() === 'sqlite' ? 'numeric' : 'decimal', $type);
        $this->assertSame('3', (string) (new FinalResult(['rank_sum' => '3.00']))->rank_sum);
        $this->assertSame('83.39', (string) (new FinalResult(['rank_sum' => '83.39']))->rank_sum);
    }

    public function test_rollback_rejects_fractional_scores(): void
    {
        $contest = Contest::factory()->create();
        $contestant = Contestant::factory()->for($contest)->create();
        FinalResult::create([
            'contest_id' => $contest->id,
            'contestant_id' => $contestant->id,
            'rank_sum' => 83.39,
        ]);
        $migration = require database_path('migrations'.DIRECTORY_SEPARATOR.'2026_12_16_000001_preserve_fractional_final_result_scores.php');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Cannot restore integer rank sums');
        $migration->down();
    }

    public function test_rank_migration_rollback_rejects_fractional_ranks(): void
    {
        $contest = Contest::factory()->create();
        $contestant = Contestant::factory()->for($contest)->create();
        FinalResult::create([
            'contest_id' => $contest->id,
            'contestant_id' => $contestant->id,
            'final_rank' => 4.5,
        ]);
        $migration = require database_path('migrations'.DIRECTORY_SEPARATOR.'2026_12_17_000004_allow_fractional_result_ranks.php');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Cannot restore integer ranks');
        $migration->down();
    }

    public function test_rank_migration_rollback_rejects_fractional_phase_ranks(): void
    {
        $contest = Contest::factory()->create();
        $contestant = Contestant::factory()->for($contest)->create();
        PhaseResult::create([
            'contest_id' => $contest->id,
            'contestant_id' => $contestant->id,
            'phase' => 1,
            'total_score' => 0,
            'rank' => 4.5,
        ]);
        $migration = require database_path('migrations'.DIRECTORY_SEPARATOR.'2026_12_17_000004_allow_fractional_result_ranks.php');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Cannot restore integer ranks');
        $migration->down();
    }
}
