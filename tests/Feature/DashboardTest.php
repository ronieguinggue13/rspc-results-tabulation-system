<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Contestant;
use App\Models\ContestCategory;
use App\Models\Criterion;
use App\Models\Division;
use App\Models\FinalResult;
use App\Models\Judge;
use App\Models\Score;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_judge_dashboard_only_shows_assigned_contests_and_phases(): void
    {
        $fixture = $this->createDashboardFixture();

        $response = $this->actingAs($fixture['judge_user'])->get(route('dashboard'));

        $response->assertOk()
            ->assertSee('News Writing')
            ->assertDontSee('Feature Writing')
            ->assertSee('Phase 1')
            ->assertSee('Phase 2')
            ->assertSee('1 / 2')
            ->assertSee('Showing only contests and phases assigned to you.')
            ->assertViewHas('summary', fn (array $summary): bool => $summary['contest_count'] === 1
                && $summary['completed_sheets'] === 1
                && $summary['assigned_sheets'] === 2);
    }

    public function test_admin_dashboard_includes_all_contests_and_summary_counts(): void
    {
        $fixture = $this->createDashboardFixture();
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('RTWG_admin', 'web'));

        $response = $this->actingAs($admin)->get(route('dashboard'));

        $response->assertOk()
            ->assertSee('News Writing')
            ->assertSee('Feature Writing')
            ->assertSee('1 / 3')
            ->assertSee('Pending ties')
            ->assertSee('Locked contests')
            ->assertViewHas('summary', fn (array $summary): bool => $summary['contest_count'] === 2
                && $summary['completed_sheets'] === 1
                && $summary['assigned_sheets'] === 3
                && $summary['pending_ties'] === 1
                && $summary['locked_contests'] === 1);
    }

    public function test_dashboard_filter_limits_progress_and_summary_to_selected_group(): void
    {
        $this->createDashboardFixture();
        $groupCategory = ContestCategory::factory()->create([
            'name' => 'Broadcasting',
            'type' => 'group',
        ]);
        Contest::factory()->for($groupCategory, 'category')->create();
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('RTWG_admin', 'web'));

        $this->actingAs($admin)
            ->get(route('dashboard', ['group' => 'group']))
            ->assertOk()
            ->assertSee('Broadcasting')
            ->assertDontSee('News Writing')
            ->assertDontSee('Feature Writing')
            ->assertViewHas('summary', fn (array $summary): bool => $summary['contest_count'] === 1)
            ->assertViewHas('groupFilter', 'group');
    }

    public function test_accounts_without_a_dashboard_role_do_not_see_contest_data(): void
    {
        $this->createDashboardFixture();

        $response = $this->actingAs(User::factory()->create())->get(route('dashboard'));

        $response->assertOk()
            ->assertSee('No contests are available for your account.')
            ->assertDontSee('News Writing')
            ->assertDontSee('Feature Writing');
    }

    private function createDashboardFixture(): array
    {
        Role::findOrCreate('judge', 'web');

        $category = ContestCategory::factory()->create([
            'name' => 'News Writing',
            'type' => 'individual',
        ]);
        $contest = Contest::factory()->for($category, 'category')->create([
            'level' => 'Elementary',
            'language' => 'English',
            'status' => 'locked',
        ]);
        $otherCategory = ContestCategory::factory()->create([
            'name' => 'Feature Writing',
            'type' => 'individual',
        ]);
        $otherContest = Contest::factory()->for($otherCategory, 'category')->create([
            'level' => 'Elementary',
            'language' => 'English',
            'status' => 'ongoing',
        ]);

        $division = Division::factory()->create();
        $contestant = Contestant::factory()->for($division)->for($contest)->create();
        Contestant::factory()->for($division)->for($otherContest)->create();
        $criterion = Criterion::create([
            'category_id' => $category->id,
            'group_name' => 'General',
            'name' => 'Content',
            'weight_percent' => 100,
            'max_points' => 100,
        ]);
        Criterion::create([
            'category_id' => $otherCategory->id,
            'group_name' => 'General',
            'name' => 'Content',
            'weight_percent' => 100,
            'max_points' => 100,
        ]);

        $judgeUser = User::factory()->create();
        $judgeUser->assignRole('judge');
        $judge = Judge::create([
            'user_id' => $judgeUser->id,
            'name' => 'Assigned Judge',
        ]);
        $otherJudge = Judge::create([
            'user_id' => User::factory()->create()->id,
            'name' => 'Other Judge',
        ]);
        $contest->judges()->attach($judge->id, ['phase' => 1]);
        $contest->judges()->attach($judge->id, ['phase' => 2]);
        $otherContest->judges()->attach($otherJudge->id, ['phase' => 1]);
        Score::create([
            'contest_id' => $contest->id,
            'contestant_id' => $contestant->id,
            'judge_id' => $judge->id,
            'phase' => 1,
            'criterion_id' => $criterion->id,
            'raw_score' => 85,
        ]);
        FinalResult::create([
            'contest_id' => $contest->id,
            'contestant_id' => $contestant->id,
            'needs_committee_decision' => true,
        ]);

        return ['judge_user' => $judgeUser];
    }
}
