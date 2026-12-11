<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Contestant;
use App\Models\ContestCategory;
use App\Models\Division;
use App\Models\FinalResult;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SchoolPaperDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_dashboard_indicates_school_paper_as_one_phase_and_shows_all_standings(): void
    {
        Role::findOrCreate('RTWG_admin', 'web');

        $category = ContestCategory::factory()->create([
            'name' => 'News',
            'type' => 'school_paper',
        ]);
        $contest = Contest::factory()->for($category, 'category')->create([
            'level' => 'Elementary',
            'language' => 'English',
            'status' => 'published',
        ]);
        $division = Division::factory()->create([
            'code' => 'ADN',
            'name' => 'Agusan del Norte',
        ]);
        $contestant = Contestant::factory()->for($division)->for($contest)->create();
        FinalResult::create([
            'contest_id' => $contest->id,
            'contestant_id' => $contestant->id,
            'rank_sum' => 1,
            'final_rank' => 1,
            'is_disqualified' => false,
        ]);

        $admin = User::factory()->create();
        $admin->assignRole('RTWG_admin');

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('School Paper')
            ->assertSee('1 phase');

        $this->actingAs($admin)
            ->get(route('dashboard.school-papers'))
            ->assertOk()
            ->assertSee('School Paper Dashboard')
            ->assertSee('Top 5 Performing Divisions — Overall')
            ->assertSee('Elementary English')
            ->assertSee('Secondary Filipino')
            ->assertSee('School Paper · 1 Phase')
            ->assertSee('ADN')
            ->assertViewHas(
                'standings',
                fn (array $standings): bool => count($standings) === 7
                    && $standings['overall'][0]['division_code'] === 'ADN'
            );
    }

    public function test_tabulator_can_open_school_paper_dashboard(): void
    {
        Role::findOrCreate('tabulator', 'web');

        $tabulator = User::factory()->create();
        $tabulator->assignRole('tabulator');

        $this->actingAs($tabulator)
            ->get(route('dashboard.school-papers'))
            ->assertOk();
    }
}
