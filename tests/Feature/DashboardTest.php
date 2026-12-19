<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Contest;
use App\Models\Contestant;
use App\Models\ContestCategory;
use App\Models\ContestPhaseVerification;
use App\Models\Criterion;
use App\Models\Division;
use App\Models\FinalResult;
use App\Models\Judge;
use App\Models\JudgeScoreSheet;
use App\Models\PhaseResult;
use App\Models\Score;
use App\Models\User;
use App\Services\JudgeSheetProgressService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_interactive_layouts_include_section_navigation_but_print_reports_do_not(): void
    {
        foreach ([route('login'), route('public.results.index')] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('data-page-sections aria-label="Page sections"', false)
                ->assertSee('data-page-sections-content', false);
        }

        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('super_admin', 'web'));
        $this->actingAs($admin)->get(route('dashboard'))->assertOk()
            ->assertSee('data-page-sections aria-label="Page sections"', false)
            ->assertSee('data-page-sections-content', false);
        $this->get(route('admin.reports.top-five'))->assertOk()
            ->assertDontSee('data-page-sections', false);
    }

    public function test_individual_phase_standings_use_verified_active_results_and_preserve_filtered_ranks(): void
    {
        Role::findOrCreate('tabulator', 'web');
        $user = User::factory()->create();
        $user->assignRole('tabulator');
        AppSetting::create(['key' => 'placement_points', 'value' => ['first' => 12, 'second' => 8, 'third' => 6]]);
        $first = Division::factory()->create(['code' => 'AAA', 'name' => 'First Division']);
        $second = Division::factory()->create(['code' => 'BBB', 'name' => 'Second Division']);
        $third = Division::factory()->create(['code' => 'CCC', 'name' => 'Third Division']);
        $news = ContestCategory::factory()->create(['type' => 'individual', 'name' => 'News Writing']);
        $feature = ContestCategory::factory()->create(['type' => 'individual', 'name' => 'Feature Writing']);
        $mobile = ContestCategory::factory()->create(['type' => 'individual', 'name' => 'Mobile Journalism']);
        $contest = Contest::factory()->for($news, 'category')->create(['level' => 'Elementary', 'language' => 'English']);
        $other = Contest::factory()->for($feature, 'category')->create(['level' => 'Secondary', 'language' => 'Filipino', 'exclude_phase_three' => true]);
        $single = Contest::factory()->for($mobile, 'category')->create(['level' => 'Elementary', 'language' => 'English']);
        $a = Contestant::factory()->for($contest)->for($first)->create(['full_name' => 'Learner A']);
        $b = Contestant::factory()->for($contest)->for($second)->create(['full_name' => 'Learner B']);
        $c = Contestant::factory()->for($contest)->for($third)->create(['full_name' => 'Learner C']);
        $placeholder = Contestant::factory()->for($contest)->for($third)->create(['full_name' => 'NO ENTRY']);
        $disqualified = Contestant::factory()->for($other)->for($third)->create(['full_name' => 'Disqualified']);
        FinalResult::create(['contest_id' => $other->id, 'contestant_id' => $disqualified->id, 'is_disqualified' => true]);
        $otherA = Contestant::factory()->for($other)->for($first)->create();
        $singleB = Contestant::factory()->for($single)->for($second)->create();
        foreach ([
            [$contest, $a, 1, 1], [$contest, $b, 1, 2], [$contest, $c, 1, 2.5],
            [$contest, $placeholder, 1, 1], [$contest, $a, 2, 1], [$contest, $b, 3, 3],
            [$other, $otherA, 1, 3], [$other, $disqualified, 1, 1], [$other, $otherA, 3, 1], [$single, $singleB, 2, 1],
        ] as [$event, $entry, $phase, $rank]) {
            PhaseResult::create(['contest_id' => $event->id, 'contestant_id' => $entry->id, 'phase' => $phase, 'rank' => $rank, 'total_score' => 90]);
        }
        foreach ([[$contest, 1], [$contest, 3], [$other, 1], [$other, 3], [$single, 2]] as [$event, $phase]) {
            ContestPhaseVerification::create(['contest_id' => $event->id, 'phase' => $phase, 'verified_by' => $user->id, 'verified_at' => now()]);
        }

        $response = $this->actingAs($user)->get(route('dashboards.individual'))->assertOk()
            ->assertSee('Phase 1 Division Standings')->assertSee('Phase 2 Division Standings')
            ->assertSee('Phase 3 Division Standings')->assertSee('View breakdown of points')
            ->assertSee('role="tablist"', false)->assertSee('aria-controls="phase-panel-2"', false)
            ->assertSee('id="phase-panel-3" role="tabpanel"', false)
            ->assertSee('Feature Writing · Secondary / Filipino')->assertSee('12.00 points');
        $phases = $response->viewData('phaseStandings');
        $this->assertSame(['AAA', 'BBB', 'CCC'], array_column($phases[1], 'division_code'));
        $this->assertSame([18.0, 8.0, 0.0], array_column($phases[1], 'total_points'));
        $this->assertCount(2, $phases[1][0]['contest_breakdown']);
        $this->assertSame([], $phases[2]);
        $this->assertSame(['BBB'], array_column($phases[3], 'division_code'));
        $this->assertSame(6.0, $phases[3][0]['total_points']);
        $this->assertSame(0.0, $response->viewData('standings')[0]['total_points']);

        $filtered = $this->get(route('dashboards.individual', ['level' => 'Elementary', 'division_id' => $second->id]))->assertOk()
            ->viewData('phaseStandings');
        $this->assertSame(2, $filtered[1][0]['rank']);
        $this->assertSame(8.0, $filtered[1][0]['total_points']);
        $this->assertSame([], $filtered[2]);
        $this->get(route('dashboards.group'))->assertOk()->assertDontSee('Division Standings by Phase');
    }

    public function test_standings_filters_recalculate_contests_but_preserve_division_rank_in_dashboard_print_and_excel(): void
    {
        Role::findOrCreate('tabulator', 'web');
        $user = User::factory()->create();
        $user->assignRole('tabulator');
        $first = Division::factory()->create(['code' => 'AAA', 'name' => 'First Division']);
        $second = Division::factory()->create(['code' => 'BBB', 'name' => 'Second Division']);
        $individual = ContestCategory::factory()->create(['type' => 'individual', 'name' => 'News Writing']);
        $group = ContestCategory::factory()->create(['type' => 'group', 'name' => 'Group Event']);
        $contests = collect([
            Contest::factory()->for($individual, 'category')->create(['level' => 'Elementary', 'language' => 'English']),
            Contest::factory()->for($individual, 'category')->create(['level' => 'Secondary', 'language' => 'Filipino']),
            Contest::factory()->for($group, 'category')->create(['level' => 'Elementary', 'language' => 'English']),
        ]);
        foreach ($contests as $contest) {
            foreach ([[$first, 1], [$second, 2]] as [$division, $rank]) {
                $entry = Contestant::factory()->for($contest)->for($division)->create();
                FinalResult::create(['contest_id' => $contest->id, 'contestant_id' => $entry->id, 'rank_sum' => $rank, 'final_rank' => $rank]);
            }
        }
        $this->actingAs($user);
        foreach (['individual' => $contests[0], 'group' => $contests[2], 'combined' => $contests[0]] as $type => $contest) {
            $filters = ['contest_id' => $contest->id, 'level' => 'Elementary', 'language' => 'English', 'division_id' => $second->id];
            $response = $this->get(route('dashboards.'.$type, $filters))->assertOk()->assertSee('Apply filters');
            $this->assertSame([$contest->id], $response->viewData('contests')->modelKeys());
            $standings = $response->viewData('standings');
            $this->assertCount(1, $standings);
            $this->assertSame('BBB', $standings[0]['division_code']);
            $this->assertSame(2, $standings[0]['rank']);
            $this->assertSame(2, $response->viewData('topFiveStandings')['overall'][0]['standing_rank']);
            $report = $this->get(route('dashboards.standings.print', ['type' => $type, ...$filters]))->assertOk()
                ->assertSee('Division: BBB - Second Division')->assertSee('Level: Elementary');
            $this->assertSame($standings, $report->viewData('standings'));
            $download = $this->get(route('dashboards.standings.excel', ['type' => $type, ...$filters]))->assertOk();
            $path = $download->baseResponse->getFile()->getPathname();
            try {
                $workbook = IOFactory::load($path);
                $this->assertSame(2, $workbook->getSheetByName('Overall')->getCell('A2')->getValue());
                $this->assertSame('BBB', $workbook->getSheetByName('Overall')->getCell('B2')->getValue());
                $this->assertStringContainsString('Division: BBB', $workbook->getSheetByName('Summary')->getCell('B7')->getValue());
            } finally {
                unlink($path);
            }
        }
        $this->get(route('dashboards.individual', ['level' => 'Secondary', 'language' => 'Filipino']))
            ->assertOk()->assertViewHas('contests', fn ($list): bool => $list->modelKeys() === [$contests[1]->id]);
        $this->get(route('dashboards.combined', ['division_id' => 999999]))->assertSessionHasErrors('division_id');
    }

    public function test_event_dashboard_excel_exports_match_the_dashboard_and_require_access(): void
    {
        Role::findOrCreate('tabulator', 'web');
        Role::findOrCreate('presenter', 'web');
        $category = ContestCategory::factory()->create(['type' => 'individual', 'name' => '=Example']);
        $contest = Contest::factory()->for($category, 'category')->create([
            'level' => 'Elementary', 'language' => 'English', 'status' => 'locked',
        ]);
        $division = Division::factory()->create(['name' => 'Example Division']);
        $contestant = Contestant::factory()->for($contest)->for($division)->create();
        FinalResult::create([
            'contest_id' => $contest->id, 'contestant_id' => $contestant->id,
            'rank_sum' => 1, 'final_rank' => 1, 'is_disqualified' => false,
        ]);
        $presenter = User::factory()->create();
        $presenter->assignRole('presenter');
        $this->actingAs($presenter)->get(route('dashboards.standings.excel', 'individual'))->assertForbidden();

        $tabulator = User::factory()->create();
        $tabulator->assignRole('tabulator');
        $this->actingAs($tabulator)->get(route('dashboards.individual'))
            ->assertOk()->assertSee('Export dashboard to Excel');

        foreach (['individual', 'group', 'combined'] as $type) {
            $response = $this->get(route('dashboards.standings.excel', $type))->assertOk();
            $path = $response->baseResponse->getFile()->getPathname();
            try {
                $workbook = IOFactory::load($path);
                $this->assertSame(9, $workbook->getSheetCount());
                $this->assertSame($type === 'group' ? 0 : 1, $workbook->getSheetByName('Summary')->getCell('B2')->getValue());
                if ($type !== 'group') {
                    $this->assertSame('Example Division', $workbook->getSheetByName('Overall')->getCell('C2')->getValue());
                    $this->assertSame('Example Division', $workbook->getSheetByName('Elementary English')->getCell('C2')->getValue());
                    $cell = $workbook->getSheetByName('Category Events')->getCell('A2');
                    $this->assertSame('=Example', $cell->getValue());
                    $this->assertSame(DataType::TYPE_STRING, $cell->getDataType());
                } else {
                    $this->assertNull($workbook->getSheetByName('Overall')->getCell('C2')->getValue());
                }
            } finally {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
    }

    public function test_progress_charts_count_only_assigned_submitted_and_previously_validated_sheets(): void
    {
        Role::findOrCreate('judge', 'web');
        Role::findOrCreate('validator', 'web');
        Role::findOrCreate('super_admin', 'web');
        $category = ContestCategory::factory()->create(['type' => 'individual', 'name' => 'Progress Contest']);
        $contest = Contest::factory()->for($category, 'category')->create(['status' => 'ongoing']);
        $judges = collect(range(1, 5))->map(function (int $number): Judge {
            $user = User::factory()->create();
            $user->assignRole('judge');

            return Judge::create(['user_id' => $user->id, 'name' => "Judge {$number}"]);
        });
        foreach ($judges->take(4) as $judge) {
            $contest->judges()->attach($judge->id, ['phase' => 1]);
        }
        $contest->judges()->attach($judges[0]->id, ['phase' => 2]);
        $verifiedAt = now()->subMinutes(5);
        ContestPhaseVerification::create([
            'contest_id' => $contest->id,
            'phase' => 1,
            'verified_by' => User::factory()->create()->id,
            'verified_at' => $verifiedAt,
        ]);
        foreach ([
            [$judges[0], 1, 'submitted', now()->subMinutes(10)],
            [$judges[1], 1, 'submitted', now()->subMinute()],
            [$judges[2], 1, 'draft', null],
            [$judges[0], 2, 'submitted', now()->subMinute()],
            [$judges[4], 1, 'submitted', now()->subMinutes(10)],
        ] as [$judge, $phase, $status, $submittedAt]) {
            JudgeScoreSheet::create([
                'contest_id' => $contest->id,
                'judge_id' => $judge->id,
                'phase' => $phase,
                'status' => $status,
                'submitted_at' => $submittedAt,
            ]);
        }

        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $this->actingAs($admin)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Scored: 3/5 (60%)')
            ->assertSee('Validated: 1/5 (20%)')
            ->assertSee('conic-gradient(#16a34a 0% 20%, #2563eb 20% 60%', false)
            ->assertSee('1 validated, 2 awaiting validation, 2 not submitted')
            ->assertSee('Scored: 2/4 (50%)')
            ->assertSee('Validated: 1/4 (25%)')
            ->assertSee('No assigned sheets')
            ->assertViewHas('contests', fn (array $contests): bool => $contests[0]['sheet_progress']['phases'][2]['scored'] === 1);

        $validator = User::factory()->create();
        $validator->assignRole('validator');
        $this->actingAs($validator)->get(route('validator.index'))
            ->assertOk()
            ->assertSee('Scored: 3/5 (60%)')
            ->assertSee('Validated: 1/5 (20%)');

        $this->actingAs($judges[0]->user)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Scored: 2/2 (100%)')
            ->assertSee('Validated: 1/2 (50%)')
            ->assertDontSee('Scored: 3/5 (60%)');

        $contest->phaseVerifications()->where('phase', 1)->delete();
        JudgeScoreSheet::where('contest_id', $contest->id)->where('phase', 1)->update(['status' => 'draft']);
        $this->actingAs($validator)->get(route('validator.index'))
            ->assertSee('Scored: 1/5 (20%)')
            ->assertSee('Validated: 0/5 (0%)');
    }

    public function test_single_phase_validation_requires_a_confirmed_locked_contest(): void
    {
        $contest = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'group']),
            'category'
        )->create(['status' => 'ongoing', 'validator_confirmed_at' => now()]);
        $judge = Judge::create(['user_id' => User::factory()->create()->id, 'name' => 'Judge']);
        $contest->judges()->attach($judge->id);
        foreach (['Judge 2', 'Judge 3'] as $name) {
            $other = Judge::create(['user_id' => User::factory()->create()->id, 'name' => $name]);
            $contest->judges()->attach($other->id);
        }
        JudgeScoreSheet::create([
            'contest_id' => $contest->id,
            'judge_id' => $judge->id,
            'phase' => null,
            'status' => 'submitted',
            'submitted_at' => now()->subMinute(),
        ]);

        $service = app(JudgeSheetProgressService::class);
        $progress = $service->forContests(Contest::whereKey($contest->id)->get())[$contest->id];
        $this->assertSame(1, $progress['overall']['scored']);
        $this->assertSame(0, $progress['overall']['validated']);

        $contest->update(['status' => 'locked']);
        $progress = $service->forContests(Contest::whereKey($contest->id)->get())[$contest->id];
        $this->assertSame(1, $progress['phases'][0]['validated']);
        $this->assertSame(33.3, $progress['overall']['scored_percent']);
        $this->assertSame(33.3, $progress['overall']['validated_percent']);
    }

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
        JudgeScoreSheet::create([
            'contest_id' => $contest->id,
            'judge_id' => $judge->id,
            'phase' => 1,
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);
        FinalResult::create([
            'contest_id' => $contest->id,
            'contestant_id' => $contestant->id,
            'needs_committee_decision' => true,
        ]);

        return ['judge_user' => $judgeUser];
    }
}
