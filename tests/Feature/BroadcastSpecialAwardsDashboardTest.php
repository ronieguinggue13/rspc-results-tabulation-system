<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Contestant;
use App\Models\ContestCategory;
use App\Models\Criterion;
use App\Models\Division;
use App\Models\FinalResult;
use App\Models\Judge;
use App\Models\JudgeScoreSheet;
use App\Models\Score;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BroadcastSpecialAwardsDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_radio_awards_use_submitted_scores_and_matching_member_roles(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        $category = ContestCategory::factory()->create([
            'name' => 'Radio Script Writing & Broadcasting',
            'type' => 'group',
        ]);
        $contest = Contest::factory()->for($category, 'category')->create([
            'level' => 'Elementary',
            'language' => 'English',
        ]);
        $anchor = Criterion::create([
            'category_id' => $category->id,
            'group_name' => 'Delivery',
            'name' => 'Anchor',
            'weight_percent' => 100,
            'max_points' => 100,
            'sort' => 1,
        ]);
        $submittedJudge = Judge::factory()->create();
        $draftJudge = Judge::factory()->create();
        JudgeScoreSheet::create([
            'contest_id' => $contest->id,
            'judge_id' => $submittedJudge->id,
            'phase' => null,
            'status' => 'submitted',
        ]);
        JudgeScoreSheet::create([
            'contest_id' => $contest->id,
            'judge_id' => $draftJudge->id,
            'phase' => null,
            'status' => 'draft',
        ]);

        $division = Division::factory()->create(['code' => 'ADN']);
        $teams = [];
        foreach ([
            ['Team Alpha', 'Anchor, Script Writer', 90, 75],
            ['Team Beta', 'Anchor', 80, 100],
        ] as [$teamName, $role, $submittedScore, $draftScore]) {
            $team = Contestant::factory()->for($division)->for($contest)->create([
                'full_name' => $teamName,
                'school' => $teamName.' School',
            ]);
            TeamMember::create([
                'contestant_id' => $team->id,
                'name' => $teamName.' Anchor',
                'school' => $teamName.' School',
                'role' => $role,
            ]);
            Score::create([
                'contest_id' => $contest->id,
                'contestant_id' => $team->id,
                'judge_id' => $submittedJudge->id,
                'phase' => null,
                'criterion_id' => $anchor->id,
                'raw_score' => $submittedScore,
            ]);
            Score::create([
                'contest_id' => $contest->id,
                'contestant_id' => $team->id,
                'judge_id' => $draftJudge->id,
                'phase' => null,
                'criterion_id' => $anchor->id,
                'raw_score' => $draftScore,
            ]);
            $teams[] = $team;
        }

        $this->actingAs($admin)
            ->get(route('dashboards.broadcast-special-awards'))
            ->assertOk()
            ->assertSee('Broadcast Special Awards Dashboard')
            ->assertViewHas('contestAwards', function (array $contestAwards) use ($teams): bool {
                $awards = collect($contestAwards[0]['awards'])->keyBy('title');
                $entries = $awards['Best Anchor']['entries'];

                $this->assertCount(2, $entries);
                $this->assertSame($teams[0]->full_name.' Anchor', $entries[0]['name']);
                $this->assertSame(90.0, $entries[0]['metric_value']);
                $this->assertSame(80.0, $entries[1]['metric_value']);

                return true;
            });
    }

    public function test_tv_director_awards_use_final_team_rank_separately_per_configuration(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $category = ContestCategory::factory()->create([
            'name' => 'TV Script Writing & Broadcasting',
            'type' => 'group',
        ]);
        $division = Division::factory()->create(['code' => 'ADN']);
        $configurations = [];

        foreach (['English', 'Filipino'] as $language) {
            $contest = Contest::factory()->for($category, 'category')->create([
                'level' => 'Secondary',
                'language' => $language,
            ]);
            $configurations[$language] = $contest;

            foreach ([['First Team', 1], ['Second Team', 2]] as [$teamName, $rank]) {
                $team = Contestant::factory()->for($division)->for($contest)->create([
                    'full_name' => $language.' '.$teamName,
                ]);
                TeamMember::create([
                    'contestant_id' => $team->id,
                    'name' => $language.' '.$teamName.' Director',
                    'role' => 'Director',
                ]);
                FinalResult::create([
                    'contest_id' => $contest->id,
                    'contestant_id' => $team->id,
                    'rank_sum' => $rank,
                    'final_rank' => $rank,
                    'is_disqualified' => false,
                ]);
            }
        }

        $this->actingAs($admin)
            ->get(route('dashboards.broadcast-special-awards'))
            ->assertOk()
            ->assertViewHas('contestAwards', function (array $contestAwards) use ($configurations): bool {
                $this->assertCount(2, $contestAwards);

                foreach ($contestAwards as $configuration) {
                    $this->assertContains($configuration['contest']->id, array_map(
                        static fn (Contest $contest): int => $contest->id,
                        array_values($configurations)
                    ));
                    $directorAward = collect($configuration['awards'])
                        ->firstWhere('title', 'Best Director');
                    $this->assertCount(2, $directorAward['entries']);
                    $this->assertSame(1, $directorAward['entries'][0]['metric_value']);
                    $this->assertStringContainsString(
                        $configuration['contest']->language,
                        $directorAward['entries'][0]['name']
                    );
                }

                return true;
            });
    }
}
