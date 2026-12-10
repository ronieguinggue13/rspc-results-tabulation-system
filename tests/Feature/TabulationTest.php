<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Contestant;
use App\Models\ContestCategory;
use App\Models\Criterion;
use App\Models\Division;
use App\Models\Judge;
use App\Models\JudgeScoreSheet;
use App\Models\Score;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TabulationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_and_recompute_an_individual_contest(): void
    {
        $fixture = $this->createIndividualFixture();

        $response = $this->actingAs($fixture['admin'])
            ->get(route('admin.tabulation.show', $fixture['contest']));

        $response->assertOk()
            ->assertSee('News Writing')
            ->assertSee($fixture['contestant_a']->pen_name)
            ->assertSee('Recompute now');

        $this->actingAs($fixture['admin'])
            ->post(route('admin.tabulation.recompute-now', $fixture['contest']))
            ->assertRedirect();

        $this->assertDatabaseHas('phase_results', [
            'contest_id' => $fixture['contest']->id,
            'contestant_id' => $fixture['contestant_a']->id,
            'phase' => 1,
            'rank' => 1,
        ]);
        $this->assertDatabaseHas('final_results', [
            'contest_id' => $fixture['contest']->id,
            'contestant_id' => $fixture['contestant_a']->id,
            'rank_sum' => 3,
            'final_rank' => 1,
        ]);
        $this->assertDatabaseHas('overall_points', [
            'division_id' => $fixture['contestant_a']->division_id,
            'contest_id' => $fixture['contest']->id,
            'rank' => 1,
            'points_awarded' => 10,
        ]);
    }

    private function createIndividualFixture(): array
    {
        Role::findOrCreate('super_admin', 'web');
        Role::findOrCreate('judge', 'web');

        $category = ContestCategory::factory()->create([
            'name' => 'News Writing',
            'type' => 'individual',
        ]);
        $contest = Contest::factory()->for($category, 'category')->create([
            'level' => 'Elementary',
            'language' => 'English',
            'status' => 'ongoing',
        ]);
        $criterion = Criterion::create([
            'contest_id' => $contest->id,
            'group_name' => 'General',
            'name' => 'Content',
            'weight_percent' => 100,
            'max_points' => 100,
            'sort' => 1,
        ]);
        $divisionA = Division::factory()->create(['code' => 'ADN']);
        $divisionB = Division::factory()->create(['code' => 'ADS']);
        $contestantA = Contestant::factory()->for($divisionA)->for($contest)->create([
            'pen_name' => 'ADN-001-E',
        ]);
        $contestantB = Contestant::factory()->for($divisionB)->for($contest)->create([
            'pen_name' => 'ADS-001-E',
        ]);

        $judgeUser = User::factory()->create();
        $judgeUser->assignRole('judge');
        $judge = Judge::create([
            'user_id' => $judgeUser->id,
            'name' => 'Test Judge',
        ]);

        foreach ([1, 2, 3] as $phase) {
            $contest->judges()->attach($judge->id, ['phase' => $phase]);
            JudgeScoreSheet::create([
                'contest_id' => $contest->id,
                'judge_id' => $judge->id,
                'phase' => $phase,
                'status' => 'submitted',
                'submitted_at' => now(),
            ]);

            foreach ([
                $contestantA->id => 90 - ($phase * 2),
                $contestantB->id => 80 - ($phase * 2),
            ] as $contestantId => $score) {
                Score::create([
                    'contest_id' => $contest->id,
                    'contestant_id' => $contestantId,
                    'judge_id' => $judge->id,
                    'phase' => $phase,
                    'criterion_id' => $criterion->id,
                    'raw_score' => $score,
                ]);
            }
        }

        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        return [
            'admin' => $admin,
            'contest' => $contest,
            'contestant_a' => $contestantA,
        ];
    }
}
