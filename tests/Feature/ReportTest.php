<?php

namespace Tests\Feature;

use App\Exports\OfficialResultsExport;
use App\Models\AcademyTwg;
use App\Models\Contest;
use App\Models\Contestant;
use App\Models\ContestCategory;
use App\Models\Criterion;
use App\Models\Division;
use App\Models\FinalResult;
use App\Models\Judge;
use App\Models\JudgeScoreComponent;
use App\Models\JudgeScoreSheet;
use App\Models\LearnerContestant;
use App\Models\SchoolOfficeOption;
use App\Models\Score;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\Reports\ReportDataService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_official_preview_exports_and_super_admin_announced_rank_overrides(): void
    {
        foreach (['super_admin', 'RTWG_admin'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $rtwg = User::factory()->create();
        $rtwg->assignRole('RTWG_admin');
        $contest = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'group', 'name' => 'Group Reporting']), 'category'
        )->create();
        $entries = [];
        foreach (range(1, 7) as $rank) {
            $entry = Contestant::factory()->for($contest)->create(['full_name' => "TEAM {$rank}"]);
            foreach ([1, 2] as $member) {
                TeamMember::factory()->for($entry, 'contestant')->create(['name' => "TEAM {$rank} MEMBER {$member}", 'role' => 'Reporter']);
            }
            FinalResult::create([
                'contest_id' => $contest->id, 'contestant_id' => $entry->id,
                'rank_sum' => $rank, 'final_rank' => $rank, 'is_disqualified' => false,
            ]);
            $entries[$rank] = $entry;
        }
        $rankUrl = route('admin.reports.contest.rank', [$contest, $entries[6]]);
        $this->actingAs($rtwg)->patch($rankUrl, ['announced_rank' => 1])->assertForbidden();
        $this->actingAs($admin)->get(route('admin.reports.contest.preview', $contest))->assertOk()
            ->assertSee('TEAM 1 MEMBER 1')->assertSee('TEAM 5 MEMBER 2')->assertDontSee('TEAM 6 MEMBER 1');
        $this->patch($rankUrl, ['announced_rank' => 0])->assertSessionHasErrors('announced_rank');
        $this->patch($rankUrl, [])->assertSessionHasErrors('announced_rank');
        $this->patch($rankUrl, ['announced_rank' => 1])->assertRedirect();
        $this->assertSame(6, $entries[6]->fresh()->finalResult->final_rank);
        $data = app(ReportDataService::class)->officialReportResults($contest);
        $this->assertSame([1, 6, 2, 3, 4, 5], $data['results']->pluck('contestant_id')->map(
            fn ($id) => array_search($id, array_map(fn ($entry) => $entry->id, $entries), true)
        )->all());
        $this->get(route('admin.reports.contest.preview', $contest))->assertOk()->assertSee('TEAM 6 MEMBER 1')->assertSee('TEAM 6 MEMBER 2');
        $pdfHtml = view('reports.official-results', $data + [
            'generatedAt' => now(), 'printedBy' => $admin->name, 'printStatus' => $contest->status,
        ])->render();
        $this->assertStringContainsString('TEAM 6 MEMBER 1', $pdfHtml);
        $this->assertStringContainsString('TEAM 6 MEMBER 2', $pdfHtml);
        $export = (new OfficialResultsExport($contest))->collection();
        $this->assertCount(12, $export);
        $this->assertSame(1, $export->firstWhere('complete_name', 'TEAM 6 MEMBER 1')['rank']);
        $this->assertSame('TEAM 6', $export->firstWhere('complete_name', 'TEAM 6 MEMBER 2')['team']);
        $download = $this->get(route('admin.reports.contest.xlsx', $contest))->assertOk()
            ->assertDownload("official-results-contest-{$contest->id}.xlsx");
        $path = $download->baseResponse->getFile()->getPathname();
        try {
            $sheet = IOFactory::load($path)->getActiveSheet();
            $this->assertSame('Team', $sheet->getCell('F1')->getValue());
            $this->assertSame('TEAM 6 MEMBER 1', $sheet->getCell('E4')->getValue());
            $this->assertSame('TEAM 6 MEMBER 2', $sheet->getCell('E5')->getValue());
            $this->assertSame('TEAM 6', $sheet->getCell('F5')->getValue());
        } finally {
            unlink($path);
        }
        $entries[6]->finalResult()->update(['final_rank' => 7]);
        $this->assertSame(1, $entries[6]->fresh()->announcedRankOverride->rank);
        $this->assertSame(7, $entries[6]->fresh()->finalResult->final_rank);
        $this->assertDatabaseHas('audit_logs', ['action' => 'updated_announced_rank', 'model_id' => (string) $entries[6]->id]);
        $this->patch($rankUrl, ['announced_rank' => ''])->assertRedirect();
        $this->assertDatabaseMissing('announced_rank_overrides', ['contestant_id' => $entries[6]->id]);
        $this->get(route('admin.reports.contest.preview', $contest))->assertDontSee('TEAM 6 MEMBER 1');
    }

    public function test_official_preview_includes_ties_at_rank_five_and_excludes_ineligible_entries(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $contest = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'individual', 'name' => 'News Writing']), 'category'
        )->create();
        foreach ([
            ['First', 1, false],
            ['Fifth A', 5, false],
            ['Fifth B', 5, false],
            ['Sixth', 6, false],
            ['Disqualified', 1, true],
            ['NO ENTRY', 1, false],
        ] as [$name, $rank, $disqualified]) {
            $entry = Contestant::factory()->for($contest)->create(['full_name' => $name]);
            FinalResult::create([
                'contest_id' => $contest->id, 'contestant_id' => $entry->id, 'final_rank' => $rank,
                'rank_sum' => $rank, 'is_disqualified' => $disqualified,
            ]);
        }
        $this->actingAs($admin)->get(route('admin.reports.contest.preview', $contest))->assertOk()
            ->assertSee('First')->assertSee('Fifth A')->assertSee('Fifth B')
            ->assertDontSee('Disqualified')->assertDontSee('NO ENTRY');
        $names = (new OfficialResultsExport($contest))->collection()->pluck('complete_name')->all();
        $this->assertSame(['First', 'Fifth A', 'Fifth B'], $names);
    }

    public function test_national_qualifier_list_combines_selections_and_allows_super_admin_source_overrides(): void
    {
        foreach (['super_admin', 'RTWG_admin'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $rtwg = User::factory()->create();
        $rtwg->assignRole('RTWG_admin');
        $individual = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'individual', 'name' => 'News Writing']), 'category'
        )->create();
        $winner = Contestant::factory()->for($individual)->create(['full_name' => 'AUTO QUALIFIER']);
        FinalResult::create(['contest_id' => $individual->id, 'contestant_id' => $winner->id, 'final_rank' => 1, 'rank_sum' => 1]);
        $group = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'group', 'name' => 'Group Event']), 'category'
        )->create();
        $team = Contestant::factory()->for($group)->create(['full_name' => 'TEAM']);
        $member = TeamMember::factory()->for($team, 'contestant')->create([
            'name' => 'MANUAL QUALIFIER', 'role' => 'Reporter', 'is_national_qualifier' => true,
        ]);
        TeamMember::factory()->for($team, 'contestant')->create(['name' => 'NOT QUALIFIED']);
        FinalResult::create(['contest_id' => $group->id, 'contestant_id' => $team->id, 'final_rank' => 2, 'rank_sum' => 2]);
        $cdp = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'group', 'name' => 'Collaborative Desktop Publishing']), 'category'
        )->create();
        $cdpTeam = Contestant::factory()->for($cdp)->create();
        TeamMember::factory()->for($cdpTeam, 'contestant')->create([
            'name' => 'AUTO AND MANUAL MEMBER', 'role' => 'Editor', 'is_national_qualifier' => true,
        ]);
        FinalResult::create(['contest_id' => $cdp->id, 'contestant_id' => $cdpTeam->id, 'final_rank' => 1, 'rank_sum' => 1]);
        $roleUrl = route('admin.reports.qualifiers.role', [$group, $team, $member]);
        $rankUrl = route('admin.reports.contest.rank', [$group, $team]);
        $this->actingAs($rtwg)->get(route('admin.reports.national-qualifiers'))->assertOk()
            ->assertSee('AUTO QUALIFIER')->assertSee('MANUAL QUALIFIER')->assertSee('Role / assigned task')
            ->assertSee('Reporter')->assertDontSee('NOT QUALIFIED')->assertDontSee('Save role');
        $this->patch($roleUrl, ['role' => 'Anchor 1'])->assertForbidden();
        $this->actingAs($admin)->patch($roleUrl, ['role' => 'Anchor 1'])->assertRedirect();
        $this->patch($rankUrl, ['announced_rank' => 4])->assertRedirect();
        $this->assertSame('Anchor 1', $member->fresh()->role);
        $this->assertSame(2, $team->fresh()->finalResult->final_rank);
        $response = $this->get(route('admin.reports.national-qualifiers'))->assertOk()
            ->assertSee('Anchor 1')->assertSee('MANUAL QUALIFIER')->assertSee('Save rank');
        $this->assertCount(1, $response->viewData('learners')->filter(
            fn (array $row): bool => ($row['learner']->name ?? $row['learner']->full_name) === 'AUTO AND MANUAL MEMBER'
        ));
        $this->assertDatabaseHas('audit_logs', ['action' => 'updated_qualifier_role', 'model_id' => (string) $member->id]);
        $other = TeamMember::factory()->create();
        $this->patch(route('admin.reports.qualifiers.role', [$group, $team, $other]), ['role' => 'Anchor'])->assertNotFound();
    }

    public function test_super_admin_can_remove_and_restore_qualifier_entries_from_both_lists(): void
    {
        foreach (['super_admin', 'RTWG_admin'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $rtwg = User::factory()->create();
        $rtwg->assignRole('RTWG_admin');
        $individual = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'individual', 'name' => 'News Writing']), 'category'
        )->create();
        $otherContest = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'individual', 'name' => 'Feature Writing']), 'category'
        )->create();
        $linkedLearner = LearnerContestant::create(['full_name' => 'Auto Winner', 'lrn' => '001234567890']);
        $winner = Contestant::factory()->for($individual)->create([
            'full_name' => 'Auto Winner', 'learner_contestant_id' => $linkedLearner->id,
            'is_national_qualifier' => true, 'is_in_enhancement_cliniquing' => true,
        ]);
        FinalResult::create(['contest_id' => $individual->id, 'contestant_id' => $winner->id, 'rank_sum' => 1, 'final_rank' => 1]);
        $otherEntry = Contestant::factory()->for($otherContest)->create([
            'full_name' => 'Other Entry', 'learner_contestant_id' => $linkedLearner->id,
            'is_national_qualifier' => true, 'is_in_enhancement_cliniquing' => true,
        ]);
        FinalResult::create(['contest_id' => $otherContest->id, 'contestant_id' => $otherEntry->id, 'rank_sum' => 2, 'final_rank' => 2]);
        $group = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'group', 'name' => 'Collaborative Desktop Publishing']), 'category'
        )->create();
        $team = Contestant::factory()->for($group)->create();
        $member = TeamMember::factory()->for($team, 'contestant')->create(['name' => 'Auto Member', 'is_in_enhancement_cliniquing' => true]);
        $otherMember = TeamMember::factory()->for($team, 'contestant')->create(['name' => 'Other Member']);
        FinalResult::create(['contest_id' => $group->id, 'contestant_id' => $team->id, 'rank_sum' => 1, 'final_rank' => 1]);

        $individualUrl = route('admin.reports.qualifiers.exclusion', [$individual, $winner]);
        $memberUrl = route('admin.reports.qualifiers.exclusion', [$group, $team, $member]);
        $payload = ['is_excluded_from_national_qualifiers' => 1];
        $this->patch($individualUrl, $payload)->assertRedirect(route('login'));
        $this->actingAs($rtwg)->patch($individualUrl, $payload)->assertForbidden();
        $this->actingAs($admin)->get(route('admin.reports.national-qualifiers'))->assertOk()
            ->assertSee('Remove Auto Winner')->assertSee('Remove Auto Member');
        $this->patch($individualUrl, ['is_excluded_from_national_qualifiers' => 'invalid'])->assertSessionHasErrors('is_excluded_from_national_qualifiers');
        $this->patch(route('admin.reports.qualifiers.exclusion', [$group, $team, TeamMember::factory()->create()]), $payload)->assertNotFound();
        $this->patch($individualUrl, $payload)->assertRedirect(route('admin.reports.national-qualifiers'));
        $this->patch($memberUrl, $payload)->assertRedirect(route('admin.reports.national-qualifiers'));
        $this->assertTrue($winner->fresh()->is_national_qualifier);
        $this->assertTrue($winner->fresh()->is_in_enhancement_cliniquing);
        $this->assertSame(1, $winner->finalResult->final_rank);
        $this->assertDatabaseHas('audit_logs', ['action' => 'updated_national_qualifier_exclusion', 'model_id' => $member->id]);
        $response = $this->get(route('admin.reports.national-qualifiers'))->assertOk()->assertSee('Removed entries (2)');
        $names = $response->viewData('learners')->map(fn ($row) => $row['learner']->name ?? $row['learner']->full_name)->all();
        $this->assertNotContains('Auto Winner', $names);
        $this->assertNotContains('Auto Member', $names);
        $this->assertContains('Other Entry', $names);
        $this->assertContains('Other Member', $names);
        $this->actingAs($rtwg)->get(route('admin.reports.national-qualifiers'))->assertDontSee('Auto Winner')->assertDontSee('Auto Member')->assertDontSee('Removed entries');
        $this->get(route('admin.reports.cliniquing'))->assertDontSee('Auto Winner')->assertDontSee('Auto Member')->assertSee('Other Member');
        $this->actingAs($admin)->get(route('academy.registrar.attendance', ['date' => '2026-12-19']))
            ->assertDontSee('WINNER, AUTO')->assertDontSee('MEMBER, AUTO')->assertSee('MEMBER, OTHER');
        $this->get(route('academy.registrar.id-cards'))->assertDontSee('WINNER, AUTO')->assertDontSee('MEMBER, AUTO');
        $topFive = $this->get(route('admin.reports.top-five'))->assertOk();
        $this->assertArrayNotHasKey($winner->id, $topFive->viewData('automaticSelections')['contestants'][$individual->id] ?? []);
        $this->assertArrayNotHasKey($member->id, $topFive->viewData('automaticSelections')['team_members'][$group->id] ?? []);
        $this->get(route('academy.cliniquing.index', ['contest_id' => $group->id]))->assertSee('Removed by a super administrator');
        $this->get(route('admin.tabulation.show', $individual))->assertSee('Removed by a super administrator');
        $this->patch(route('admin.tabulation.selections', [$individual, $winner]), ['is_national_qualifier' => 1])->assertStatus(422);
        $this->patch(route('academy.cliniquing.update', [$group, $team, $member]), ['is_in_enhancement_cliniquing' => 1])->assertStatus(422);
        $this->patch($memberUrl, ['is_excluded_from_national_qualifiers' => 0])->assertRedirect();
        $this->patch($individualUrl, ['is_excluded_from_national_qualifiers' => 0])->assertRedirect();
        $this->get(route('admin.reports.national-qualifiers'))->assertSee('Auto Winner')->assertSee('Auto Member');
        $this->get(route('admin.reports.cliniquing'))->assertSee('Auto Winner')->assertSee('Auto Member');
        $this->assertTrue($member->fresh()->is_in_enhancement_cliniquing);
        $this->assertFalse($otherMember->fresh()->is_excluded_from_national_qualifiers);
        $otherUrl = route('admin.reports.qualifiers.exclusion', [$otherContest, $otherEntry]);
        $this->patch($otherUrl, $payload)->assertSessionHasNoErrors();
        $this->actingAs($rtwg)->get(route('admin.reports.national-qualifiers'))->assertDontSee('Other Entry');
        $this->get(route('admin.reports.cliniquing'))->assertDontSee('Other Entry');
        $this->actingAs($admin)->patch($otherUrl, ['is_excluded_from_national_qualifiers' => 0])->assertSessionHasNoErrors();
        $this->get(route('admin.reports.national-qualifiers'))->assertSee('Other Entry');
    }

    public function test_admin_can_save_winner_selections_for_individuals_and_team_members(): void
    {
        Role::findOrCreate('super_admin', 'web');
        Role::findOrCreate('judge', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $judge = User::factory()->create();
        $judge->assignRole('judge');
        $individual = Contest::factory()->for(ContestCategory::factory()->create(['type' => 'individual']), 'category')->create();
        $group = Contest::factory()->for(ContestCategory::factory()->create(['type' => 'group']), 'category')->create();
        $person = Contestant::factory()->for($individual)->create(['full_name' => 'INDIVIDUAL WINNER']);
        $team = Contestant::factory()->for($group)->create();
        $member = TeamMember::factory()->for($team, 'contestant')->create(['name' => 'TEAM WINNER']);
        $otherMember = TeamMember::factory()->create();
        foreach ([$person, $team] as $entry) {
            FinalResult::create([
                'contest_id' => $entry->contest_id, 'contestant_id' => $entry->id,
                'rank_sum' => 3, 'final_rank' => 1, 'is_disqualified' => false,
            ]);
        }
        $selection = ['is_national_qualifier' => 1, 'is_in_enhancement_cliniquing' => 1];
        $personRoute = route('admin.tabulation.selections', [$individual, $person]);
        $memberRoute = route('admin.tabulation.selections', [$group, $team, $member]);

        $this->actingAs($judge)->patch($personRoute, $selection)->assertForbidden();
        $this->actingAs($admin)->get(route('admin.tabulation.show', $individual))
            ->assertOk()->assertSee('INDIVIDUAL WINNER')->assertSee('National qualifier');
        $this->get(route('admin.tabulation.show', $group))->assertOk()->assertSee('TEAM WINNER');
        $this->patch($personRoute, $selection)->assertRedirect();
        $this->patch($memberRoute, $selection)->assertRedirect();
        $this->assertTrue($person->fresh()->is_national_qualifier);
        $this->assertTrue($member->fresh()->is_in_enhancement_cliniquing);
        $this->assertDatabaseHas('audit_logs', ['action' => 'updated_winner_selections', 'model_id' => $member->id]);
        $this->patch(route('admin.tabulation.selections', [$group, $team, $otherMember]), $selection)->assertNotFound();
        $this->patch(route('admin.tabulation.selections', [$group, $team]), $selection)->assertNotFound();
        $this->patch($personRoute, ['is_national_qualifier' => 'invalid', 'is_in_enhancement_cliniquing' => 1])->assertSessionHasErrors('is_national_qualifier');
        $this->patch($personRoute, ['is_national_qualifier' => 0, 'is_in_enhancement_cliniquing' => 0])->assertRedirect();
        $this->assertFalse($person->fresh()->is_in_enhancement_cliniquing);
        $team->finalResult->update(['is_disqualified' => true]);
        $this->patch($memberRoute, $selection)->assertStatus(422);
    }

    public function test_printable_winner_reports_include_top_five_and_selected_eligible_learners(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $individual = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'individual', 'name' => 'News Writing']),
            'category'
        )->create(['status' => 'ongoing']);
        $group = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'group', 'name' => 'Group Event']),
            'category'
        )->create(['status' => 'published']);
        foreach ([1 => 'FIRST LEARNER', 5 => 'FIFTH LEARNER', 6 => 'SIXTH LEARNER'] as $rank => $name) {
            $entry = Contestant::factory()->for($individual)->create([
                'full_name' => $name, 'is_in_enhancement_cliniquing' => $rank === 6,
            ]);
            FinalResult::create([
                'contest_id' => $individual->id, 'contestant_id' => $entry->id,
                'rank_sum' => $rank, 'final_rank' => $rank, 'is_disqualified' => false,
            ]);
        }

        $tie = Contestant::factory()->for($individual)->create(['full_name' => 'TIED FIFTH LEARNER']);
        FinalResult::create([
            'contest_id' => $individual->id, 'contestant_id' => $tie->id,
            'rank_sum' => 5, 'final_rank' => 5, 'is_disqualified' => false,
        ]);
        $team = Contestant::factory()->for($group)->create(['full_name' => 'WINNING TEAM']);
        TeamMember::factory()->for($team, 'contestant')->create([
            'name' => 'SELECTED MEMBER', 'school' => 'MEMBER SCHOOL', 'is_in_enhancement_cliniquing' => true,
        ]);
        TeamMember::factory()->for($team, 'contestant')->create(['name' => 'UNSELECTED MEMBER']);
        FinalResult::create([
            'contest_id' => $group->id, 'contestant_id' => $team->id,
            'rank_sum' => 1, 'final_rank' => 1, 'is_disqualified' => false,
        ]);
        $dq = Contestant::factory()->for($individual)->create(['full_name' => 'DQ LEARNER', 'is_in_enhancement_cliniquing' => true]);
        FinalResult::create([
            'contest_id' => $individual->id, 'contestant_id' => $dq->id,
            'rank_sum' => 2, 'final_rank' => 2, 'is_disqualified' => true,
        ]);

        $this->actingAs($admin)->get(route('admin.reports.top-five'))
            ->assertOk()->assertSee('News Writing')->assertSee('Group Event')
            ->assertSee('FIRST LEARNER')->assertSee('FIFTH LEARNER')->assertSee('TIED FIFTH LEARNER')->assertSee('SELECTED MEMBER')
            ->assertDontSee('SIXTH LEARNER')->assertDontSee('DQ LEARNER')->assertSee('Ongoing');
        $this->get(route('admin.reports.cliniquing'))
            ->assertOk()->assertSee('SELECTED MEMBER')->assertSee('MEMBER SCHOOL')->assertSee('SIXTH LEARNER')
            ->assertDontSee('UNSELECTED MEMBER')->assertDontSee('DQ LEARNER');
        $this->get(route('admin.reports.index'))->assertSee('Print Top 5 Results')->assertDontSee('Print Enhancement Cliniquing List');
    }

    public function test_cliniquing_list_attendance_and_excel_include_learner_details(): void
    {
        Role::findOrCreate('super_admin', 'web');
        Role::findOrCreate('judge', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $judge = User::factory()->create();
        $judge->assignRole('judge');
        $division = Division::factory()->create(['code' => 'ADN']);
        $individual = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'individual', 'name' => 'News Writing']), 'category'
        )->create();
        $group = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'group', 'name' => 'Group Event']), 'category'
        )->create();
        $individualLearner = LearnerContestant::create(['full_name' => 'AUTO LEARNER', 'lrn' => '001234567890']);
        $memberLearner = LearnerContestant::create(['full_name' => 'SELECTED MEMBER', 'lrn' => '009876543210']);
        $person = Contestant::factory()->for($individual)->for($division)->create([
            'full_name' => 'AUTO LEARNER', 'gender' => 'Female', 'school' => '=Example School',
            'learner_contestant_id' => $individualLearner->id, 'school_paper_name' => 'The Example',
        ]);
        $team = Contestant::factory()->for($group)->for($division)->create(['school_paper_name' => 'Team Paper']);
        TeamMember::factory()->for($team, 'contestant')->create([
            'name' => 'SELECTED MEMBER', 'gender' => 'Male', 'school' => 'MEMBER SCHOOL',
            'learner_contestant_id' => $memberLearner->id, 'is_in_enhancement_cliniquing' => true,
        ]);
        TeamMember::factory()->for($team, 'contestant')->create([
            'name' => 'NO LRN MEMBER', 'is_in_enhancement_cliniquing' => true,
        ]);
        foreach ([$person, $team] as $entry) {
            FinalResult::create([
                'contest_id' => $entry->contest_id, 'contestant_id' => $entry->id,
                'rank_sum' => 1, 'final_rank' => 1, 'is_disqualified' => false,
            ]);
        }

        $this->actingAs($judge)->get(route('admin.reports.cliniquing'))->assertForbidden();
        $this->get(route('admin.reports.cliniquing.xlsx'))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.reports.cliniquing'))
            ->assertOk()->assertSee('Convert to attendance sheet')->assertSee('Export to Excel')
            ->assertSee('Gender/Sex')->assertSee('001234567890')->assertSee('009876543210')
            ->assertSee('Female')->assertSee('Male')->assertSee('NO LRN MEMBER')->assertSee('School Paper / Station')
            ->assertSee('The Example')->assertSee('Team Paper')->assertDontSee('Signature');
        $this->get(route('admin.reports.cliniquing', ['attendance' => 1]))
            ->assertOk()->assertSee('Attendance Sheet')->assertSee('Signature')->assertSee('Back to list')
            ->assertSee('AUTO LEARNER')->assertSee('SELECTED MEMBER')->assertSee('NO LRN MEMBER');

        foreach ([false, true] as $attendance) {
            $response = $this->get(route('admin.reports.cliniquing.xlsx', $attendance ? ['attendance' => 1] : []))
                ->assertOk()->assertDownload($attendance ? 'cliniquing-attendance.xlsx' : 'cliniquing-list.xlsx');
            $path = $response->baseResponse->getFile()->getPathname();
            try {
                $sheet = IOFactory::load($path)->getActiveSheet();
                $this->assertSame('No.', $sheet->getCell('A1')->getValue());
                $this->assertSame('LRN', $sheet->getCell('C1')->getValue());
                $this->assertSame('Gender/Sex', $sheet->getCell('D1')->getValue());
                $this->assertSame('001234567890', $sheet->getCell('C2')->getValue());
                $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('C2')->getDataType());
                $this->assertSame('Female', $sheet->getCell('D2')->getValue());
                $this->assertSame('=Example School', $sheet->getCell('F2')->getValue());
                $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('F2')->getDataType());
                $this->assertSame('School Paper / Station', $sheet->getCell('G1')->getValue());
                $this->assertSame('The Example', $sheet->getCell('G2')->getValue());
                $this->assertSame('Team Paper', $sheet->getCell('G3')->getValue());
                $this->assertSame('009876543210', $sheet->getCell('C3')->getValue());
                $this->assertSame('Male', $sheet->getCell('D3')->getValue());
                $this->assertSame('MEMBER SCHOOL', $sheet->getCell('F3')->getValue());
                $this->assertNull($sheet->getCell('C4')->getValue());
                $this->assertSame(3, $sheet->getCell('A4')->getValue());
                $this->assertSame($attendance ? 'Signature' : null, $sheet->getCell('N1')->getValue());
                $this->assertNull($sheet->getCell('N2')->getValue());
            } finally {
                unlink($path);
            }
        }
    }

    public function test_broadcast_station_is_shown_on_memo_and_attendance_reports(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $contest = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'group', 'name' => 'Radio Script Writing & Broadcasting']), 'category'
        )->create();
        $team = Contestant::factory()->for($contest)->create(['station_name' => 'Station Twelve', 'school_paper_name' => null]);
        TeamMember::factory()->for($team, 'contestant')->create(['name' => 'Broadcast Learner', 'is_in_enhancement_cliniquing' => true]);
        FinalResult::create(['contest_id' => $contest->id, 'contestant_id' => $team->id, 'final_rank' => 1]);

        $this->actingAs($admin)->get(route('admin.reports.memo-ready'))->assertSee('School Paper / Station')->assertSee('Station Twelve');
        $this->get(route('admin.reports.cliniquing', ['attendance' => 1]))->assertSee('School Paper / Station')->assertSee('Station Twelve');
        $this->get(route('academy.registrar.attendance', ['date' => '2026-12-19']))->assertSee('School Paper / Station')->assertSee('Station Twelve');
    }

    public function test_empty_cliniquing_attendance_sheet_displays_no_learners(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        $this->actingAs($admin)->get(route('admin.reports.cliniquing', ['attendance' => 1]))
            ->assertOk()->assertSee('Signature')->assertSee('No learners selected for enhancement cliniquing.')
            ->assertSee('colspan="14"', false);
    }

    public function test_memo_ready_delegates_list_includes_only_eligible_first_place_individuals_and_teams(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $division = Division::factory()->create(['code' => 'ADN']);
        $individualCategory = ContestCategory::factory()->create(['type' => 'individual', 'name' => 'News Writing']);

        foreach (['English', 'Filipino'] as $medium) {
            $contest = Contest::factory()->for($individualCategory, 'category')->create([
                'level' => 'Elementary',
                'language' => $medium,
            ]);
            foreach ([1, 2, 3, 4, 5, 6] as $rank) {
                $entry = Contestant::factory()->for($division)->for($contest)->create([
                    'full_name' => "Individual {$medium} Rank {$rank}",
                    'gender' => 'Female',
                    'school' => 'Individual School',
                    'coach' => 'Individual Coach',
                    'school_paper_name' => 'Individual Paper',
                ]);
                FinalResult::create([
                    'contest_id' => $contest->id,
                    'contestant_id' => $entry->id,
                    'rank_sum' => $rank,
                    'final_rank' => $rank,
                    'is_disqualified' => false,
                ]);
            }
        }

        $englishContest = Contest::query()->where('category_id', $individualCategory->id)
            ->where('language', 'English')->firstOrFail();
        foreach ([
            ['TIED FIRST LEARNER', false],
            ['DISQUALIFIED FIRST LEARNER', true],
            ['NO ENTRY', false],
        ] as [$name, $disqualified]) {
            $entry = Contestant::factory()->for($division)->for($englishContest)->create(['full_name' => $name]);
            FinalResult::create([
                'contest_id' => $englishContest->id,
                'contestant_id' => $entry->id,
                'rank_sum' => 1,
                'final_rank' => 1,
                'is_disqualified' => $disqualified,
            ]);
        }

        $groupContest = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'group', 'name' => 'Group Reporting']),
            'category'
        )->create(['level' => 'Secondary', 'language' => 'English']);
        foreach ([1, 2, 3, 4, 5, 6] as $rank) {
            $entry = Contestant::factory()->for($division)->for($groupContest)->create([
                'school' => 'Group School',
                'coach' => 'Group Coach', 'school_paper_name' => 'Group Paper',
            ]);
            TeamMember::factory()->for($entry, 'contestant')->create([
                'name' => "Group Member Rank {$rank}",
                'role' => 'Reporter',
                'gender' => 'Male',
                'school' => 'Member School',
            ]);
            if ($rank === 1) {
                $entry->teamMembers()->create([
                    'name' => 'Group Member Rank 1 Second',
                    'role' => 'Editor',
                    'gender' => 'Female',
                    'school' => 'Member School',
                ]);
            }
            FinalResult::create([
                'contest_id' => $groupContest->id,
                'contestant_id' => $entry->id,
                'rank_sum' => $rank,
                'final_rank' => $rank,
                'is_disqualified' => false,
            ]);
        }
        $tiedTeam = Contestant::factory()->for($division)->for($groupContest)->create(['coach' => 'Tied Coach']);
        TeamMember::factory()->for($tiedTeam, 'contestant')->create([
            'name' => 'TIED GROUP MEMBER',
            'role' => 'Editor',
            'school' => 'Other School',
        ]);
        FinalResult::create([
            'contest_id' => $groupContest->id,
            'contestant_id' => $tiedTeam->id,
            'rank_sum' => 1,
            'final_rank' => 1,
            'is_disqualified' => false,
        ]);

        $paperContest = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'school_paper', 'name' => 'School Paper']),
            'category'
        )->create(['level' => 'Secondary', 'language' => 'Filipino']);
        foreach (range(1, 11) as $rank) {
            $entry = Contestant::factory()->for($division)->for($paperContest)->create([
                'school_paper_name' => "Paper Rank {$rank}",
                'coach' => 'Adviser One; Adviser Two',
                'school' => 'Paper School',
                'school_head' => 'School Principal',
            ]);
            FinalResult::create([
                'contest_id' => $paperContest->id,
                'contestant_id' => $entry->id,
                'rank_sum' => $rank,
                'final_rank' => $rank,
                'is_disqualified' => false,
            ]);
        }

        $this->actingAs($admin)->get(route('admin.reports.memo-ready'))
            ->assertOk()
            ->assertSee('NATIONAL SCHOOLS')
            ->assertSee('PRESS CONFERENCE (NSPC) 2027')
            ->assertSee('LIST OF DELEGATES')
            ->assertSeeInOrder([
                'A. List of Participants for Individual Contests',
                'Individual English Rank 1',
                'TIED FIRST LEARNER',
                'B. List of Participants for Group Contests',
                'Group Member Rank 1',
            ])
            ->assertSee('rowspan="3"', false)
            ->assertSee('Individual Filipino Rank 1')
            ->assertDontSee('Individual English Rank 2')
            ->assertDontSee('Individual Filipino Rank 3')
            ->assertSee('Group Member Rank 1 Second')
            ->assertSee('TIED GROUP MEMBER')
            ->assertSee('Other School')
            ->assertSee('Tied Coach')
            ->assertDontSee('Group Member Rank 2')
            ->assertDontSee('DISQUALIFIED FIRST LEARNER')
            ->assertDontSee('NO ENTRY')
            ->assertDontSee('Paper Rank 1')
            ->assertSee('Complete Name')
            ->assertSee('Gender')
            ->assertSee('School')
            ->assertSee('Division')
            ->assertSee('Coach')
            ->assertSee('School Paper')
            ->assertSee('Role/Task')
            ->assertSee('Individual Coach')
            ->assertSee('Individual Paper')
            ->assertSee('Member School')
            ->assertSee('Group Coach')
            ->assertSee('Group Paper')
            ->assertSee('Reporter');

        $this->get(route('admin.reports.index'))->assertSee('Memo-ready Results · Top 1')
            ->assertSee('Memo-ready Results · Top 3 Individual / Top 5 Group')->assertSee('Memo-ready Results · Top 5 Both');

        $this->get(route('admin.reports.memo-ready', ['range' => 'top3-5']))
            ->assertOk()->assertSee('Individual English Rank 3')->assertDontSee('Individual English Rank 4')
            ->assertSee('Group Member Rank 5')->assertDontSee('Group Member Rank 6')->assertDontSee('Paper Rank 1');
        $this->get(route('admin.reports.memo-ready', ['range' => 'top5']))
            ->assertOk()->assertSee('Individual English Rank 5')->assertDontSee('Individual English Rank 6')
            ->assertSee('Group Member Rank 5')->assertDontSee('Group Member Rank 6');
        $this->get(route('admin.reports.memo-ready', ['range' => 'invalid']))->assertSessionHasErrors('range');
    }

    public function test_memo_ready_marks_automatic_manual_and_removed_qualifiers_per_learner(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $division = Division::factory()->create();
        $individual = Contest::factory()->for(ContestCategory::factory()->create(['type' => 'individual', 'name' => 'News Writing']), 'category')->create();
        $group = Contest::factory()->for(ContestCategory::factory()->create(['type' => 'group', 'name' => 'Collaborative Desktop Publishing']), 'category')->create();
        foreach ([
            ['Auto Individual', 1, false, false],
            ['Manual Individual', 2, true, false],
            ['Removed Individual', 3, true, true],
            ['Tied Third Individual', 3, false, false],
            ['Outside Individual', 6, true, false],
        ] as [$name, $rank, $manual, $excluded]) {
            $entry = Contestant::factory()->for($individual)->for($division)->create([
                'full_name' => $name, 'is_national_qualifier' => $manual, 'is_excluded_from_national_qualifiers' => $excluded,
            ]);
            FinalResult::create(['contest_id' => $individual->id, 'contestant_id' => $entry->id, 'final_rank' => $rank, 'is_disqualified' => false]);
        }
        foreach ([1, 5, 6] as $rank) {
            $entry = Contestant::factory()->for($group)->for($division)->create();
            FinalResult::create(['contest_id' => $group->id, 'contestant_id' => $entry->id, 'final_rank' => $rank, 'is_disqualified' => false]);
            TeamMember::factory()->for($entry, 'contestant')->create(['name' => 'Auto Member '.$rank]);
            if ($rank === 1) {
                TeamMember::factory()->for($entry, 'contestant')->create(['name' => 'Removed Member', 'is_excluded_from_national_qualifiers' => true]);
            }
            if ($rank === 5) {
                TeamMember::factory()->for($entry, 'contestant')->create(['name' => 'Manual Member', 'is_national_qualifier' => true]);
                TeamMember::factory()->for($entry, 'contestant')->create(['name' => 'Nonqualifier Member']);
                $tied = Contestant::factory()->for($group)->for($division)->create();
                FinalResult::create(['contest_id' => $group->id, 'contestant_id' => $tied->id, 'final_rank' => 5, 'is_disqualified' => false]);
                TeamMember::factory()->for($tied, 'contestant')->create(['name' => 'Tied Fifth Member']);
            }
        }

        $response = $this->actingAs($admin)->get(route('admin.reports.memo-ready', ['range' => 'top3-5']))->assertOk()
            ->assertSee('National Qualifier')->assertSee('Tied Third Individual')->assertSee('Tied Fifth Member')
            ->assertDontSee('Outside Individual')->assertDontSee('Auto Member 6');
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        foreach (['Auto Individual' => 'Yes', 'Manual Individual' => 'Yes', 'Removed Individual' => '—',
            'Auto Member 1' => 'Yes', 'Removed Member' => '—', 'Manual Member' => 'Yes', 'Nonqualifier Member' => '—'] as $name => $expected) {
            $cells = $xpath->query('//tr[td[normalize-space(.)="'.$name.'"]]/td[last()]');
            $this->assertSame(1, $cells->length, $name);
            $this->assertSame($expected, trim($cells->item(0)->textContent), $name);
        }
    }

    public function test_memo_ready_delegates_list_shows_empty_sections_when_no_first_place_exists(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        $this->actingAs($admin)->get(route('admin.reports.memo-ready'))
            ->assertOk()
            ->assertSee('A. List of Participants for Individual Contests')
            ->assertSee('B. List of Participants for Group Contests')
            ->assertSeeText('No rank 1 results available.');
    }

    public function test_memo_ready_sorts_each_section_and_shows_full_division_without_status_or_tie_notes(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $division = Division::factory()->create(['code' => 'XYZ', 'name' => 'Division of Sample Province']);
        $categories = [];
        foreach (['individual', 'group'] as $type) {
            foreach (['Zulu', 'Alpha'] as $name) {
                $categories[$type][$name] = ContestCategory::factory()->create([
                    'type' => $type, 'name' => $name.' '.ucfirst($type),
                ]);
            }
        }

        foreach (['individual', 'group'] as $type) {
            foreach ([
                ['Alpha', 'Secondary', 'English', 'published'],
                ['Alpha', 'Elementary', 'Filipino', 'locked'],
                ['Zulu', 'Elementary', 'English', 'ongoing'],
                ['Alpha', 'Elementary', 'English', 'published'],
            ] as [$category, $level, $medium, $status]) {
                $contest = Contest::factory()->for($categories[$type][$category], 'category')->create([
                    'level' => $level, 'language' => $medium, 'status' => $status,
                ]);
                $entry = Contestant::factory()->for($division)->for($contest)->create(['full_name' => 'Sample Learner']);
                if ($type === 'group') {
                    TeamMember::factory()->for($entry, 'contestant')->create(['name' => 'Sample Member']);
                }
                FinalResult::create([
                    'contest_id' => $contest->id, 'contestant_id' => $entry->id,
                    'rank_sum' => 1, 'final_rank' => 1, 'is_disqualified' => false,
                ]);
            }
        }

        $response = $this->actingAs($admin)->get(route('admin.reports.memo-ready'))
            ->assertOk()
            ->assertSeeInOrder([
                'A. List of Participants for Individual Contests',
                'Elementary · English · Alpha Individual',
                'Elementary · English · Zulu Individual',
                'Elementary · Filipino · Alpha Individual',
                'Secondary · English · Alpha Individual',
                'B. List of Participants for Group Contests',
                'Elementary · English · Alpha Group',
                'Elementary · English · Zulu Group',
                'Elementary · Filipino · Alpha Group',
                'Secondary · English · Alpha Group',
            ])
            ->assertSee('Division of Sample Province')
            ->assertDontSee('XYZ')
            ->assertDontSee('Published')
            ->assertDontSee('Locked')
            ->assertDontSee('Ongoing')
            ->assertDontSee('ties')
            ->assertDontSee('provisional');
        $this->assertSame(8, substr_count($response->getContent(), 'Division of Sample Province'));

        $categorySorted = $this->get(route('admin.reports.memo-ready', ['range' => 'top3-5', 'sort' => 'category']))
            ->assertOk()->assertSeeInOrder([
                'A. List of Participants for Individual Contests',
                'Elementary · English · Alpha Individual',
                'Elementary · Filipino · Alpha Individual',
                'Secondary · English · Alpha Individual',
                'Elementary · English · Zulu Individual',
                'B. List of Participants for Group Contests',
                'Elementary · English · Alpha Group',
                'Elementary · Filipino · Alpha Group',
                'Secondary · English · Alpha Group',
                'Elementary · English · Zulu Group',
            ])->assertSee('Individual: top 3 · Group: top 5')
            ->assertSee(route('admin.reports.memo-ready', ['range' => 'top3-5', 'sort' => 'level-medium']));
        $this->assertSame(8, substr_count($categorySorted->getContent(), 'Division of Sample Province'));
        $this->get(route('admin.reports.memo-ready', ['range' => 'top3-5', 'sort' => 'level-medium']))
            ->assertOk()->assertSeeInOrder([
                'Elementary · English · Alpha Individual',
                'Elementary · English · Zulu Individual',
                'Elementary · Filipino · Alpha Individual',
                'Secondary · English · Alpha Individual',
            ])->assertSee(route('admin.reports.memo-ready', ['range' => 'top3-5', 'sort' => 'category']));
        $this->get(route('admin.reports.memo-ready', ['sort' => 'invalid']))->assertSessionHasErrors('sort');
    }

    public function test_admin_can_open_reports_and_download_official_excel(): void
    {
        Role::findOrCreate('super_admin', 'web');

        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        $category = ContestCategory::factory()->create([
            'name' => 'News Writing',
            'type' => 'individual',
        ]);
        $contest = Contest::factory()->for($category, 'category')->create([
            'status' => 'published',
        ]);
        $division = Division::factory()->create(['code' => 'ADN']);
        $contestant = Contestant::factory()->for($division)->for($contest)->create([
            'pen_name' => 'ADN-001-E',
            'school' => 'Sample School',
            'school_paper_name' => 'The Campus Voice',
        ]);
        FinalResult::create([
            'contest_id' => $contest->id,
            'contestant_id' => $contestant->id,
            'rank_sum' => 6,
            'final_rank' => 1,
            'is_disqualified' => false,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.reports.index'))
            ->assertOk()
            ->assertSee('Official contest results')
            ->assertSee('News Writing')
            ->assertSee('School and school-paper masterlist')
            ->assertSee('School performance by level')
            ->assertSee('Sample School')
            ->assertSee('The Campus Voice')
            ->assertSee('10.00');

        $this->actingAs($admin)
            ->get(route('admin.reports.contest.xlsx', $contest))
            ->assertOk()
            ->assertDownload("official-results-contest-{$contest->id}.xlsx");
    }

    public function test_group_school_performance_uses_each_roster_members_school(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        $category = ContestCategory::factory()->create([
            'name' => 'Collaborative Desktop Publishing',
            'type' => 'group',
        ]);
        $contest = Contest::factory()->for($category, 'category')->create([
            'level' => 'Elementary',
            'status' => 'published',
        ]);
        $division = Division::factory()->create(['code' => 'ADN']);
        $team = Contestant::factory()->for($division)->for($contest)->create([
            'full_name' => 'AGUSAN DEL NORTE GROUP ENTRY',
            'school' => 'School One',
            'school_paper_name' => 'The Campus Voice',
        ]);
        TeamMember::create([
            'contestant_id' => $team->id,
            'name' => 'Learner One',
            'gender' => 'Female',
            'school' => 'School One',
            'role' => 'Designer',
        ]);
        TeamMember::create([
            'contestant_id' => $team->id,
            'name' => 'Learner Two',
            'gender' => 'Male',
            'school' => 'School Two',
            'role' => 'Writer',
        ]);
        FinalResult::create([
            'contest_id' => $contest->id,
            'contestant_id' => $team->id,
            'rank_sum' => 6,
            'final_rank' => 1,
            'is_disqualified' => false,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.reports.index'))
            ->assertViewHas('schoolReport', function (array $report): bool {
                $schools = collect($report['schools'])->keyBy('school');
                $performance = collect($report['performance'])->keyBy('school');

                $this->assertSame(1, $schools['School One']['entry_count']);
                $this->assertSame(1, $schools['School Two']['entry_count']);
                $this->assertSame(['The Campus Voice'], $schools['School Two']['school_papers']);
                $this->assertSame(1, $performance['School One']['first_places']);
                $this->assertSame(1, $performance['School Two']['first_places']);

                return true;
            });
    }

    public function test_id_card_print_views_include_qr_cards(): void
    {
        foreach (['super_admin', 'delegation_official', 'proctor'] as $role) {
            Role::findOrCreate($role, 'web');
        }

        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $category = ContestCategory::factory()->create([
            'name' => 'News Writing',
            'type' => 'individual',
        ]);
        $contest = Contest::factory()->for($category, 'category')->create();
        $division = Division::factory()->create(['code' => 'ADN']);
        Contestant::factory()->for($division)->for($contest)->create([
            'registration_id' => 'NWEE-12345',
            'full_name' => 'LEARNER CONTESTANT',
            'coach' => 'Coach Example',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.reports.learner-coach-cards', $contest))
            ->assertOk()
            ->assertSee('Learner-Contestant')
            ->assertSee('Coach')
            ->assertSee('LEARNER CONTESTANT')
            ->assertSee('NWEE-12345')
            ->assertSee('data-qr-color="#2563eb"', false)
            ->assertSee('data-qr-color="#dc2626"', false);

        $this->actingAs($admin)
            ->get(route('admin.reports.id-cards', [
                'division_id' => $division->id,
                'contest_id' => $contest->id,
                'role' => 'learner_contestant',
            ]))
            ->assertOk()
            ->assertSee('Division')
            ->assertSee('Event')
            ->assertSee('Role')
            ->assertSee('LEARNER CONTESTANT')
            ->assertDontSee('Coach Example');

        $delegationOfficial = User::factory()->create(['name' => 'Delegation Official']);
        $delegationOfficial->assignRole('delegation_official');

        $this->actingAs($admin)
            ->get(route('admin.reports.official-cards'))
            ->assertOk()
            ->assertSee('Delegation Official')
            ->assertSee('Regional Schools Press Conference')
            ->assertSee('data-qr-color="#15803d"', false);
    }

    public function test_group_event_id_cards_are_generated_for_each_roster_member(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $category = ContestCategory::factory()->create([
            'name' => 'Collaborative Publishing',
            'type' => 'group',
        ]);
        $contest = Contest::factory()->for($category, 'category')->create();
        $division = Division::factory()->create(['code' => 'ADN']);
        $contestant = Contestant::factory()->for($division)->for($contest)->create([
            'registration_id' => 'GROUP-12345',
            'full_name' => 'TEAM PLACEHOLDER',
            'school' => 'Fallback School',
            'coach' => 'GROUP COACH',
        ]);
        $firstMember = TeamMember::factory()->for($contestant, 'contestant')->create([
            'name' => 'FIRST MEMBER',
            'role' => 'Editor',
            'school' => 'First Member School',
        ]);
        $secondMember = TeamMember::factory()->for($contestant, 'contestant')->create([
            'name' => 'SECOND MEMBER',
            'role' => 'Reporter',
            'school' => 'Second Member School',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.reports.id-cards', [
                'contest_id' => $contest->id,
                'role' => 'learner_contestant',
            ]))
            ->assertOk()
            ->assertViewHas('cards', function (array $cards) use ($firstMember, $secondMember): bool {
                $this->assertCount(2, $cards);
                $this->assertSame(['FIRST MEMBER', 'SECOND MEMBER'], array_column($cards, 'name'));
                $this->assertSame(['First Member School', 'Second Member School'], array_column($cards, 'secondary'));
                $this->assertStringContainsString('Editor', $cards[0]['detail']);
                $this->assertStringContainsString('Reporter', $cards[1]['detail']);
                $this->assertSame(
                    [$firstMember->id, $secondMember->id],
                    array_map(fn (array $card): int => json_decode($card['payload'], true)['team_member_id'], $cards)
                );

                return true;
            })
            ->assertDontSee('TEAM PLACEHOLDER');

        $this->get(route('admin.reports.learner-coach-cards', $contest))
            ->assertOk()
            ->assertSee('FIRST MEMBER')
            ->assertSee('SECOND MEMBER')
            ->assertDontSee('TEAM PLACEHOLDER');

        $this->get(route('admin.reports.id-cards', ['contest_id' => $contest->id]))
            ->assertOk()
            ->assertSee('data-qr-color="#2563eb"', false)
            ->assertSee('data-qr-color="#dc2626"', false);
    }

    public function test_each_coach_on_an_entry_gets_a_separate_id_card(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $category = ContestCategory::factory()->create([
            'name' => 'News Writing',
            'type' => 'individual',
        ]);
        $contest = Contest::factory()->for($category, 'category')->create();
        $contestant = Contestant::factory()->for(Division::factory())->for($contest)->create([
            'coach' => 'Coach One; Coach Two',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.reports.id-cards', [
                'contest_id' => $contest->id,
                'role' => 'coach',
            ]))
            ->assertOk()
            ->assertViewHas('cards', function (array $cards): bool {
                $this->assertCount(2, $cards);
                $this->assertSame(['Coach One', 'Coach Two'], array_column($cards, 'name'));
                $this->assertCount(2, array_unique(array_column($cards, 'identifier')));

                return true;
            });

        $this->get(route('admin.reports.learner-coach-cards', $contest))
            ->assertOk()
            ->assertSee('Coach One')
            ->assertSee('Coach Two')
            ->assertSee('data-qr-color="#dc2626"', false);
    }

    public function test_id_card_contest_category_filters_generated_cards(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $division = Division::factory()->create();
        $judge = Judge::factory()->create(['name' => 'Event Proctor']);

        foreach (['group' => 'Group Learner', 'school_paper' => 'Paper Learner'] as $type => $name) {
            $category = ContestCategory::factory()->create(['type' => $type]);
            $contest = Contest::factory()->for($category, 'category')->create();
            $contest->judges()->attach($judge, ['phase' => null]);
            Contestant::factory()->for($division)->for($contest)->create(['full_name' => $name]);
            $contests[$type] = $contest;
        }

        $this->actingAs($admin)
            ->get(route('admin.reports.id-cards', ['contest_type' => 'school_paper', 'role' => 'learner_contestant']))
            ->assertOk()
            ->assertSee('School Paper Contests')
            ->assertSee('Paper Learner')
            ->assertDontSee('Group Learner');

        $this->get(route('admin.reports.id-cards', ['contest_type' => 'group', 'role' => 'proctor']))
            ->assertOk()
            ->assertSee('data-qr-color="#15803d"', false)
            ->assertViewHas('cards', function (array $cards) use ($contests): bool {
                $this->assertCount(1, $cards);
                $this->assertStringContainsString($contests['group']->category->name, $cards[0]['detail']);

                return true;
            });
    }

    public function test_official_pdf_download_is_available(): void
    {
        Role::findOrCreate('super_admin', 'web');

        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        $category = ContestCategory::factory()->create([
            'name' => 'Feature Writing',
            'type' => 'individual',
        ]);
        $contest = Contest::factory()->for($category, 'category')->create();

        $this->actingAs($admin)
            ->get(route('admin.reports.contest.pdf', $contest))
            ->assertOk()
            ->assertHeader(
                'content-disposition',
                'attachment; filename=official-results-contest-'.$contest->id.'.pdf'
            );

        $this->assertDatabaseHas('print_logs', [
            'contest_id' => $contest->id,
            'user_id' => $admin->id,
            'account_name' => $admin->name,
            'document_type' => 'official_results',
            'contest_status' => $contest->status,
        ]);
    }

    public function test_schools_masterlist_shows_divisions_for_individual_and_group_members(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $alpha = Division::factory()->create(['name' => 'Alpha Division']);
        $zeta = Division::factory()->create(['name' => 'Zeta Division']);
        $individual = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'individual']),
            'category'
        )->create();
        $group = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'group']),
            'category'
        )->create();

        Contestant::factory()->for($individual)->for($zeta)->create(['school' => 'Shared School']);
        Contestant::factory()->for($individual)->for($alpha)->create(['school' => 'Shared School']);
        $team = Contestant::factory()->for($group)->for($alpha)->create(['school' => 'Shared School']);
        $team->teamMembers()->create([
            'name' => 'Group Member',
            'role' => 'Writer',
            'school' => 'Member School',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.reports.masterlists'))
            ->assertOk()
            ->assertSee('Division')
            ->assertSee('Alpha Division, Zeta Division')
            ->assertViewHas('masterlists', function (array $masterlists): bool {
                $schools = collect($masterlists['schools'])->keyBy('name');

                $this->assertSame(['Alpha Division', 'Zeta Division'], $schools['Shared School']['divisions']);
                $this->assertSame(['Alpha Division'], $schools['Member School']['divisions']);
                $this->assertSame(2, $schools['Shared School']['entry_count']);

                return true;
            });
    }

    public function test_masterlist_breakdowns_and_role_assignment_views_follow_existing_counts_and_filter(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $groupCategory = ContestCategory::factory()->create(['type' => 'group', 'name' => 'Broadcast']);
        $otherCategory = ContestCategory::factory()->create(['type' => 'group', 'name' => 'Publishing']);
        $individual = Contest::factory()->for(ContestCategory::factory()->create(['type' => 'individual', 'name' => 'Writing']), 'category')->create();
        $group = Contest::factory()->for($groupCategory, 'category')->create();
        $other = Contest::factory()->for($otherCategory, 'category')->create();
        Contestant::factory()->for($individual)->create(['school' => 'School A', 'full_name' => 'Individual Learner', 'coach' => 'Coach One']);
        $team = Contestant::factory()->for($group)->create(['school' => 'School A', 'full_name' => 'Team A', 'coach' => 'Coach One; Coach Two']);
        TeamMember::factory()->for($team, 'contestant')->create(['name' => 'Single Learner', 'school' => null, 'role' => 'Anchor']);
        TeamMember::factory()->for($team, 'contestant')->create(['name' => 'Multiple Learner', 'school' => 'School B', 'role' => 'Writer, Editor']);
        TeamMember::factory()->for($team, 'contestant')->create(['name' => 'Unassigned Learner', 'school' => 'School B', 'role' => '']);
        $otherTeam = Contestant::factory()->for($other)->create(['school' => 'School B', 'full_name' => 'Team B', 'coach' => 'Coach One']);
        TeamMember::factory()->for($otherTeam, 'contestant')->create(['name' => 'Other Learner', 'role' => 'Reporter, Editor']);
        Contestant::factory()->for($group)->create(['school' => 'School A', 'full_name' => 'Empty Team', 'coach' => 'Coach Two']);
        Contestant::factory()->for($individual)->create(['school' => 'School A', 'full_name' => 'NO ENTRY', 'coach' => 'Coach One']);
        AcademyTwg::create(['name' => 'TWG Member', 'designation' => 'Facilitator', 'school_office' => 'School A']);
        SchoolOfficeOption::create(['name' => 'Empty Office']);

        $response = $this->actingAs($admin)->get(route('admin.reports.masterlists', ['role_category_id' => $groupCategory->id]))
            ->assertOk()
            ->assertSee('Show participants / entries')
            ->assertSee('Show schools')
            ->assertSee('Single-role assignments')
            ->assertSee('Multi-role assignments')
            ->assertSee('TWG Member')
            ->assertSee('Multiple Learner');
        $lists = $response->viewData('masterlists');
        $schools = collect($lists['schools'])->keyBy('name');
        $this->assertSame(4, $schools['School A']['entry_count']);
        $this->assertEqualsCanonicalizing(['Individual Learner', 'Single Learner', 'Empty Team', 'TWG Member'], collect($schools['School A']['breakdown'])->pluck('name')->all());
        $this->assertSame(3, $schools['School B']['entry_count']);
        $this->assertSame([], $schools['Empty Office']['breakdown']);
        $coaches = collect($lists['coaches'])->keyBy('name');
        $this->assertSame(4, $coaches['Coach One']['entry_count']);
        $this->assertSame([
            ['name' => 'School A', 'entry_count' => 2],
            ['name' => 'School B', 'entry_count' => 2],
        ], $coaches['Coach One']['school_breakdown']);
        $this->assertSame(['Single Learner'], collect($lists['role_assignments']['single'])->pluck('name')->all());
        $this->assertSame(['Multiple Learner'], collect($lists['role_assignments']['multiple'])->pluck('name')->all());
        $this->assertSame(['Writer', 'Editor'], $lists['role_assignments']['multiple'][0]['roles']);
        $all = $this->get(route('admin.reports.masterlists'))->assertOk()->viewData('masterlists');
        $this->assertCount(2, $all['role_assignments']['multiple']);
    }

    public function test_admin_can_merge_schools_and_edit_masterlist_entries(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        $individualCategory = ContestCategory::factory()->create([
            'name' => 'News Writing',
            'type' => 'individual',
        ]);
        $individualContest = Contest::factory()->for($individualCategory, 'category')->create();
        $firstContestant = Contestant::factory()->for(Division::factory())->for($individualContest)->create([
            'full_name' => 'Learner One',
            'school' => 'North Hihg School',
            'school_paper_name' => 'The Voice',
            'coach' => 'Coach One',
        ]);
        Contestant::factory()->for(Division::factory())->for($individualContest)->create([
            'full_name' => 'Learner Two',
            'school' => 'North High School',
            'school_paper_name' => 'The Voice',
            'coach' => 'Coach One',
        ]);

        $groupCategory = ContestCategory::factory()->create([
            'name' => 'Collaborative Publishing',
            'type' => 'group',
        ]);
        $groupContest = Contest::factory()->for($groupCategory, 'category')->create();
        $groupEntry = Contestant::factory()->for(Division::factory())->for($groupContest)->create([
            'full_name' => 'Publishing Team',
            'school' => 'North High School',
            'coach' => 'Coach One',
        ]);
        TeamMember::create([
            'contestant_id' => $groupEntry->id,
            'name' => 'Learner One',
            'role' => 'Editor, Writer',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.reports.masterlists'))
            ->assertOk()
            ->assertSee('Editable Masterlists')
            ->assertSee('North Hihg School')
            ->assertSee('Learner One')
            ->assertSee('Coach One')
            ->assertSee('Group event roles / tasks')
            ->assertSee('schools[]');

        $this->actingAs($admin)
            ->patch(route('admin.reports.masterlists.schools.merge'), [
                'schools' => ['North Hihg School', 'North High School'],
                'canonical_name' => 'North High School',
            ])
            ->assertRedirect(route('admin.reports.masterlists'));

        $this->assertSame(
            3,
            Contestant::query()->where('school', 'North High School')->count()
        );
        $this->assertDatabaseMissing('contestants', ['school' => 'North Hihg School']);

        $this->actingAs($admin)
            ->patch(route('admin.reports.masterlists.update', 'school-paper'), [
                'school' => 'North High School',
                'old_name' => 'The Voice',
                'new_name' => 'The Campus Voice',
            ])
            ->assertRedirect(route('admin.reports.masterlists'));

        $this->actingAs($admin)
            ->patch(route('admin.reports.masterlists.update', 'learner'), [
                'old_name' => 'Learner One',
                'new_name' => 'Learner Updated',
            ])
            ->assertRedirect(route('admin.reports.masterlists'));

        $this->actingAs($admin)
            ->patch(route('admin.reports.masterlists.update', 'coach'), [
                'old_name' => 'Coach One',
                'new_name' => 'Coach Updated',
            ])
            ->assertRedirect(route('admin.reports.masterlists'));

        $this->actingAs($admin)
            ->patch(route('admin.reports.masterlists.update', 'role'), [
                'old_name' => 'Editor',
                'new_name' => 'Content Editor',
            ])
            ->assertRedirect(route('admin.reports.masterlists'));

        $this->assertDatabaseHas('contestants', [
            'id' => $firstContestant->id,
            'school_paper_name' => 'The Campus Voice',
            'full_name' => 'LEARNER UPDATED',
            'coach' => 'Coach Updated',
        ]);
        $this->assertDatabaseHas('team_members', [
            'contestant_id' => $groupEntry->id,
            'name' => 'LEARNER UPDATED',
            'role' => 'Content Editor, Writer',
        ]);
        $this->assertDatabaseHas('contestants', [
            'id' => $groupEntry->id,
            'coach' => 'Coach Updated',
        ]);
    }

    public function test_role_masterlist_category_filter_and_global_rename_and_merge(): void
    {
        Role::findOrCreate('super_admin', 'web');
        Role::findOrCreate('judge', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $judge = User::factory()->create();
        $judge->assignRole('judge');
        $broadcast = ContestCategory::factory()->create(['type' => 'group', 'name' => 'Radio Script Writing & Broadcasting']);
        $publishing = ContestCategory::factory()->create(['type' => 'group', 'name' => 'Online Publishing']);
        $individual = ContestCategory::factory()->create(['type' => 'individual', 'name' => 'News Writing']);
        $broadcastContest = Contest::factory()->for($broadcast, 'category')->create();
        $publishingContest = Contest::factory()->for($publishing, 'category')->create();
        $broadcastTeam = Contestant::factory()->for($broadcastContest)->create();
        $publishingTeam = Contestant::factory()->for($publishingContest)->create();
        $first = TeamMember::factory()->for($broadcastTeam, 'contestant')->create(['role' => 'Anchor 1, Reporter, Writer']);
        $second = TeamMember::factory()->for($publishingTeam, 'contestant')->create(['role' => 'anchor 1, Reporter, Editor']);
        $url = route('admin.reports.masterlists', ['role_category_id' => $broadcast->id]);
        $response = $this->actingAs($admin)->get($url)->assertOk()
            ->assertSee('Filter roles by category')->assertSee('Merge selected roles')->assertSee('all group categories');
        $this->assertSame(['Anchor 1', 'Reporter', 'Writer'], collect($response->viewData('masterlists')['roles'])->pluck('name')->all());
        $response = $this->get(route('admin.reports.masterlists', ['role_category_id' => $publishing->id]))->assertOk();
        $this->assertSame(['anchor 1', 'Editor', 'Reporter'], collect($response->viewData('masterlists')['roles'])->pluck('name')->all());
        $this->get(route('admin.reports.masterlists', ['role_category_id' => $individual->id]))->assertSessionHasErrors('role_category_id');

        $rename = route('admin.reports.masterlists.update', 'role');
        $data = ['old_name' => 'Anchor 1', 'new_name' => 'Main Anchor', 'role_category_id' => $broadcast->id];
        $this->actingAs($judge)->patch($rename, $data)->assertForbidden();
        $this->actingAs($admin)->patch($rename, $data)
            ->assertRedirect($url.'#group-roles')->assertSessionHasNoErrors();
        $this->assertSame('Main Anchor, Reporter, Writer', $first->fresh()->role);
        $this->assertSame('Main Anchor, Reporter, Editor', $second->fresh()->role);

        $third = TeamMember::factory()->for($broadcastTeam, 'contestant')->create(['role' => 'Writer, News Writer, Writer Assistant']);
        $merge = route('admin.reports.masterlists.roles.merge');
        $payload = ['roles' => ['Reporter', 'Writer'], 'canonical_name' => 'News Writer', 'role_category_id' => $broadcast->id];
        $this->actingAs($judge)->patch($merge, $payload)->assertForbidden();
        $this->actingAs($admin)->patch($merge, $payload)->assertRedirect($url.'#group-roles')->assertSessionHasNoErrors();
        $this->assertSame('Main Anchor, News Writer', $first->fresh()->role);
        $this->assertSame('Main Anchor, News Writer, Editor', $second->fresh()->role);
        $this->assertSame('News Writer, Writer Assistant', $third->fresh()->role);
        $this->assertDatabaseHas('audit_logs', ['action' => 'merged_role_masterlist_entries', 'model_id' => 'News Writer']);
        $this->get($url)->assertViewHas('masterlists', fn (array $lists): bool => collect($lists['roles'])->pluck('name')->all() === ['Main Anchor', 'News Writer', 'Writer Assistant']);
    }

    public function test_role_merge_validates_tokens_and_rolls_back_when_a_role_list_is_too_long(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $contest = Contest::factory()->for(ContestCategory::factory()->create(['type' => 'group']), 'category')->create();
        $team = Contestant::factory()->for($contest)->create();
        $first = TeamMember::factory()->for($team, 'contestant')->create(['role' => 'Writer, Editor']);
        $long = TeamMember::factory()->for($team, 'contestant')->create(['role' => 'Writer, '.str_repeat('X', 247)]);
        $url = route('admin.reports.masterlists.roles.merge');
        $this->actingAs($admin)->patch($url, ['roles' => ['Writer', 'Missing'], 'canonical_name' => 'Author'])
            ->assertSessionHasErrors('roles');
        $this->patch($url, ['roles' => ['Writer', 'Editor'], 'canonical_name' => 'Author, Editor'])
            ->assertSessionHasErrors('canonical_name');
        $this->patch($url, ['roles' => ['Writer', 'Editor'], 'canonical_name' => 'Longer Author'])
            ->assertSessionHasErrors('canonical_name');
        $this->assertSame('Writer, Editor', $first->fresh()->role);
        $this->assertSame('Writer, '.str_repeat('X', 247), $long->fresh()->role);
        $this->patch(route('admin.reports.masterlists.update', 'role'), ['old_name' => 'Writer', 'new_name' => 'Longer Author'])
            ->assertSessionHasErrors('new_name');
        $this->assertSame('Writer, Editor', $first->fresh()->role);
    }

    public function test_masterlist_school_merge_updates_group_member_schools(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $contest = Contest::factory()->for(ContestCategory::factory()->create(['type' => 'group']), 'category')->create();
        $team = Contestant::factory()->for($contest)->create(['school' => 'Team School']);
        $first = TeamMember::factory()->for($team, 'contestant')->create(['school' => 'Member School A']);
        $second = TeamMember::factory()->for($team, 'contestant')->create(['school' => 'Member School B']);

        $this->actingAs($admin)->patch(route('admin.reports.masterlists.schools.merge'), [
            'schools' => ['Member School A', 'Member School B'], 'canonical_name' => 'Unified School',
        ])->assertSessionHasNoErrors();

        $this->assertSame('Unified School', $first->fresh()->school);
        $this->assertSame('Unified School', $second->fresh()->school);
        $this->assertSame('Team School', $team->fresh()->school);
        $this->get(route('admin.reports.masterlists'))
            ->assertOk()->assertDontSee('Member School A')->assertDontSee('Member School B')->assertSee('Unified School');
    }

    public function test_masterlist_school_rename_updates_group_member_schools(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $contest = Contest::factory()->for(ContestCategory::factory()->create(['type' => 'group']), 'category')->create();
        $team = Contestant::factory()->for($contest)->create(['school' => 'Team School']);
        $member = TeamMember::factory()->for($team, 'contestant')->create(['school' => 'Old Member School']);
        $otherTeam = Contestant::factory()->for($contest)->create(['school' => 'Old Member School']);
        $explicitMember = TeamMember::factory()->for($otherTeam, 'contestant')->create(['school' => 'Old Member School']);
        $fallbackMember = TeamMember::factory()->for($otherTeam, 'contestant')->create(['school' => null]);

        $this->actingAs($admin)->patch(route('admin.reports.masterlists.update', 'school'), [
            'old_name' => 'Old Member School', 'new_name' => 'New Member School',
        ])->assertSessionHasNoErrors();

        $this->assertSame('New Member School', $member->fresh()->school);
        $this->assertSame('Team School', $team->fresh()->school);
        $this->assertSame('New Member School', $otherTeam->fresh()->school);
        $this->assertSame('New Member School', $explicitMember->fresh()->school);
        $this->assertNull($fallbackMember->fresh()->school);
        $this->get(route('admin.reports.masterlists'))->assertOk()
            ->assertDontSee('Old Member School')->assertSee('New Member School');
    }

    public function test_masterlist_name_matching_uses_database_case_normalization(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $contest = Contest::factory()->for(ContestCategory::factory()->create(['type' => 'individual']), 'category')->create();
        $first = Contestant::factory()->for($contest)->create([
            'school' => 'ESPAÑA SCHOOL', 'full_name' => 'PEÑA', 'coach' => 'SEÑOR',
        ]);
        $second = Contestant::factory()->for($contest)->create(['school' => 'OTHER SCHOOL']);
        $pdo = DB::connection()->getPdo();
        $pdo->sqliteCreateFunction('lower', 'mb_strtolower', 1);

        try {
            $this->actingAs($admin)->patch(route('admin.reports.masterlists.schools.merge'), [
                'schools' => ['ESPAÑA SCHOOL', 'OTHER SCHOOL'], 'canonical_name' => 'MERGED SCHOOL',
            ])->assertSessionHasNoErrors();
            $this->patch(route('admin.reports.masterlists.update', 'learner'), [
                'old_name' => 'PEÑA', 'new_name' => 'RENAMED LEARNER',
            ])->assertSessionHasNoErrors();
            $this->patch(route('admin.reports.masterlists.update', 'coach'), [
                'old_name' => 'SEÑOR', 'new_name' => 'RENAMED COACH',
            ])->assertSessionHasNoErrors();
        } finally {
            $pdo->sqliteCreateFunction('lower', 'strtolower', 1);
        }

        $this->assertSame('MERGED SCHOOL', $first->fresh()->school);
        $this->assertSame('MERGED SCHOOL', $second->fresh()->school);
        $this->assertSame('RENAMED LEARNER', $first->fresh()->full_name);
        $this->assertSame('RENAMED COACH', $first->fresh()->coach);
    }

    public function test_masterlist_school_paper_rename_matches_group_member_school(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $contest = Contest::factory()->for(ContestCategory::factory()->create(['type' => 'group']), 'category')->create();
        $team = Contestant::factory()->for($contest)->create([
            'school' => 'Team School', 'school_paper_name' => 'Old Paper',
        ]);
        TeamMember::factory()->for($team, 'contestant')->create(['school' => 'Member School']);
        $other = Contestant::factory()->for($contest)->create([
            'school' => 'Unrelated School', 'school_paper_name' => 'Old Paper',
        ]);

        $this->actingAs($admin)->get(route('admin.reports.masterlists'))->assertOk()
            ->assertViewHas('masterlists', fn (array $lists): bool => collect($lists['school_papers'])
                ->contains(fn (array $paper): bool => $paper['school'] === 'Member School' && $paper['name'] === 'Old Paper'));
        $this->patch(route('admin.reports.masterlists.update', 'school-paper'), [
            'school' => 'Member School', 'old_name' => 'Old Paper', 'new_name' => 'New Paper',
        ])->assertSessionHasNoErrors();
        $this->assertSame('New Paper', $team->fresh()->school_paper_name);
        $this->assertSame('Old Paper', $other->fresh()->school_paper_name);
    }

    public function test_qualifier_reports_automatically_include_rank_one_and_broadcast_special_award_learners(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $division = Division::factory()->create(['code' => 'ADN']);

        $individual = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'individual', 'name' => 'News Writing']),
            'category'
        )->create();
        $individualWinner = Contestant::factory()->for($division)->for($individual)->create(['full_name' => 'AUTO INDIVIDUAL WINNER']);
        FinalResult::create([
            'contest_id' => $individual->id, 'contestant_id' => $individualWinner->id,
            'rank_sum' => 3, 'final_rank' => 1, 'is_disqualified' => false,
        ]);

        $publishingWinners = [];
        foreach (['Collaborative Desktop Publishing', 'Online Publishing'] as $name) {
            $contest = Contest::factory()->for(
                ContestCategory::factory()->create(['type' => 'group', 'name' => $name]),
                'category'
            )->create();
            $team = Contestant::factory()->for($division)->for($contest)->create(['full_name' => $name.' WINNING TEAM']);
            $member = TeamMember::factory()->for($team, 'contestant')->create(['name' => $name.' WINNING MEMBER']);
            FinalResult::create([
                'contest_id' => $contest->id, 'contestant_id' => $team->id,
                'rank_sum' => 1, 'final_rank' => 1, 'is_disqualified' => false,
            ]);
            $publishingWinners[] = [$team, $member];
        }

        $radio = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'group', 'name' => 'Radio Script Writing & Broadcasting']),
            'category'
        )->create();
        $criteria = [];
        foreach ([
            'Anchor' => 20,
            'News Presenter' => 10,
            'Technical Application' => 10,
            'Infomercial' => 10,
        ] as $name => $maximum) {
            $criteria[$name] = Criterion::create([
                'contest_id' => $radio->id, 'name' => $name, 'group_name' => 'General',
                'weight_percent' => $maximum, 'max_points' => $maximum, 'sort' => count($criteria) + 1,
            ]);
        }
        $judge = Judge::factory()->create();
        $radio->judges()->attach($judge->id, ['phase' => null]);
        $sheet = JudgeScoreSheet::create(['contest_id' => $radio->id, 'judge_id' => $judge->id, 'status' => 'submitted']);
        $teams = [];
        foreach ([
            ['Radio Presenter Team', 18, [9.9, 9.8, 9.7, 9.6], 8, 8, 2],
            ['Radio Anchor Team', 20, [], 7, 7, 3],
            ['Radio Special Award Team', 10, [], 10, 10, 4],
        ] as [$teamName, $anchorScore, $presenterScores, $technicalScore, $infomercialScore, $rank]) {
            $team = Contestant::factory()->for($division)->for($radio)->create(['full_name' => $teamName]);
            $teams[] = $team;
            if ($presenterScores !== []) {
                for ($position = 1; $position <= 2; $position++) {
                    $member = TeamMember::factory()->for($team, 'contestant')->create([
                        'name' => "{$teamName} Anchor {$position}", 'role' => "Anchor {$position}",
                    ]);
                    JudgeScoreComponent::create([
                        'judge_score_sheet_id' => $sheet->id, 'contestant_id' => $team->id,
                        'criterion_id' => $criteria['Anchor']->id, 'position' => $position,
                        'raw_score' => $position === 1 ? $anchorScore : $anchorScore - 1,
                    ]);
                }
                foreach ($presenterScores as $index => $score) {
                    $position = $index + 1;
                    TeamMember::factory()->for($team, 'contestant')->create([
                        'name' => "{$teamName} Presenter {$position}", 'role' => "News Presenter {$position}",
                    ]);
                    JudgeScoreComponent::create([
                        'judge_score_sheet_id' => $sheet->id, 'contestant_id' => $team->id,
                        'criterion_id' => $criteria['News Presenter']->id, 'position' => $position, 'raw_score' => $score,
                    ]);
                }
            } else {
                TeamMember::factory()->for($team, 'contestant')->create([
                    'name' => "{$teamName} Anchor", 'role' => 'Anchor 1',
                ]);
                JudgeScoreComponent::create([
                    'judge_score_sheet_id' => $sheet->id, 'contestant_id' => $team->id,
                    'criterion_id' => $criteria['Anchor']->id, 'position' => 1, 'raw_score' => $anchorScore,
                ]);
                JudgeScoreComponent::create([
                    'judge_score_sheet_id' => $sheet->id, 'contestant_id' => $team->id,
                    'criterion_id' => $criteria['Anchor']->id, 'position' => 2, 'raw_score' => $anchorScore,
                ]);
            }

            if ($teamName === 'Radio Special Award Team') {
                TeamMember::factory()->for($team, 'contestant')->create([
                    'name' => "{$teamName} Technical Director", 'role' => 'Technical Director',
                ]);
            }
            foreach ([
                'Anchor' => $anchorScore,
                'News Presenter' => array_sum($presenterScores) / max(count($presenterScores), 1),
                'Technical Application' => $technicalScore,
                'Infomercial' => $infomercialScore,
            ] as $criterionName => $score) {
                Score::create([
                    'contest_id' => $radio->id, 'contestant_id' => $team->id, 'judge_id' => $judge->id,
                    'criterion_id' => $criteria[$criterionName]->id, 'raw_score' => $score,
                ]);
            }
            FinalResult::create([
                'contest_id' => $radio->id, 'contestant_id' => $team->id,
                'rank_sum' => $rank, 'final_rank' => $rank, 'is_disqualified' => false,
            ]);
        }

        $response = $this->actingAs($admin)->get(route('admin.reports.top-five'))->assertOk()
            ->assertSee('AUTO INDIVIDUAL WINNER')
            ->assertSee('Collaborative Desktop Publishing WINNING MEMBER')
            ->assertSee('Online Publishing WINNING MEMBER')
            ->assertSee('Radio Presenter Team Presenter 1')
            ->assertSee('Radio Presenter Team Presenter 4')
            ->assertSee('Radio Anchor Team Anchor')
            ->assertSee('Radio Special Award Team Technical Director');
        $this->assertSame(
            [
                'Radio Anchor Team Anchor',
                'Radio Presenter Team Presenter 1',
                'Radio Presenter Team Presenter 2',
                'Radio Presenter Team Presenter 3',
                'Radio Presenter Team Presenter 4',
                'Radio Special Award Team Anchor',
                'Radio Special Award Team Technical Director',
            ],
            collect($response->viewData('automaticQualifiers'))
                ->where('contest.id', $radio->id)
                ->pluck('learner.name')->sort()->values()->all()
        );
        $this->actingAs($admin)->get(route('admin.reports.cliniquing'))->assertOk()
            ->assertSee('AUTO INDIVIDUAL WINNER')
            ->assertSee('Collaborative Desktop Publishing WINNING MEMBER')
            ->assertSee('Online Publishing WINNING MEMBER')
            ->assertSee('Radio Presenter Team Presenter 1')
            ->assertSee('Radio Presenter Team Presenter 4')
            ->assertSee('Radio Anchor Team Anchor')
            ->assertSee('Radio Special Award Team Technical Director')
            ->assertDontSee('is_national_qualifier">No');
    }
}
