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
use App\Models\PhaseCode;
use App\Models\Score;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\AutomaticLearnerSelectionService;
use App\Services\BroadcastSpecialAwardsDashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BroadcastSpecialAwardsDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_unranked_broadcast_award_qualifier_can_be_removed_and_restored(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $contest = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'group', 'name' => 'Radio Script Writing & Broadcasting']), 'category'
        )->create();
        $criterion = Criterion::create([
            'contest_id' => $contest->id, 'name' => 'Infomercial', 'group_name' => 'Overall Production',
            'weight_percent' => 100, 'max_points' => 100, 'sort' => 1,
        ]);
        $judge = Judge::factory()->create();
        $contest->judges()->attach($judge, ['phase' => null]);
        JudgeScoreSheet::create(['contest_id' => $contest->id, 'judge_id' => $judge->id, 'status' => 'submitted']);
        $team = Contestant::factory()->for($contest)->create(['full_name' => 'Award Team']);
        $member = TeamMember::factory()->for($team, 'contestant')->create(['name' => 'Award Learner']);
        Score::create([
            'contest_id' => $contest->id, 'contestant_id' => $team->id,
            'judge_id' => $judge->id, 'criterion_id' => $criterion->id, 'raw_score' => 90,
        ]);
        $url = route('admin.reports.qualifiers.exclusion', [$contest, $team, $member]);
        $this->actingAs($admin)->get(route('admin.reports.national-qualifiers'))->assertSee('Award Learner');
        $this->patch($url, ['is_excluded_from_national_qualifiers' => 1])->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey($member->id, app(AutomaticLearnerSelectionService::class)->forContest($contest)['team_members'][$contest->id] ?? []);
        $this->assertCount(0, $this->get(route('admin.reports.national-qualifiers'))->viewData('learners'));
        $this->get(route('admin.reports.cliniquing'))->assertDontSee('Award Learner');
        $this->get(route('dashboards.broadcast-special-awards'))->assertSee('Award Team');
        $this->patch($url, ['is_excluded_from_national_qualifiers' => 0])->assertSessionHasNoErrors();
        $this->get(route('admin.reports.national-qualifiers'))->assertSee('Award Learner');
        $this->get(route('admin.reports.cliniquing'))->assertSee('Award Learner');
    }

    public function test_broadcast_filters_preserve_award_ranks_and_apply_to_print(): void
    {
        Role::findOrCreate('tabulator', 'web');
        $user = User::factory()->create();
        $user->assignRole('tabulator');
        $category = ContestCategory::factory()->create(['name' => 'Radio Script Writing & Broadcasting', 'type' => 'group']);
        $contest = Contest::factory()->for($category, 'category')->create(['level' => 'Elementary', 'language' => 'English']);
        $otherContest = Contest::factory()->for($category, 'category')->create(['level' => 'Secondary', 'language' => 'Filipino']);
        $first = Division::factory()->create(['code' => 'AAA']);
        $second = Division::factory()->create(['code' => 'BBB']);
        $criterion = Criterion::create([
            'contest_id' => $contest->id, 'name' => 'Script', 'group_name' => 'Overall Production',
            'weight_percent' => 100, 'max_points' => 100, 'sort' => 1,
        ]);
        $judge = Judge::factory()->create();
        $contest->judges()->attach($judge, ['phase' => null]);
        JudgeScoreSheet::create(['contest_id' => $contest->id, 'judge_id' => $judge->id, 'status' => 'submitted']);
        foreach ([[$first, 95, 'First Team'], [$second, 85, 'Second Team']] as [$division, $score, $name]) {
            $team = Contestant::factory()->for($contest)->for($division)->create(['full_name' => $name]);
            Score::create([
                'contest_id' => $contest->id, 'contestant_id' => $team->id,
                'judge_id' => $judge->id, 'criterion_id' => $criterion->id, 'raw_score' => $score,
            ]);
        }
        $filters = ['contest_id' => $contest->id, 'level' => 'Elementary', 'language' => 'English', 'division_id' => $second->id];
        $response = $this->actingAs($user)->get(route('dashboards.broadcast-special-awards', $filters))->assertOk()->assertSee('Apply filters');
        $contests = $response->viewData('contestAwards');
        $this->assertCount(1, $contests);
        $script = collect($contests[0]['awards'])->firstWhere('title', 'Best Script / Best in Scriptwriting');
        $this->assertCount(1, $script['entries']);
        $this->assertSame('Second Team', $script['entries'][0]['name']);
        $this->assertSame(2, $script['entries'][0]['award_rank']);
        $report = $this->get(route('dashboards.broadcast-special-awards.print', $filters))->assertOk()
            ->assertSee('Division: BBB')->assertSee('Second Team')->assertDontSee('First Team');
        $this->assertSame($contests[0]['awards'], $report->viewData('contestAwards')[0]['awards']);
        $response = $this->get(route('dashboards.broadcast-special-awards', ['level' => 'Secondary', 'language' => 'Filipino']))->assertOk();
        $this->assertSame($otherContest->id, $response->viewData('contestAwards')[0]['contest']->id);
    }

    public function test_super_admin_can_override_award_ranks_and_roster_roles_for_any_eligible_candidate(): void
    {
        foreach (['super_admin', 'RTWG_admin', 'presenter'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $rtwg = User::factory()->create();
        $rtwg->assignRole('RTWG_admin');
        $presenter = User::factory()->create();
        $presenter->assignRole('presenter');
        $contest = Contest::factory()->for(
            ContestCategory::factory()->create(['name' => 'Radio Script Writing & Broadcasting', 'type' => 'group']), 'category'
        )->create(['status' => 'locked']);
        $criterion = Criterion::create([
            'contest_id' => $contest->id, 'name' => 'Infomercial', 'group_name' => 'Overall Production',
            'weight_percent' => 100, 'max_points' => 100, 'sort' => 1,
        ]);
        $judge = Judge::factory()->create();
        $contest->judges()->attach($judge, ['phase' => null]);
        JudgeScoreSheet::create(['contest_id' => $contest->id, 'judge_id' => $judge->id, 'status' => 'submitted']);
        $winner = Contestant::factory()->for($contest)->create(['full_name' => 'Calculated Winner']);
        $winnerMember = TeamMember::factory()->for($winner, 'contestant')->create(['name' => 'Calculated Member', 'role' => 'Presenter']);
        $other = Contestant::factory()->for($contest)->create(['full_name' => 'Announced Team']);
        $member = TeamMember::factory()->for($other, 'contestant')->create(['name' => 'Announced Member', 'role' => 'Editor']);
        FinalResult::create(['contest_id' => $contest->id, 'contestant_id' => $winner->id, 'rank_sum' => 3, 'final_rank' => 2]);
        Score::create([
            'contest_id' => $contest->id, 'contestant_id' => $winner->id, 'judge_id' => $judge->id,
            'criterion_id' => $criterion->id, 'raw_score' => 80,
        ]);
        $rankUrl = route('admin.special-awards.rank', $contest);
        $roleUrl = route('admin.special-awards.role', $contest);
        $payload = ['award_title' => 'Best Infomercial', 'candidate' => 't:'.$other->id, 'rank' => 1];
        $this->actingAs($rtwg)->patch($rankUrl, $payload)->assertForbidden();
        $this->patch($roleUrl, ['team_member_id' => $member->id, 'role' => 'Technical Director'])->assertForbidden();
        $this->actingAs($admin)->get(route('dashboards.broadcast-special-awards'))->assertOk()
            ->assertSee('Override announced rank')->assertSee('Override announced role / task')->assertSee('Announced Member');
        $this->post(route('admin.special-awards.publication', $contest), [
            'award_title' => 'Best Infomercial', 'action' => 'publish', 'confirmed' => 1,
        ])->assertSessionHasNoErrors();
        $this->patch($rankUrl, [...$payload, 'candidate' => 'm:'.$member->id])->assertSessionHasErrors('candidate');
        $this->patch($rankUrl, [...$payload, 'award_title' => 'Unknown'])->assertSessionHasErrors('award_title');
        $this->patch($rankUrl, [...$payload, 'rank' => 0])->assertSessionHasErrors('rank');
        $outside = Contestant::factory()->create();
        $this->patch($rankUrl, [...$payload, 'candidate' => 't:'.$outside->id])->assertNotFound();
        $disqualified = Contestant::factory()->for($contest)->create();
        FinalResult::create([
            'contest_id' => $contest->id, 'contestant_id' => $disqualified->id,
            'rank_sum' => 1, 'final_rank' => 1, 'is_disqualified' => true,
        ]);
        $this->patch($rankUrl, [...$payload, 'candidate' => 't:'.$disqualified->id])->assertStatus(422);
        $this->patch($rankUrl, $payload)->assertSessionHasNoErrors();
        $this->patch($rankUrl, ['award_title' => 'Best Technical Director / Best in Technical Application', 'candidate' => 'm:'.$member->id, 'rank' => 1])->assertSessionHasNoErrors();
        $this->patch($roleUrl, ['team_member_id' => $member->id, 'role' => 'Technical Director'])->assertSessionHasNoErrors();
        $this->assertSame('Technical Director', $member->fresh()->role);
        $contest = $contest->fresh();
        $awards = collect(app(BroadcastSpecialAwardsDashboardService::class)->awardsForContest($contest))->keyBy('title');
        $announced = collect($awards['Best Infomercial']['entries'])->firstWhere('contestant_id', $other->id);
        $this->assertSame(1, $announced['award_rank']);
        $this->assertNull($announced['metric_value']);
        $this->assertNull($announced['calculated_award_rank']);
        $this->assertSame(1, collect($awards['Best Infomercial']['entries'])->firstWhere('contestant_id', $winner->id)['award_rank']);
        $automatic = app(AutomaticLearnerSelectionService::class)->forContest($contest)['team_members'][$contest->id];
        $this->assertArrayHasKey($member->id, $automatic);
        $this->assertArrayHasKey($winnerMember->id, $automatic);
        $this->get(route('admin.reports.national-qualifiers'))->assertOk()->assertSee('Announced Member');
        $this->get(route('admin.reports.cliniquing'))->assertOk()->assertSee('Announced Member');
        $this->get(route('academy.registrar.attendance', ['date' => '2026-12-19']))
            ->assertOk()->assertSee('MEMBER, ANNOUNCED');
        $download = $this->get(route('admin.reports.cliniquing.xlsx'))->assertOk();
        $path = $download->baseResponse->getFile()->getPathname();
        try {
            $sheet = IOFactory::load($path)->getActiveSheet();
            $rows = $sheet->toArray();
            $row = collect($rows)->first(fn ($row) => $row[1] === 'Announced Member');
            $this->assertNotNull($row);
            $this->assertNull($row[9]);
        } finally {
            unlink($path);
        }
        $this->get(route('dashboards.broadcast-special-awards.print'))->assertOk()->assertSee('Announced Team');
        $this->actingAs($presenter)->get(route('public.results.presentation'))->assertOk()
            ->assertSee('Calculated Winner')->assertDontSee('Announced Team');
        $this->actingAs($admin)->post(route('admin.special-awards.publication', $contest), [
            'award_title' => 'Best Infomercial', 'action' => 'unpublish', 'confirmed' => 1,
        ])->assertSessionHasNoErrors();
        $this->post(route('admin.special-awards.publication', $contest), [
            'award_title' => 'Best Infomercial', 'action' => 'publish', 'confirmed' => 1,
        ])->assertSessionHasNoErrors();
        $this->actingAs($presenter)->get(route('public.results.presentation'))->assertOk()->assertSee('Announced Team');
        $this->actingAs($admin)->patch($rankUrl, [...$payload, 'rank' => ''])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('special_award_rank_overrides', ['contest_id' => $contest->id, 'candidate_key' => 't:'.$other->id]);
        $this->patch($rankUrl, [
            'award_title' => 'Best Infomercial', 'candidate' => 't:'.$winner->id, 'rank' => 2,
        ])->assertSessionHasNoErrors();
        $automatic = app(AutomaticLearnerSelectionService::class)->forContest($contest->fresh())['team_members'][$contest->id];
        $this->assertArrayNotHasKey($winnerMember->id, $automatic);
        $this->assertArrayHasKey($member->id, $automatic);
        $this->patch($rankUrl, [
            'award_title' => 'Best Infomercial', 'candidate' => 't:'.$winner->id, 'rank' => '',
        ])->assertSessionHasNoErrors();
        $awards = collect(app(BroadcastSpecialAwardsDashboardService::class)->awardsForContest($contest->fresh()))->keyBy('title');
        $this->assertSame(1, $awards['Best Infomercial']['entries'][0]['award_rank']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'updated_special_award_role', 'model_id' => (string) $member->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'updated_special_award_rank', 'model_id' => (string) $other->id]);
    }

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
        $team = Contestant::factory()->for($contest)->create([
            'full_name' => 'PUBLISHING TEAM', 'pen_name' => 'OLD-PUBLISHING-CODE',
        ]);
        PhaseCode::create([
            'contest_id' => $contest->id, 'contestant_id' => $team->id,
            'phase' => 1, 'suffix' => 1, 'code' => 'CURRENT-PUBLISHING-CODE',
        ]);
        Score::create([
            'contest_id' => $contest->id, 'contestant_id' => $team->id,
            'judge_id' => $judge->id, 'criterion_id' => $criterion->id, 'phase' => null, 'raw_score' => 88,
        ]);
        Contest::factory()->for(ContestCategory::factory()->create(['name' => 'Online Publishing', 'type' => 'group']), 'category')->create();

        $this->actingAs($user)->get(route('dashboards.publishing-special-awards'))
            ->assertOk()->assertSee('Publishing Special Awards Dashboard')->assertSee('PUBLISHING TEAM')
            ->assertSee('Blind code')->assertSee('CURRENT-PUBLISHING-CODE')->assertDontSee('OLD-PUBLISHING-CODE')
            ->assertSee('Best Photos / Multimedia')->assertSee('Required: Photos / Multimedia')
            ->assertViewHas('contestAwards', function (array $contests): bool {
                $cdp = collect($contests)->first(fn ($item) => $item['contest']->category->name === 'Collaborative Desktop Publishing');
                $awards = collect($cdp['awards'])->keyBy('title');
                $this->assertSame(1, $awards['Best News Page (front page)']['entries'][0]['metric_value']);
                $this->assertSame('CURRENT-PUBLISHING-CODE', $awards['Best News Page (front page)']['entries'][0]['blind_code']);
                $this->assertFalse($awards['Best Sports Page']['configured']);

                return true;
            });
        $this->get(route('dashboards.publishing-special-awards.print'))
            ->assertOk()->assertSee('Blind code')->assertSee('CURRENT-PUBLISHING-CODE')
            ->assertSee('PUBLISHING TEAM')->assertSee('Rank sum')->assertSee('Required: Sports Page');
        $awards = collect(app(BroadcastSpecialAwardsDashboardService::class)->awardsForContest($contest))->keyBy('title');
        $this->assertSame('CURRENT-PUBLISHING-CODE', $awards['Best News Page (front page)']['entries'][0]['blind_code']);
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
            ['Team Alpha', 'Anchor 1, Script Writer', 90, 75, 'ALPHA-OLD'],
            ['Team Beta', 'Anchor 1', 80, 100, 'BETA-FALLBACK'],
        ] as [$teamName, $role, $submittedScore, $draftScore, $penName]) {
            $team = Contestant::factory()->for($division)->for($contest)->create([
                'full_name' => $teamName,
                'school' => $teamName.' School',
                'pen_name' => $penName,
            ]);
            if ($teamName === 'Team Alpha') {
                PhaseCode::create([
                    'contest_id' => $contest->id, 'contestant_id' => $team->id,
                    'phase' => 1, 'suffix' => 1, 'code' => 'ALPHA-CURRENT',
                ]);
            }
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
            ->assertSee('Blind code')->assertSee('ALPHA-CURRENT')->assertSee('BETA-FALLBACK')->assertDontSee('ALPHA-OLD')
            ->assertViewHas('contestAwards', function (array $contestAwards) use ($teams): bool {
                $awards = collect($contestAwards[0]['awards'])->keyBy('title');
                $entries = $awards['Best Anchor']['entries'];

                $this->assertCount(2, $entries);
                $this->assertSame($teams[0]->full_name.' Anchor', $entries[0]['name']);
                $this->assertSame('ALPHA-CURRENT', $entries[0]['blind_code']);
                $this->assertSame('BETA-FALLBACK', $entries[1]['blind_code']);
                $this->assertSame(1, $entries[0]['metric_value']);
                $this->assertSame(['Team Alpha School', 'Composite School'], $entries[0]['team_schools']);
                $this->assertSame(2, $entries[1]['metric_value']);
                $combined = $awards['Top 5 Anchors and News Presenters'];
                $this->assertFalse($combined['configured']);
                $this->assertSame('News Presenter', $combined['criterion_name']);
                $this->assertSame([], $combined['entries']);

                return true;
            });
        $this->get(route('dashboards.broadcast-special-awards.print'))
            ->assertOk()->assertSee('Best Anchor')->assertSee('Team Alpha Anchor')->assertSee('Rank sum')
            ->assertSee('Blind code')->assertSee('ALPHA-CURRENT')->assertSee('BETA-FALLBACK')
            ->assertSee('Composite schools: Team Alpha School, Composite School');
    }

    public function test_combined_broadcast_top_twelve_compares_scores_and_qualifies_only_top_five(): void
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

        [$existingContest, $existingTitle] = $contests[0];
        $oldAward = collect(app(BroadcastSpecialAwardsDashboardService::class)->awardsForContest($existingContest))
            ->firstWhere('title', $existingTitle);
        unset($oldAward['display_title']);
        $oldAward['entries'] = array_slice($oldAward['entries'], 0, 5);
        $existingContest->specialAwardPublications()->create([
            'award_title' => $existingTitle, 'award_data' => $oldAward, 'public_access' => true,
        ]);

        $this->get(route('public.results.index'))->assertOk()->assertSee('Top 5 Anchors and News Presenters');
        $response = $this->actingAs($admin)->get(route('dashboards.broadcast-special-awards'))->assertOk()
            ->assertSee('Top 12 Anchors and News Presenters')->assertSee('Top 12 Anchors and Reporters')
            ->assertSee('Unpublish');
        foreach ($contests as [$contest, $title]) {
            $configuration = collect($response->viewData('contestAwards'))->firstWhere('contest.id', $contest->id);
            $award = collect($configuration['awards'])->firstWhere('title', $title);
            $presenterTitle = $contest->category->name === 'TV Script Writing & Broadcasting' ? 'Best Reporter' : 'Best News Presenter';
            $this->assertCount(9, collect($configuration['awards'])->firstWhere('title', $presenterTitle)['entries']);
            $this->assertCount(6, collect($configuration['awards'])->firstWhere('title', 'Best Anchor')['entries']);
            $this->assertSame('Rank sum', $award['metric_label']);
            $this->assertSame([1, 2, 3, 4, 5], array_slice(array_column($award['entries'], 'metric_value'), 0, 5));
            $this->assertGreaterThanOrEqual(12, count($award['entries']));
            $this->assertLessThanOrEqual(12, max(array_column($award['entries'], 'award_rank')));
            $this->assertStringContainsString($contest->category->name, $award['entries'][0]['name']);
            $this->assertStringContainsString('Team 1', $award['entries'][0]['name']);
            $this->assertStringContainsString('Team 2 Anchor 1', $award['entries'][1]['name']);
            $automatic = app(AutomaticLearnerSelectionService::class)->forContest($contest)['team_members'][$contest->id];
            $this->assertCount(5, $automatic);
            foreach ($award['entries'] as $index => $entry) {
                $this->assertSame($index < 5, isset($automatic[$entry['team_member_id']]));
            }
            if ($contest->is($existingContest)) {
                $this->post(route('admin.special-awards.publication', $contest), [
                    'award_title' => $title, 'action' => 'unpublish', 'confirmed' => 1,
                ])->assertSessionHasNoErrors();
            }
            $this->post(route('admin.special-awards.publication', $contest), [
                'award_title' => $title, 'action' => 'publish', 'confirmed' => 1,
            ])->assertSessionHasNoErrors();
            $this->assertSame(count($award['entries']), count($contest->specialAwardPublications()->where('award_title', $title)->firstOrFail()->award_data['entries']));
        }
        $this->get(route('dashboards.broadcast-special-awards.print'))->assertOk()
            ->assertSee('Top 12 Anchors and News Presenters')->assertSee('Top 12 Anchors and Reporters');
        Role::findOrCreate('presenter', 'web');
        $presenter = User::factory()->create();
        $presenter->assignRole('presenter');
        $this->actingAs($presenter)->get(route('public.results.presentation'))->assertOk()
            ->assertSee('Top 12 Anchors and News Presenters')->assertSee('Top 12 Anchors and Reporters');
        $this->get(route('public.results.index'))->assertOk()
            ->assertSee('Top 12 Anchors and News Presenters')->assertSee('Top 12 Anchors and Reporters');
    }

    public function test_broadcast_awards_include_twelve_teams_but_publishing_awards_remain_top_five(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $contests = [];
        foreach ([
            ['Radio Script Writing & Broadcasting', 'Script', 'Best Script / Best in Scriptwriting', 12],
            ['TV Script Writing & Broadcasting', 'Script', 'Best News Script', 12],
            ['Collaborative Desktop Publishing', 'News Page', 'Best News Page (front page)', 5],
        ] as [$categoryName, $criterionName, $title, $limit]) {
            $category = ContestCategory::factory()->create(['name' => $categoryName, 'type' => 'group']);
            $contest = Contest::factory()->for($category, 'category')->create();
            $criterion = Criterion::create([
                'contest_id' => $contest->id, 'name' => $criterionName, 'group_name' => 'General',
                'weight_percent' => 100, 'max_points' => 100, 'sort' => 1,
            ]);
            $judge = Judge::factory()->create();
            $contest->judges()->attach($judge, ['phase' => null]);
            JudgeScoreSheet::create(['contest_id' => $contest->id, 'judge_id' => $judge->id, 'status' => 'submitted']);
            foreach (range(1, 14) as $rank) {
                $team = Contestant::factory()->for($contest)->create(['full_name' => "{$categoryName} Team {$rank}"]);
                Score::create([
                    'contest_id' => $contest->id, 'contestant_id' => $team->id,
                    'judge_id' => $judge->id, 'criterion_id' => $criterion->id, 'raw_score' => 100 - $rank,
                ]);
            }
            $contests[] = [$contest, $title, $limit];
        }

        $this->actingAs($admin);
        foreach ($contests as [$contest, $title, $limit]) {
            $award = collect(app(BroadcastSpecialAwardsDashboardService::class)->awardsForContest($contest))->firstWhere('title', $title);
            $this->assertSame(range(1, $limit), array_column($award['entries'], 'award_rank'));
            $this->assertStringEndsWith("Team {$limit}", $award['entries'][$limit - 1]['name']);
            $this->assertNotContains($contest->category->name.' Team '.($limit + 1), array_column($award['entries'], 'name'));
        }
        $this->get(route('dashboards.broadcast-special-awards'))->assertOk()
            ->assertSee('Radio Script Writing &amp; Broadcasting Team 12', false);
        $this->get(route('dashboards.broadcast-special-awards.print'))->assertOk()
            ->assertSee('TV Script Writing &amp; Broadcasting Team 12', false)
            ->assertDontSee('TV Script Writing &amp; Broadcasting Team 13', false);
    }

    public function test_special_awards_use_judge_rank_sums_and_share_ties_with_provisional_scores(): void
    {
        Role::findOrCreate('super_admin', 'web');
        Role::findOrCreate('presenter', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $presenter = User::factory()->create();
        $presenter->assignRole('presenter');
        $contests = [];
        foreach ([
            ['Radio Script Writing & Broadcasting', 'Infomercial', 'Best Infomercial'],
            ['Collaborative Desktop Publishing', 'News Page', 'Best News Page (front page)'],
        ] as [$categoryName, $criterionName, $title]) {
            $category = ContestCategory::factory()->create(['name' => $categoryName, 'type' => 'group']);
            $contest = Contest::factory()->for($category, 'category')->create(['status' => 'locked']);
            $criterion = Criterion::create([
                'contest_id' => $contest->id, 'name' => $criterionName, 'group_name' => 'General',
                'weight_percent' => 100, 'max_points' => 100, 'sort' => 1,
            ]);
            $judges = [];
            foreach (['submitted', 'submitted', 'submitted', 'draft'] as $status) {
                $judge = Judge::factory()->create();
                $contest->judges()->attach($judge, ['phase' => null]);
                JudgeScoreSheet::create(['contest_id' => $contest->id, 'judge_id' => $judge->id, 'status' => $status]);
                $judges[] = $judge;
            }
            $members = [];
            foreach ([
                'A' => [100, 35, 35, 0],
                'B' => [50, 45, 45, 0],
                'C' => [40, 40, 40, 0],
                'D' => [40, 35, 10, 0],
                'Incomplete' => [99, 99],
            ] as $name => $values) {
                $team = Contestant::factory()->for($contest)->create(['full_name' => 'Team '.$name]);
                $members[$name] = TeamMember::factory()->for($team, 'contestant')->create(['name' => 'Member '.$name]);
                foreach ($values as $index => $score) {
                    Score::create([
                        'contest_id' => $contest->id, 'contestant_id' => $team->id,
                        'judge_id' => $judges[$index]->id, 'criterion_id' => $criterion->id, 'raw_score' => $score,
                    ]);
                }
            }
            $contests[] = [$contest, $title, $criterion, $judges, $members];
        }

        $this->actingAs($admin);
        foreach ($contests as [$contest, $title, $criterion, $judges, $members]) {
            $award = collect(app(BroadcastSpecialAwardsDashboardService::class)->awardsForContest($contest))->firstWhere('title', $title);
            $this->assertTrue($award['provisional']);
            $this->assertSame(['Team B', 'Team A', 'Team C', 'Team D'], array_column($award['entries'], 'name'));
            $this->assertSame([4, 7, 7, 10], array_column($award['entries'], 'metric_value'));
            $this->assertSame([1, 2, 2, 4], array_column($award['entries'], 'award_rank'));
            $this->assertSame(3, $award['entries'][2]['judge_ranks'][$judges[0]->id]);
            $this->assertSame(3, $award['entries'][3]['judge_ranks'][$judges[0]->id]);
            $this->post(route('admin.special-awards.publication', $contest), [
                'award_title' => $title, 'action' => 'publish', 'confirmed' => 1,
            ])->assertSessionHasNoErrors();
        }
        $this->actingAs($presenter)->get(route('public.results.index'))->assertOk()
            ->assertSee('Provisional: judging is incomplete.');
        $this->get(route('public.results.presentation'))->assertOk()
            ->assertSee('Provisional: judging is incomplete.');

        [$contest, $title, $criterion, $judges, $members] = $contests[0];
        $tied = Contestant::factory()->for($contest)->create(['full_name' => 'Team Tied']);
        $tiedMember = TeamMember::factory()->for($tied, 'contestant')->create(['name' => 'Tied Winner']);
        foreach ([50, 45, 45] as $index => $score) {
            Score::create([
                'contest_id' => $contest->id, 'contestant_id' => $tied->id,
                'judge_id' => $judges[$index]->id, 'criterion_id' => $criterion->id, 'raw_score' => $score,
            ]);
        }
        $award = collect(app(BroadcastSpecialAwardsDashboardService::class)->awardsForContest($contest->fresh()))->firstWhere('title', $title);
        $this->assertSame([1, 1], array_slice(array_column($award['entries'], 'award_rank'), 0, 2));
        $automatic = app(AutomaticLearnerSelectionService::class)->forContest($contest->fresh())['team_members'][$contest->id];
        $this->assertArrayHasKey($members['B']->id, $automatic);
        $this->assertArrayHasKey($tiedMember->id, $automatic);
    }

    public function test_combined_broadcast_ranks_each_judges_normalized_scores_across_roles(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        foreach ([
            ['Radio Script Writing & Broadcasting', 'News Presenter', 'Top 5 Anchors and News Presenters'],
            ['TV Script Writing & Broadcasting', 'Reporter', 'Top 5 Anchors and Reporters'],
        ] as [$categoryName, $presenterRole, $title]) {
            $contest = Contest::factory()->for(
                ContestCategory::factory()->create(['name' => $categoryName, 'type' => 'group']), 'category'
            )->create();
            $criteria = [];
            foreach (['Anchor' => 20, $presenterRole => 10] as $name => $max) {
                $criteria[$name] = Criterion::create([
                    'contest_id' => $contest->id, 'name' => $name, 'group_name' => 'Delivery',
                    'weight_percent' => $max, 'max_points' => $max, 'sort' => 1,
                ]);
            }
            $judges = [];
            $sheets = [];
            foreach (range(1, 3) as $number) {
                $judge = Judge::factory()->create();
                $contest->judges()->attach($judge, ['phase' => null]);
                $judges[] = $judge;
                $sheets[] = JudgeScoreSheet::create(['contest_id' => $contest->id, 'judge_id' => $judge->id, 'status' => 'submitted']);
            }
            foreach ([
                ['A', 'Anchor', [20, 7, 7]],
                ['B', $presenterRole, [5, 4.5, 4.5]],
                ['C', 'Anchor', [8, 8, 8]],
                ['Incomplete', 'Anchor', [19, 19, null]],
            ] as [$name, $role, $values]) {
                $team = Contestant::factory()->for($contest)->create(['full_name' => 'Team '.$name]);
                TeamMember::factory()->for($team, 'contestant')->create(['name' => 'Member '.$name, 'role' => $role.' 1']);
                foreach ($values as $index => $score) {
                    Score::create([
                        'contest_id' => $contest->id, 'contestant_id' => $team->id,
                        'judge_id' => $judges[$index]->id, 'criterion_id' => $criteria[$role]->id, 'raw_score' => $score ?? 0,
                    ]);
                    if ($score !== null) {
                        JudgeScoreComponent::create([
                            'judge_score_sheet_id' => $sheets[$index]->id, 'contestant_id' => $team->id,
                            'criterion_id' => $criteria[$role]->id, 'position' => 1, 'raw_score' => $score,
                        ]);
                    }
                }
            }
            $award = collect(app(BroadcastSpecialAwardsDashboardService::class)->awardsForContest($contest))->firstWhere('title', $title);
            $this->assertTrue($award['provisional']);
            $this->assertSame(['Member B', 'Member A', 'Member C'], array_column($award['entries'], 'name'));
            $this->assertSame([4, 7, 7], array_column($award['entries'], 'metric_value'));
            $this->assertSame([1, 2, 2], array_column($award['entries'], 'award_rank'));
            $this->actingAs($admin)->get(route('dashboards.broadcast-special-awards'))
                ->assertOk()->assertSee('Provisional:');
        }
    }

    public function test_overall_production_breakdown_shows_each_judges_subtotal_per_division(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $contests = [];
        foreach ([
            ['Radio Script Writing & Broadcasting', 'Overall Production', 'Delivery', 'RAD'],
            ['TV Script Writing & Broadcasting', 'Overall Newscast', 'Broadcast Presentation', 'TV'],
        ] as [$categoryName, $groupName, $deliveryGroup, $prefix]) {
            $category = ContestCategory::factory()->create(['name' => $categoryName, 'type' => 'group']);
            $contest = Contest::factory()->for($category, 'category')->create();
            $criteria = [];
            foreach (['Production Quality' => $groupName, 'Production Timing' => $groupName, 'Delivery Performance' => $deliveryGroup, 'Other Criterion' => 'Other Group'] as $name => $group) {
                $criteria[$name] = Criterion::create([
                    'contest_id' => $contest->id, 'name' => $name, 'group_name' => $group,
                    'weight_percent' => 25, 'max_points' => 100, 'sort' => count($criteria),
                ]);
            }
            $judges = [];
            foreach (['submitted', 'submitted', 'submitted', 'draft'] as $status) {
                $judge = Judge::factory()->create();
                $contest->judges()->attach($judge, ['phase' => null]);
                JudgeScoreSheet::create(['contest_id' => $contest->id, 'judge_id' => $judge->id, 'status' => $status]);
                $judges[] = $judge;
            }
            foreach ([
                ['A', ['Production Quality' => [10, 11, 11, 99], 'Production Timing' => [20, 21, 21, 99], 'Delivery Performance' => [1, 1, 1, 99], 'Other Criterion' => [90, 90, 90, 99]]],
                ['B', ['Production Quality' => [9, 9, 9, 99], 'Production Timing' => [10, 10, 10, 99], 'Delivery Performance' => [15, 15, 15, 99]]],
                ['C', ['Production Quality' => [8, 8, 8, 99]]],
            ] as [$suffix, $scores]) {
                $division = Division::factory()->create(['code' => $prefix.$suffix]);
                $team = Contestant::factory()->for($division)->for($contest)->create(['full_name' => "{$prefix} Team {$suffix}"]);
                foreach ($scores as $name => $values) {
                    foreach ($values as $index => $score) {
                        Score::create([
                            'contest_id' => $contest->id, 'contestant_id' => $team->id,
                            'judge_id' => $judges[$index]->id, 'criterion_id' => $criteria[$name]->id, 'raw_score' => $score,
                        ]);
                    }
                }
            }
            $contests[] = [$contest, $prefix];
        }

        $response = $this->actingAs($admin)->get(route('dashboards.broadcast-special-awards'))
            ->assertOk()->assertSee('View breakdown')
            ->assertSee('Production Quality')->assertSee('Production Timing')->assertSee('Delivery Performance')
            ->assertSee('10.00')->assertSee('20.00')->assertSee('Subtotal: 31.00')->assertSee('Subtotal: 34.00')
            ->assertSee('Rank sum: 3')->assertSee('Provisional:')
            ->assertDontSee('Other Criterion');
        $this->assertSame(4, substr_count($response->getContent(), '>View breakdown</summary>'));

        foreach ($contests as [$contest, $prefix]) {
            $configuration = collect($response->viewData('contestAwards'))->firstWhere('contest.id', $contest->id);
            $entries = collect($configuration['awards'])->firstWhere('title', 'Best Overall Production')['entries'];
            $this->assertCount(2, $entries);
            $this->assertSame($prefix.'B', $entries[0]['division']);
            $this->assertSame(3, $entries[0]['metric_value']);
            $breakdowns = array_values($entries[0]['breakdown']);
            $this->assertSame(['Production Quality', 'Production Timing', 'Delivery Performance'], array_column($breakdowns[0]['criteria'], 'criterion'));
            $this->assertSame([9.0, 10.0, 15.0], array_column($breakdowns[0]['criteria'], 'score'));
            $this->assertSame([34.0, 34.0, 34.0], array_column($breakdowns, 'subtotal'));
            $this->assertSame([1, 1, 1], array_column($breakdowns, 'rank'));
            $this->assertSame($prefix.'A', $entries[1]['division']);
            $this->assertSame(6, $entries[1]['metric_value']);
            $this->assertSame([10.0, 20.0, 1.0], array_column(array_values($entries[1]['breakdown'])[0]['criteria'], 'score'));
            $response->assertSee("View overall production breakdown for {$prefix}A, {$prefix} Team A");
            $response->assertSee("View overall production breakdown for {$prefix}B, {$prefix} Team B");
        }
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
            $this->assertSame(3, $entries[0]['metric_value']);
            $offset = 1;
            $this->assertSame($categoryName.' Member 2', $entries[$offset]['name']);
            $this->assertSame(5, $entries[$offset]['metric_value']);
            $this->assertSame(6, $entries[$offset + 1]['metric_value']);
            $this->assertSame(6, $entries[$offset + 2]['metric_value']);
            $this->assertSame($entries[$offset + 1]['award_rank'], $entries[$offset + 2]['award_rank']);

            TeamMember::create(['contestant_id' => $team->id, 'name' => 'Duplicate', 'role' => $criterionName.' 2']);
            $response = $this->get(route('dashboards.broadcast-special-awards'))->assertOk();
            $configuration = collect($response->viewData('contestAwards'))->firstWhere('contest.id', $contest->id);
            $entries = collect($configuration['awards'])->firstWhere('title', $awardName)['entries'];
            $this->assertCount(count($positions) - 1, $entries);
            $this->assertNotContains($categoryName.' Member 2', array_column($entries, 'name'));
        }
    }
}
