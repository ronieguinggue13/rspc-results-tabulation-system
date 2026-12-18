<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Contestant;
use App\Models\ContestCategory;
use App\Models\Criterion;
use App\Models\Division;
use App\Models\FinalResult;
use App\Models\Judge;
use App\Models\JudgeScoreComponent;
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

    public function test_awards_are_published_individually_to_presenters_and_public_access_is_separate(): void
    {
        foreach (['super_admin', 'tabulator', 'presenter'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $tabulator = User::factory()->create();
        $tabulator->assignRole('tabulator');
        $presenter = User::factory()->create();
        $presenter->assignRole('presenter');
        $category = ContestCategory::factory()->create(['name' => 'Collaborative Desktop Publishing', 'type' => 'group']);
        $contest = Contest::factory()->for($category, 'category')->create(['status' => 'ongoing']);
        $judge = Judge::factory()->create();
        $contest->judges()->attach($judge, ['phase' => null]);
        JudgeScoreSheet::create(['contest_id' => $contest->id, 'judge_id' => $judge->id, 'status' => 'submitted']);
        $team = Contestant::factory()->for($contest)->create(['full_name' => 'Award Winner']);
        foreach (['News Page', 'Sports Page'] as $name) {
            $criterion = Criterion::create([
                'contest_id' => $contest->id, 'name' => $name, 'group_name' => 'Pages',
                'weight_percent' => 50, 'max_points' => 50, 'sort' => 1,
            ]);
            Score::create([
                'contest_id' => $contest->id, 'contestant_id' => $team->id,
                'judge_id' => $judge->id, 'criterion_id' => $criterion->id, 'raw_score' => 40,
            ]);
        }
        $url = route('admin.special-awards.publication', $contest);
        $payload = ['award_title' => 'Best News Page (front page)', 'action' => 'publish', 'confirmed' => 1];
        $this->actingAs($tabulator)->post($url, $payload)->assertForbidden();
        $this->actingAs($admin)->post($url, $payload)->assertSessionHasErrors('award');
        $contest->update(['status' => 'locked']);
        $this->post($url, [...$payload, 'award_title' => 'Best Feature Page'])->assertSessionHasErrors('award');
        $this->get(route('dashboards.publishing-special-awards'))->assertOk()->assertSee('Publish to presenters');
        $this->post($url, $payload)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('special_award_publications', [
            'contest_id' => $contest->id, 'award_title' => $payload['award_title'], 'public_access' => false,
        ]);
        $this->post($url, $payload)->assertSessionHasErrors('award');
        $team->update(['full_name' => 'Changed after publication']);
        $this->actingAs($presenter)->get(route('public.results.index'))->assertOk()
            ->assertSee($payload['award_title'])->assertSee('Award Winner')->assertDontSee('Best Sports Page')
            ->assertDontSee('Changed after publication');
        $this->get(route('public.results.presentation'))->assertOk()->assertSee($payload['award_title'])->assertSee('Award Winner');
        auth()->logout();
        $this->get(route('public.results.index'))->assertOk()->assertDontSee($payload['award_title']);
        $this->get(route('public.results.presentation'))->assertRedirect();

        $this->actingAs($admin)->post($url, [...$payload, 'action' => 'open'])->assertSessionHasNoErrors();
        auth()->logout();
        $this->get(route('public.results.index'))->assertOk()->assertSee($payload['award_title'])
            ->assertSee('Award Winner')->assertDontSee('Best Sports Page');
        $this->actingAs($admin)->post($url, [...$payload, 'action' => 'close'])->assertSessionHasNoErrors();
        auth()->logout();
        $this->get(route('public.results.index'))->assertDontSee($payload['award_title']);
        $this->actingAs($presenter)->get(route('public.results.index'))->assertSee($payload['award_title']);
        $this->actingAs($admin)->post($url, [...$payload, 'action' => 'unpublish'])->assertSessionHasNoErrors();
        $this->actingAs($presenter)->get(route('public.results.presentation'))->assertDontSee($payload['award_title']);

        $this->actingAs($admin)->post($url, $payload)->assertSessionHasNoErrors();
        $this->post(route('admin.contest.status', $contest), ['action' => 'unlock', 'confirmed' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('special_award_publications', ['contest_id' => $contest->id]);
        $this->actingAs($presenter)->get(route('public.results.index'))->assertDontSee($payload['award_title']);
        $contest->update(['status' => 'locked']);
        $this->get(route('public.results.index'))->assertDontSee($payload['award_title']);
    }

    public function test_broadcast_award_can_be_published_independently_for_a_locked_contest(): void
    {
        Role::findOrCreate('RTWG_admin', 'web');
        Role::findOrCreate('presenter', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('RTWG_admin');
        $presenter = User::factory()->create();
        $presenter->assignRole('presenter');
        $category = ContestCategory::factory()->create(['name' => 'Radio Script Writing & Broadcasting', 'type' => 'group']);
        $contest = Contest::factory()->for($category, 'category')->create(['status' => 'locked']);
        $criterion = Criterion::create([
            'contest_id' => $contest->id, 'name' => 'Script', 'group_name' => 'Overall Production',
            'weight_percent' => 100, 'max_points' => 100, 'sort' => 1,
        ]);
        $judge = Judge::factory()->create();
        $contest->judges()->attach($judge, ['phase' => null]);
        JudgeScoreSheet::create(['contest_id' => $contest->id, 'judge_id' => $judge->id, 'status' => 'submitted']);
        $team = Contestant::factory()->for($contest)->create(['full_name' => 'Broadcast Team']);
        Score::create([
            'contest_id' => $contest->id, 'contestant_id' => $team->id,
            'judge_id' => $judge->id, 'criterion_id' => $criterion->id, 'raw_score' => 88,
        ]);
        $this->actingAs($admin)->get(route('dashboards.broadcast-special-awards'))->assertOk()->assertSee('Publish to presenters');
        $this->post(route('admin.special-awards.publication', $contest), [
            'award_title' => 'Best Script / Best in Scriptwriting', 'action' => 'publish', 'confirmed' => 1,
        ])->assertSessionHasNoErrors();
        $this->actingAs($presenter)->get(route('public.results.presentation'))
            ->assertOk()->assertSee('Best Script / Best in Scriptwriting')->assertSee('Broadcast Team');
    }

    public function test_publishing_awards_use_only_matching_criteria_and_print_the_same_results(): void
    {
        Role::findOrCreate('tabulator', 'web');
        $user = User::factory()->create();
        $user->assignRole('tabulator');
        $category = ContestCategory::factory()->create(['name' => 'Collaborative Desktop Publishing', 'type' => 'group']);
        $contest = Contest::factory()->for($category, 'category')->create(['level' => 'Elementary', 'language' => 'English']);
        $criterion = Criterion::create([
            'contest_id' => $contest->id, 'name' => 'News Page', 'group_name' => 'Pages',
            'weight_percent' => 100, 'max_points' => 100, 'sort' => 1,
        ]);
        $judge = Judge::factory()->create();
        $contest->judges()->attach($judge->id, ['phase' => null]);
        JudgeScoreSheet::create(['contest_id' => $contest->id, 'judge_id' => $judge->id, 'phase' => null, 'status' => 'submitted']);
        $team = Contestant::factory()->for($contest)->create(['full_name' => 'PUBLISHING TEAM']);
        Score::create([
            'contest_id' => $contest->id, 'contestant_id' => $team->id,
            'judge_id' => $judge->id, 'criterion_id' => $criterion->id, 'phase' => null, 'raw_score' => 88,
        ]);
        Contest::factory()->for(ContestCategory::factory()->create(['name' => 'Online Publishing', 'type' => 'group']), 'category')->create();

        $this->actingAs($user)->get(route('dashboards.publishing-special-awards'))
            ->assertOk()->assertSee('Publishing Special Awards Dashboard')->assertSee('PUBLISHING TEAM')
            ->assertSee('Best Photos / Multimedia')->assertSee('Required: Photos / Multimedia')
            ->assertViewHas('contestAwards', function (array $contests): bool {
                $cdp = collect($contests)->first(fn ($item) => $item['contest']->category->name === 'Collaborative Desktop Publishing');
                $awards = collect($cdp['awards'])->keyBy('title');
                $this->assertSame(88.0, $awards['Best News Page (front page)']['entries'][0]['metric_value']);
                $this->assertFalse($awards['Best Sports Page']['configured']);

                return true;
            });
        $this->get(route('dashboards.publishing-special-awards.print'))
            ->assertOk()->assertSee('PUBLISHING TEAM')->assertSee('88.00')->assertSee('Required: Sports Page');
        $this->get(route('dashboards.broadcast-special-awards'))->assertDontSee('PUBLISHING TEAM');
        $this->get(route('dashboards.broadcast-special-awards.print'))->assertOk()->assertDontSee('PUBLISHING TEAM');
    }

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
        $contest->judges()->attach($submittedJudge->id, ['phase' => null]);
        $contest->judges()->attach($draftJudge->id, ['phase' => null]);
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
            ['Team Alpha', 'Anchor 1, Script Writer', 90, 75],
            ['Team Beta', 'Anchor 1', 80, 100],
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
            foreach ([1, 2] as $position) {
                JudgeScoreComponent::create([
                    'judge_score_sheet_id' => JudgeScoreSheet::where('contest_id', $contest->id)->where('judge_id', $submittedJudge->id)->firstOrFail()->id,
                    'contestant_id' => $team->id,
                    'criterion_id' => $anchor->id,
                    'position' => $position,
                    'raw_score' => $submittedScore,
                ]);
            }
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
        $teams[0]->teamMembers()->create([
            'name' => 'Team Alpha Photographer',
            'school' => 'Composite School',
            'role' => 'Photographer',
        ]);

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
                $this->assertSame(['Team Alpha School', 'Composite School'], $entries[0]['team_schools']);
                $this->assertSame(80.0, $entries[1]['metric_value']);
                $combined = $awards['Top 5 Anchors and News Presenters'];
                $this->assertFalse($combined['configured']);
                $this->assertSame('News Presenter', $combined['criterion_name']);
                $this->assertSame([], $combined['entries']);

                return true;
            });
        $this->get(route('dashboards.broadcast-special-awards.print'))
            ->assertOk()->assertSee('Best Anchor')->assertSee('Team Alpha Anchor')->assertSee('90.00')
            ->assertSee('Composite schools: Team Alpha School, Composite School');
    }

    public function test_combined_broadcast_top_five_compares_individual_score_percentages_per_contest(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $contests = [];
        foreach ([
            ['Radio Script Writing & Broadcasting', 'News Presenter', 'Top 5 Anchors and News Presenters'],
            ['TV Script Writing & Broadcasting', 'Reporter', 'Top 5 Anchors and Reporters'],
        ] as [$categoryName, $presenterRole, $title]) {
            $category = ContestCategory::factory()->create(['name' => $categoryName, 'type' => 'group']);
            $contest = Contest::factory()->for($category, 'category')->create(['status' => 'locked']);
            $contests[] = [$contest, $title];
            $criteria = [];
            foreach (['Anchor' => 20, $presenterRole => 10] as $name => $maximum) {
                $criteria[$name] = Criterion::create([
                    'contest_id' => $contest->id, 'name' => $name, 'group_name' => 'Delivery',
                    'weight_percent' => $maximum, 'max_points' => $maximum, 'sort' => 1,
                ]);
            }
            $judge = Judge::factory()->create();
            $contest->judges()->attach($judge, ['phase' => null]);
            $sheet = JudgeScoreSheet::create(['contest_id' => $contest->id, 'judge_id' => $judge->id, 'status' => 'submitted']);
            foreach ([
                1 => ['Anchor' => [18, 10], $presenterRole => [9.8, 7, 6]],
                2 => ['Anchor' => [19, 12], $presenterRole => [8, 7, 6]],
                3 => ['Anchor' => [17, 11], $presenterRole => [7.5, 6, 5]],
            ] as $teamNumber => $roleScores) {
                $team = Contestant::factory()->for(Division::factory())->for($contest)->create(['full_name' => "{$categoryName} Team {$teamNumber}"]);
                foreach ($roleScores as $role => $values) {
                    $criterion = $criteria[$role];
                    Score::create([
                        'contest_id' => $contest->id, 'contestant_id' => $team->id, 'judge_id' => $judge->id,
                        'criterion_id' => $criterion->id, 'raw_score' => array_sum($values) / count($values),
                    ]);
                    foreach ($values as $index => $score) {
                        $position = $index + 1;
                        TeamMember::create([
                            'contestant_id' => $team->id, 'name' => "{$categoryName} Team {$teamNumber} {$role} {$position}",
                            'role' => "{$role} {$position}",
                        ]);
                        JudgeScoreComponent::create([
                            'judge_score_sheet_id' => $sheet->id, 'contestant_id' => $team->id,
                            'criterion_id' => $criterion->id, 'position' => $position, 'raw_score' => $score,
                        ]);
                    }
                }
            }
        }

        $response = $this->actingAs($admin)->get(route('dashboards.broadcast-special-awards'))->assertOk();
        foreach ($contests as [$contest, $title]) {
            $configuration = collect($response->viewData('contestAwards'))->firstWhere('contest.id', $contest->id);
            $award = collect($configuration['awards'])->firstWhere('title', $title);
            $this->assertSame('Score percentage', $award['metric_label']);
            $this->assertSame([98.0, 95.0, 90.0, 85.0, 80.0], array_column($award['entries'], 'metric_value'));
            $this->assertSame([1, 2, 3, 4, 5], array_column($award['entries'], 'award_rank'));
            $this->assertStringContainsString($contest->category->name, $award['entries'][0]['name']);
            $this->assertStringContainsString('Team 1', $award['entries'][0]['name']);
            $this->assertStringContainsString('Team 2 Anchor 1', $award['entries'][1]['name']);
            $this->post(route('admin.special-awards.publication', $contest), [
                'award_title' => $title, 'action' => 'publish', 'confirmed' => 1,
            ])->assertSessionHasNoErrors();
        }
        $this->get(route('dashboards.broadcast-special-awards.print'))->assertOk()
            ->assertSee('Top 5 Anchors and News Presenters')->assertSee('Top 5 Anchors and Reporters');
        Role::findOrCreate('presenter', 'web');
        $presenter = User::factory()->create();
        $presenter->assignRole('presenter');
        $this->actingAs($presenter)->get(route('public.results.presentation'))->assertOk()
            ->assertSee('Top 5 Anchors and News Presenters')->assertSee('Top 5 Anchors and Reporters');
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

    public function test_individual_awards_require_unique_numbered_roles_and_scores_from_all_judges(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        foreach ([
            ['Radio Script Writing & Broadcasting', 'News Presenter', 'Best News Presenter'],
            ['TV Script Writing & Broadcasting', 'Reporter', 'Best Reporter'],
        ] as [$categoryName, $criterionName, $awardName]) {
            $category = ContestCategory::factory()->create(['name' => $categoryName, 'type' => 'group']);
            $contest = Contest::factory()->for($category, 'category')->create();
            $team = Contestant::factory()->for(Division::factory())->for($contest)->create();
            $criterion = Criterion::create([
                'contest_id' => $contest->id, 'group_name' => 'Delivery', 'name' => $criterionName,
                'weight_percent' => 10, 'max_points' => 10, 'sort' => 1,
            ]);
            $positions = [1, 2, 3, 4];
            foreach ($positions as $position) {
                TeamMember::create([
                    'contestant_id' => $team->id,
                    'name' => $categoryName.' Member '.$position,
                    'role' => $criterionName.' '.$position,
                ]);
            }
            TeamMember::create(['contestant_id' => $team->id, 'name' => 'Unnumbered', 'role' => $criterionName]);
            $sheets = [];
            foreach ([1, 2] as $number) {
                $judge = Judge::factory()->create();
                $contest->judges()->attach($judge->id, ['phase' => null]);
                $sheets[] = JudgeScoreSheet::create([
                    'contest_id' => $contest->id, 'judge_id' => $judge->id, 'status' => 'submitted',
                ]);
                Score::create([
                    'contest_id' => $contest->id, 'contestant_id' => $team->id, 'judge_id' => $judge->id,
                    'criterion_id' => $criterion->id, 'raw_score' => 7,
                ]);
            }
            $firstScores = [1 => 8, 2 => 6, 3 => 7];
            $secondScores = [1 => 4, 2 => 10, 3 => 6];
            $firstScores[4] = 10;
            foreach ($firstScores as $position => $score) {
                JudgeScoreComponent::create([
                    'judge_score_sheet_id' => $sheets[0]->id, 'contestant_id' => $team->id,
                    'criterion_id' => $criterion->id, 'position' => $position, 'raw_score' => $score,
                ]);
            }
            $response = $this->actingAs($admin)->get(route('dashboards.broadcast-special-awards'))->assertOk();
            $configuration = collect($response->viewData('contestAwards'))->firstWhere('contest.id', $contest->id);
            $this->assertSame([], collect($configuration['awards'])->firstWhere('title', $awardName)['entries']);

            foreach ($secondScores as $position => $score) {
                JudgeScoreComponent::create([
                    'judge_score_sheet_id' => $sheets[1]->id, 'contestant_id' => $team->id,
                    'criterion_id' => $criterion->id, 'position' => $position, 'raw_score' => $score,
                ]);
            }
            $response = $this->get(route('dashboards.broadcast-special-awards'))->assertOk();
            $configuration = collect($response->viewData('contestAwards'))->firstWhere('contest.id', $contest->id);
            $entries = collect($configuration['awards'])->firstWhere('title', $awardName)['entries'];
            $this->assertCount(3, $entries);
            $this->assertNotContains($categoryName.' Member 4', array_column($entries, 'name'));

            JudgeScoreComponent::create([
                'judge_score_sheet_id' => $sheets[1]->id, 'contestant_id' => $team->id,
                'criterion_id' => $criterion->id, 'position' => 4, 'raw_score' => 8,
            ]);
            $response = $this->get(route('dashboards.broadcast-special-awards'))->assertOk();
            $configuration = collect($response->viewData('contestAwards'))->firstWhere('contest.id', $contest->id);
            $entries = collect($configuration['awards'])->firstWhere('title', $awardName)['entries'];
            $this->assertCount(count($positions), $entries);
            $this->assertSame($categoryName.' Member 4', $entries[0]['name']);
            $this->assertSame(9.0, $entries[0]['metric_value']);
            $offset = 1;
            $this->assertSame($categoryName.' Member 2', $entries[$offset]['name']);
            $this->assertSame(8.0, $entries[$offset]['metric_value']);
            $this->assertSame(6.5, $entries[$offset + 1]['metric_value']);
            $this->assertSame(6.0, $entries[$offset + 2]['metric_value']);

            TeamMember::create(['contestant_id' => $team->id, 'name' => 'Duplicate', 'role' => $criterionName.' 2']);
            $response = $this->get(route('dashboards.broadcast-special-awards'))->assertOk();
            $configuration = collect($response->viewData('contestAwards'))->firstWhere('contest.id', $contest->id);
            $entries = collect($configuration['awards'])->firstWhere('title', $awardName)['entries'];
            $this->assertCount(count($positions) - 1, $entries);
            $this->assertNotContains($categoryName.' Member 2', array_column($entries, 'name'));
        }
    }
}
