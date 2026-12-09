<?php

namespace Tests\Feature;

use App\Models\FinalResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
