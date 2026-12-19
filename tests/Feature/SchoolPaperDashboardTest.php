<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Contestant;
use App\Models\ContestCategory;
use App\Models\Division;
use App\Models\FinalResult;
use App\Models\SchoolPaper;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SchoolPaperDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_school_paper_filters_keep_overall_division_and_publication_ranks(): void
    {
        Role::findOrCreate('tabulator', 'web');
        $user = User::factory()->create();
        $user->assignRole('tabulator');
        $category = ContestCategory::factory()->create(['type' => 'school_paper', 'name' => 'News']);
        $firstContest = Contest::factory()->for($category, 'category')->create(['level' => 'Elementary', 'language' => 'English']);
        $secondContest = Contest::factory()->for($category, 'category')->create(['level' => 'Secondary', 'language' => 'Filipino']);
        $first = Division::factory()->create(['code' => 'AAA']);
        $second = Division::factory()->create(['code' => 'BBB']);
        foreach ([$firstContest, $secondContest] as $contest) {
            foreach ([[$first, 1, 'First Paper'], [$second, 2, 'Second Paper']] as [$division, $rank, $paper]) {
                $entry = Contestant::factory()->for($contest)->for($division)->create(['school_paper_name' => $paper]);
                FinalResult::create(['contest_id' => $contest->id, 'contestant_id' => $entry->id, 'rank_sum' => $rank, 'final_rank' => $rank]);
            }
        }
        $filters = ['contest_id' => $firstContest->id, 'level' => 'Elementary', 'language' => 'English', 'division_id' => $second->id];
        $response = $this->actingAs($user)->get(route('dashboard.school-papers', $filters))->assertOk()->assertSee('Apply filters');
        $this->assertSame([$firstContest->id], $response->viewData('contests')->modelKeys());
        $this->assertSame(2, $response->viewData('standings')['overall'][0]['standing_rank']);
        $this->assertSame('Second Paper', $response->viewData('paperStandings')['overall'][0]['paper_name']);
        $this->assertSame(2, $response->viewData('paperStandings')['overall'][0]['standing_rank']);
        $this->assertSame(1, $response->viewData('paperStandings')['overall'][0]['top_five_count']);
        $report = $this->get(route('dashboard.school-papers.report', $filters))->assertOk()->assertSee('Division: BBB');
        $this->assertSame($response->viewData('paperStandings'), $report->viewData('paperStandings'));
        $this->get(route('dashboard.school-papers', ['level' => 'Secondary', 'language' => 'Filipino']))
            ->assertOk()->assertViewHas('contests', fn ($list): bool => $list->modelKeys() === [$secondContest->id]);
    }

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
            ->assertSee(route('dashboard.school-papers.report'))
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

    public function test_dashboard_ranks_publications_in_all_seven_lenses(): void
    {
        Role::findOrCreate('RTWG_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('RTWG_admin');
        $category = ContestCategory::factory()->create(['type' => 'school_paper', 'name' => 'News']);
        $division = Division::factory()->create(['code' => 'ADN']);
        $paper = SchoolPaper::create([
            'name' => 'The Beacon', 'name_key' => SchoolPaper::nameKey('The Beacon'), 'blind_code' => 'BEACON-CODE',
        ]);
        $contests = [];
        foreach ([
            ['Elementary', 'English'],
            ['Elementary', 'Filipino'],
            ['Secondary', 'English'],
            ['Secondary', 'Filipino'],
        ] as [$level, $language]) {
            $contest = Contest::factory()->for($category, 'category')->create([
                'level' => $level, 'language' => $language,
                'status' => $level === 'Secondary' && $language === 'Filipino' ? 'ongoing' : 'published',
            ]);
            $contests[$level.'-'.$language] = $contest;
            $entry = Contestant::factory()->for($contest)->for($division)->create([
                'school_paper_id' => $paper->id, 'school_paper_name' => 'The Beacon',
                'pen_name' => $paper->blind_code,
            ]);
            FinalResult::create([
                'contest_id' => $contest->id, 'contestant_id' => $entry->id, 'rank_sum' => 80, 'final_rank' => 2,
            ]);
        }
        foreach (['Elementary-English', 'Secondary-Filipino'] as $index => $key) {
            $entry = Contestant::factory()->for($contests[$key])->for($division)->create([
                'school_paper_name' => $index === 0 ? 'Campus Gazette' : 'campus gazette',
            ]);
            FinalResult::create([
                'contest_id' => $contests[$key]->id, 'contestant_id' => $entry->id, 'rank_sum' => 90, 'final_rank' => 1,
            ]);
        }
        $missing = Contestant::factory()->for($contests['Elementary-English'])->for($division)->create([
            'school_paper_name' => null,
        ]);
        FinalResult::create([
            'contest_id' => $missing->contest_id, 'contestant_id' => $missing->id, 'rank_sum' => 85, 'final_rank' => 3,
        ]);

        $response = $this->actingAs($admin)->get(route('dashboard.school-papers'))
            ->assertOk()
            ->assertSee('Top 5 School Paper — Elementary')
            ->assertSee('Top 5 School Paper — Elementary English')
            ->assertSee('Top 5 School Paper — Elementary Filipino')
            ->assertSee('Top 5 School Paper — Secondary')
            ->assertSee('Top 5 School Paper — Secondary English')
            ->assertSee('Top 5 School Paper — Secondary Filipino')
            ->assertSee('Top 5 School Paper — Overall')
            ->assertSee('The Beacon')->assertSee('Campus Gazette')
            ->assertSee('1 ranked result(s) have no school-paper name');

        $standings = $response->viewData('paperStandings');
        $this->assertCount(7, $standings);
        $this->assertSame('The Beacon', $standings['overall'][0]['paper_name']);
        $this->assertSame(4, $standings['overall'][0]['top_five_count']);
        $this->assertSame(2, $standings['overall'][1]['top_five_count']);
        $this->assertSame('The Beacon', $standings['elementary_filipino'][0]['paper_name']);
        $this->assertSame('The Beacon', $standings['secondary_english'][0]['paper_name']);
        $this->assertSame('Campus Gazette', $standings['secondary_filipino'][0]['paper_name']);

        $report = $this->get(route('dashboard.school-papers.report'))
            ->assertOk()
            ->assertSee('Top Performing Divisions and School Papers')
            ->assertSee('Current standings include ranked results from unlocked contests and may change.')
            ->assertSee('Signing this report does not verify or lock contests.')
            ->assertSee('1 ranked result(s) have no school-paper name')
            ->assertSee('The Beacon')->assertSee('Campus Gazette')->assertSee('ADN')
            ->assertSee("Validator's signature", false)->assertSee("Validator's printed name", false)
            ->assertSee('Date:');
        $this->assertSame(7, substr_count($report->getContent(), 'class="report-section"'));
        foreach (['Elementary', 'Elementary English', 'Elementary Filipino', 'Secondary', 'Secondary English', 'Secondary Filipino', 'Overall'] as $label) {
            $report->assertSee('<h3>School Paper Standings — '.$label.'</h3>', false);
        }
        $report->assertSee($report->viewData('generatedAt')->format('M j, Y g:i A T'));
        $this->assertSame($response->viewData('standings'), $report->viewData('standings'));
        $this->assertSame($response->viewData('paperStandings'), $report->viewData('paperStandings'));
    }

    public function test_standings_report_requires_dashboard_access(): void
    {
        $url = route('dashboard.school-papers.report');
        $this->get($url)->assertRedirect(route('login'));

        Role::findOrCreate('judge', 'web');
        $judge = User::factory()->create();
        $judge->assignRole('judge');
        $this->actingAs($judge)->get($url)->assertForbidden();

        Role::findOrCreate('tabulator', 'web');
        $tabulator = User::factory()->create();
        $tabulator->assignRole('tabulator');
        $this->actingAs($tabulator)->get($url)
            ->assertOk()->assertSee('No ranked divisions for this category.')
            ->assertSee('No ranked school papers for this category.');
    }
}
