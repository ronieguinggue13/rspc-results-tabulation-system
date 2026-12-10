<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Contestant;
use App\Models\ContestCategory;
use App\Models\Division;
use App\Models\User;
use App\Services\SchoolPaperOffenseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchoolPaperOffenseTest extends TestCase
{
    use RefreshDatabase;

    public function test_school_paper_plagiarism_actions_follow_offense_count(): void
    {
        $category = ContestCategory::factory()->create([
            'name' => 'News',
            'type' => 'school_paper',
        ]);
        $contest = Contest::factory()->for($category, 'category')->create();
        $division = Division::factory()->create();
        $contestant = Contestant::factory()->for($division)->for($contest)->create();
        $admin = User::factory()->create();
        $service = app(SchoolPaperOffenseService::class);

        $first = $service->record($contestant, $admin->id, '127.0.0.1');
        $second = $service->record($contestant, $admin->id, '127.0.0.1');
        $third = $service->record($contestant, $admin->id, '127.0.0.1');

        $this->assertSame(1, $first->offense_count);
        $this->assertSame('disqualified', $first->action);
        $this->assertSame(2, $second->offense_count);
        $this->assertSame('notify_sds', $second->action);
        $this->assertSame(3, $third->offense_count);
        $this->assertSame('three_year_ban', $third->action);
        $this->assertDatabaseHas('final_results', [
            'contest_id' => $contest->id,
            'contestant_id' => $contestant->id,
            'is_disqualified' => true,
            'dq_reason' => 'plagiarism',
        ]);
        $this->assertDatabaseCount('school_paper_offenses', 3);
    }
}
