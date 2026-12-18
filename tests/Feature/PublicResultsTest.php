<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Contestant;
use App\Models\ContestCategory;
use App\Models\Division;
use App\Models\FinalResult;
use App\Models\StandingPublication;
use App\Models\TeamMember;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PublicResultsTest extends TestCase
{
    use RefreshDatabase;

    public function test_standings_tables_publish_separately_from_locked_results_and_revoke_on_unlock(): void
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
        $individual = ContestCategory::factory()->create(['type' => 'individual', 'name' => 'News Writing']);
        $group = ContestCategory::factory()->create(['type' => 'group', 'name' => 'Broadcasting']);
        $locked = Contest::factory()->for($individual, 'category')->create([
            'status' => 'locked', 'level' => 'Elementary', 'language' => 'English',
        ]);
        $ongoing = Contest::factory()->for($individual, 'category')->create([
            'status' => 'ongoing', 'level' => 'Elementary', 'language' => 'Filipino',
        ]);
        $groupContest = Contest::factory()->for($group, 'category')->create([
            'status' => 'locked', 'level' => 'Secondary', 'language' => 'Filipino',
        ]);
        foreach ([
            [$locked, 'LCK', 'Locked Division'],
            [$ongoing, 'ONG', 'Ongoing Division'],
            [$groupContest, 'GRP', 'Group Division'],
        ] as [$contest, $code, $name]) {
            $division = Division::factory()->create(['code' => $code, 'name' => $name]);
            $contestant = Contestant::factory()->for($division)->for($contest)->create();
            FinalResult::factory()->create([
                'contest_id' => $contest->id, 'contestant_id' => $contestant->id,
                'final_rank' => 1, 'is_disqualified' => false,
            ]);
        }
        $url = route('admin.standings.publication');
        $individualOverall = ['dashboard_type' => 'individual', 'lens' => 'overall', 'action' => 'publish', 'confirmed' => 1];
        $combinedEnglish = ['dashboard_type' => 'combined', 'lens' => 'elementary_english', 'action' => 'publish', 'confirmed' => 1];
        $groupSecondary = ['dashboard_type' => 'group', 'lens' => 'secondary', 'action' => 'publish', 'confirmed' => 1];
        $this->actingAs($tabulator)->post($url, $individualOverall)->assertForbidden();
        $this->actingAs($admin)->get(route('dashboards.individual'))->assertOk()
            ->assertSee('Publish to presenters')->assertSee('Ongoing Division');
        $this->post($url, [...$individualOverall, 'lens' => 'elementary_filipino'])->assertSessionHasErrors('standings');
        $this->post($url, [...$individualOverall, 'lens' => 'invalid'])->assertSessionHasErrors('lens');
        $this->post($url, $individualOverall)->assertSessionHasNoErrors();
        $this->post($url, $combinedEnglish)->assertSessionHasNoErrors();
        $this->post($url, $groupSecondary)->assertSessionHasNoErrors();
        $this->post($url, $individualOverall)->assertSessionHasErrors('standings');
        $this->assertDatabaseCount('standing_publications', 3);
        $individualEntries = StandingPublication::where('dashboard_type', 'individual')->where('lens', 'overall')->firstOrFail()->entries;
        $combinedEntries = StandingPublication::where('dashboard_type', 'combined')->where('lens', 'elementary_english')->firstOrFail()->entries;
        $this->assertCount(1, $individualEntries);
        $this->assertSame('LCK', $individualEntries[0]['division_code']);
        $this->assertSame(10.0, (float) $individualEntries[0]['total_points']);
        $this->assertCount(1, $combinedEntries);
        $this->assertSame('LCK', $combinedEntries[0]['division_code']);
        $this->assertSame(1, $combinedEntries[0]['top_five_count']);

        $this->actingAs($presenter)->get(route('public.results.index'))->assertOk()
            ->assertSee('Published Event Standings')->assertSee('Locked Division')->assertSee('Group Division')
            ->assertDontSee('Ongoing Division');
        $this->get(route('public.results.presentation'))->assertOk()
            ->assertSee('Locked Division')->assertSee('Group Division')->assertDontSee('Ongoing Division');
        auth()->logout();
        $this->get(route('public.results.index'))->assertDontSee('Locked Division');
        $this->actingAs($admin)->post($url, [...$combinedEnglish, 'action' => 'open'])->assertSessionHasNoErrors();
        auth()->logout();
        $this->get(route('public.results.index'))->assertSee('Locked Division')->assertDontSee('Group Division');
        $this->actingAs($admin)->post($url, [...$combinedEnglish, 'action' => 'close'])->assertSessionHasNoErrors();
        auth()->logout();
        $this->get(route('public.results.index'))->assertDontSee('Locked Division');

        $this->actingAs($admin)->post(route('admin.contest.status', $locked), ['action' => 'unlock', 'confirmed' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('standing_publications', ['dashboard_type' => 'individual', 'lens' => 'overall']);
        $this->assertDatabaseMissing('standing_publications', ['dashboard_type' => 'combined', 'lens' => 'elementary_english']);
        $this->assertDatabaseHas('standing_publications', ['dashboard_type' => 'group', 'lens' => 'secondary']);
        $this->actingAs($presenter)->get(route('public.results.index'))->assertDontSee('Locked Division')->assertSee('Group Division');
        $this->actingAs($admin)->post($url, [...$groupSecondary, 'action' => 'unpublish'])->assertSessionHasNoErrors();
        $this->actingAs($presenter)->get(route('public.results.presentation'))->assertDontSee('Group Division');
    }

    public function test_presentation_reveals_all_published_ranks_in_reverse_order_then_recap(): void
    {
        $this->actingAsPresenter();
        $category = ContestCategory::factory()->create(['name' => 'News Writing', 'type' => 'individual']);
        $contest = Contest::factory()->for($category, 'category')->create(['status' => 'published']);
        $draft = Contest::factory()->for($category, 'category')->create([
            'status' => 'draft',
            'level' => $contest->level,
            'language' => $contest->language === 'English' ? 'Filipino' : 'English',
        ]);
        $division = Division::factory()->create(['name' => 'Example Division', 'code' => 'EXA']);

        foreach ([
            [$contest, 'Winner One', 1, false],
            [$contest, 'Winner Two', 2, false],
            [$contest, 'Winner Three', 3, false],
            [$contest, 'Tied Third', 3, false],
            [$contest, 'Fourth Place', 4, false],
            [$contest, 'Eleventh Place', 11, false],
            [$contest, 'NO ENTRY', 12, false],
            [$contest, 'Disqualified', 1, true],
            [$draft, 'Unpublished Winner', 1, false],
        ] as [$event, $name, $rank, $disqualified]) {
            $entry = Contestant::factory()->for($division)->for($event)->create([
                'full_name' => $name,
                'school' => 'Example School',
                'coach' => 'Example Adviser',
                'school_head' => 'Example School Head',
                'school_paper_name' => 'Example Paper',
            ]);
            FinalResult::factory()->create([
                'contest_id' => $event->id,
                'contestant_id' => $entry->id,
                'final_rank' => $rank,
                'is_disqualified' => $disqualified,
            ]);
        }

        $response = $this->get(route('public.results.presentation'))
            ->assertOk()
            ->assertSee('Winner One')
            ->assertSee('Tied Third')
            ->assertSee('Example School')
            ->assertSee('Example Adviser')
            ->assertSee('Example School Head')
            ->assertSee('Example Paper')
            ->assertSee('Example Division')
            ->assertSee('Fourth Place')
            ->assertSee('Eleventh Place')
            ->assertDontSee('NO ENTRY')
            ->assertDontSee('Disqualified')
            ->assertDontSee('Unpublished Winner');

        $document = new DOMDocument;
        @$document->loadHTML($response->getContent());
        $slides = (new DOMXPath($document))->query('//section[contains(concat(" ", normalize-space(@class), " "), " slide ")]');
        $this->assertSame(6, $slides->length);
        $this->assertSame(['11', '4', '3', '2', '1', 'recap'], array_map(
            fn ($slide) => $slide->getAttribute('data-place'),
            iterator_to_array($slides)
        ));
        $this->assertFalse($slides->item(0)->hasAttribute('hidden'));
        $this->assertTrue($slides->item(2)->hasAttribute('hidden'));
        $this->assertStringContainsString('Tied Third', $slides->item(2)->textContent);
        $this->assertStringContainsString('Winner One', $slides->item(5)->textContent);
        foreach ($slides as $slide) {
            $this->assertStringContainsString('Contest Category', $slide->textContent);
            $this->assertStringContainsString('News Writing', $slide->textContent);
            $this->assertStringContainsString('Individual Contests', $slide->textContent);
        }
    }

    public function test_presentation_includes_group_members_and_handles_no_published_results(): void
    {
        $this->actingAsPresenter();
        $this->get(route('public.results.presentation'))
            ->assertOk()
            ->assertSee('No published ranked results are available yet.');

        $category = ContestCategory::factory()->create(['type' => 'group']);
        $contest = Contest::factory()->for($category, 'category')->create(['status' => 'published']);
        $entry = Contestant::factory()->for($contest)->create(['full_name' => 'Division Team']);
        TeamMember::factory()->for($entry, 'contestant')->create([
            'name' => 'Team Member',
            'school' => 'Member School',
        ]);
        FinalResult::factory()->create([
            'contest_id' => $contest->id,
            'contestant_id' => $entry->id,
            'final_rank' => 1,
        ]);

        $this->get(route('public.results.presentation'))
            ->assertOk()
            ->assertSee('Division Team')
            ->assertSee('Team Member')
            ->assertSee('Member School')
            ->assertSee('Group Contests');
    }

    public function test_presentation_excludes_school_paper_entries_without_a_saved_rank(): void
    {
        $this->actingAsPresenter();
        $category = ContestCategory::factory()->create(['type' => 'school_paper']);
        $contest = Contest::factory()->for($category, 'category')->create(['status' => 'published']);

        foreach ([['Saved Rank', 5], ['Unranked Paper', null]] as [$name, $rank]) {
            $entry = Contestant::factory()->for($contest)->create(['full_name' => $name]);
            FinalResult::factory()->create([
                'contest_id' => $contest->id,
                'contestant_id' => $entry->id,
                'rank_sum' => 80,
                'final_rank' => $rank,
            ]);
        }

        $this->get(route('public.results.presentation'))
            ->assertOk()
            ->assertSee('Saved Rank')
            ->assertSee('School Paper Contests')
            ->assertDontSee('Unranked Paper');
    }

    public function test_public_results_lists_only_published_contests(): void
    {
        $category = ContestCategory::factory()->create([
            'name' => 'News Writing',
            'type' => 'individual',
        ]);
        $published = Contest::factory()->for($category, 'category')->create([
            'level' => 'Elementary',
            'language' => 'English',
            'status' => 'published',
            'public_results_open' => true,
        ]);
        $draft = Contest::factory()->for($category, 'category')->create([
            'level' => 'Secondary',
            'language' => 'Filipino',
            'status' => 'draft',
        ]);

        $this->get(route('public.results.index'))
            ->assertOk()
            ->assertSee('Published Results')
            ->assertSee('School Paper Contests')
            ->assertSee('Individual Contests')
            ->assertSee('Group Contests')
            ->assertSee('News Writing')
            ->assertDontSee('Secondary');

        $this->get(route('public.results.show', $published))
            ->assertOk();

        $this->get(route('public.results.show', $draft))
            ->assertNotFound();
    }

    public function test_public_contest_page_shows_blind_winners_without_judge_scores(): void
    {
        $category = ContestCategory::factory()->create([
            'name' => 'News Writing',
            'type' => 'individual',
        ]);
        $contest = Contest::factory()->for($category, 'category')->create([
            'status' => 'published',
            'public_results_open' => true,
        ]);
        $division = Division::factory()->create([
            'code' => 'ADN',
            'name' => 'Agusan del Norte',
        ]);
        $contestant = Contestant::factory()->for($division)->for($contest)->create([
            'full_name' => 'Private Contestant',
            'pen_name' => 'ADN-001-E',
        ]);
        FinalResult::create([
            'contest_id' => $contest->id,
            'contestant_id' => $contestant->id,
            'rank_sum' => 6,
            'final_rank' => 1,
            'is_disqualified' => false,
        ]);

        $this->get(route('public.results.show', $contest))
            ->assertOk()
            ->assertSee('ADN-001-E')
            ->assertSee('ADN')
            ->assertDontSee('Private Contestant')
            ->assertDontSee('judge')
            ->assertDontSee('Judge');
    }

    public function test_public_access_is_per_contest_and_does_not_leak_private_standings(): void
    {
        $open = Contest::factory()->for(
            ContestCategory::factory()->create(['name' => 'Open Event', 'type' => 'individual']), 'category'
        )->create(['status' => 'published', 'public_results_open' => true]);
        $private = Contest::factory()->for(
            ContestCategory::factory()->create(['name' => 'Private Event', 'type' => 'individual']), 'category'
        )->create(['status' => 'published']);
        foreach ([[$open, 'OPEN', 'OPEN-CODE'], [$private, 'HIDE', 'PRIVATE-CODE']] as [$contest, $code, $blindCode]) {
            $division = Division::factory()->create(['code' => $code]);
            $entry = Contestant::factory()->for($contest)->for($division)->create(['pen_name' => $blindCode]);
            FinalResult::factory()->create([
                'contest_id' => $contest->id, 'contestant_id' => $entry->id, 'final_rank' => 1,
                'is_disqualified' => false,
            ]);
        }

        $response = $this->get(route('public.results.index'))
            ->assertOk()->assertSee('Open Event')->assertSee('OPEN')
            ->assertDontSee('Private Event')->assertDontSee('HIDE')
            ->assertDontSee('Winners presentation');
        $this->get('/')->assertOk()->assertDontSee('Winners presentation');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        $this->get(route('public.results.show', $private))->assertNotFound();
        $this->get(route('public.results.show', $open))->assertOk()->assertSee('OPEN-CODE');
        $this->get(route('public.results.presentation'))->assertRedirect(route('login'));

        Role::findOrCreate('judge', 'web');
        $judge = User::factory()->create();
        $judge->assignRole('judge');
        $this->actingAs($judge)->get(route('public.results.presentation'))->assertForbidden();
        $this->get(route('public.results.show', $private))->assertNotFound();

        $this->actingAsPresenter();
        $this->get(route('dashboard'))->assertOk()->assertSee('Winners Presentation');
        $this->get('/')->assertOk()->assertSee('Winners presentation');
        $this->get(route('public.results.index'))
            ->assertOk()->assertSee('Open Event')->assertSee('Private Event')
            ->assertSee('OPEN')->assertSee('HIDE')->assertSee('Presenter only');
        $this->get(route('public.results.show', $private))->assertOk()->assertSee('PRIVATE-CODE');
        $this->get(route('public.results.presentation'))->assertOk();
    }

    public function test_admin_controls_public_release_and_unpublishing_resets_it(): void
    {
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $presenter = User::factory()->create();
        $presenter->assignRole('presenter');
        $validator = User::factory()->create();
        $validator->assignRole('validator');
        $contest = Contest::factory()->create(['status' => 'locked', 'public_results_open' => true]);
        $url = route('admin.contest.public-results', $contest);
        $open = ['action' => 'open', 'confirmed' => 1];

        $this->post($url, $open)->assertRedirect(route('login'));
        $this->actingAs($presenter)->post($url, $open)->assertForbidden();
        $this->actingAs($validator)->post($url, $open)->assertForbidden();
        $this->actingAs($admin)->post($url, $open)->assertSessionHasErrors('contest');
        $this->post(route('admin.contest.status', $contest), ['action' => 'publish', 'confirmed' => 1])
            ->assertSessionHasNoErrors();
        $this->assertFalse($contest->fresh()->public_results_open);
        $this->get(route('public.results.show', $contest))->assertNotFound();
        $this->get(route('public.results.presentation'))->assertForbidden();
        $this->get(route('admin.tabulation.show', $contest))->assertOk()->assertSee('Open public results');
        $this->post($url, ['action' => 'open'])->assertSessionHasErrors('confirmed');
        $this->post($url, $open)->assertSessionHasNoErrors();
        $this->assertTrue($contest->fresh()->public_results_open);
        $this->get(route('public.results.show', $contest))->assertOk();
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'opened_public_results', 'model_id' => (string) $contest->id, 'user_id' => $admin->id,
        ]);
        $this->get(route('admin.tabulation.show', $contest))->assertSee('Close public results');
        $this->post($url, ['action' => 'close', 'confirmed' => 1])->assertSessionHasNoErrors();
        $this->assertFalse($contest->fresh()->public_results_open);
        $this->get(route('public.results.show', $contest))->assertNotFound();
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'closed_public_results', 'model_id' => (string) $contest->id, 'user_id' => $admin->id,
        ]);
        $this->post($url, $open)->assertSessionHasNoErrors();
        $this->post(route('admin.contest.status', $contest), ['action' => 'unlock', 'confirmed' => 1])
            ->assertSessionHasNoErrors();
        $this->assertFalse($contest->fresh()->public_results_open);
        $this->post(route('admin.contest.status', $contest), ['action' => 'publish', 'confirmed' => 1])
            ->assertSessionHasNoErrors();
        $this->assertFalse($contest->fresh()->public_results_open);
        $this->get(route('public.results.show', $contest))->assertNotFound();
    }

    public function test_presenter_role_is_available_for_admin_account_creation(): void
    {
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $this->actingAs($admin)->get(route('admin.settings.index'))->assertOk()->assertSee('presenter');
        $this->post(route('admin.settings.users.store'), [
            'name' => 'Presenter Team', 'email' => 'presenter@example.test',
            'password' => 'password123', 'password_confirmation' => 'password123', 'roles' => ['presenter'],
        ])->assertSessionHasNoErrors();
        $this->assertTrue(User::query()->where('email', 'presenter@example.test')->firstOrFail()->hasRole('presenter'));
    }

    public function test_existing_published_contests_start_closed_after_migration(): void
    {
        $migration = require database_path('migrations'.DIRECTORY_SEPARATOR.'2026_12_17_000005_add_public_results_access_to_contests.php');
        $migration->down();
        $contest = Contest::factory()->create(['status' => 'published']);
        $migration->up();

        $this->assertFalse($contest->fresh()->public_results_open);
        $this->get(route('public.results.show', $contest))->assertNotFound();
    }

    private function actingAsPresenter(): void
    {
        Role::findOrCreate('presenter', 'web');
        $presenter = User::factory()->create();
        $presenter->assignRole('presenter');
        $this->actingAs($presenter);
    }
}
