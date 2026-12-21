<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Contestant;
use App\Models\ContestCategory;
use App\Models\ContestPhaseVerification;
use App\Models\Division;
use App\Models\Judge;
use App\Models\PhaseCode;
use App\Models\PhaseResult;
use App\Models\User;
use App\Services\Tabulation\PhaseCodeGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ContestantRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_broadcast_registration_lists_are_also_simulation_sheets(): void
    {
        $admin = $this->admin();
        $broadcast = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'group', 'name' => 'Radio Script Writing & Broadcasting']), 'category'
        )->create();
        $publishing = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'group', 'name' => 'Online Publishing']), 'category'
        )->create();
        $television = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'group', 'name' => 'TV Script Writing & Broadcasting']), 'category'
        )->create();
        Contestant::factory()->for($broadcast)->create(['full_name' => 'BROADCAST TEAM']);

        $this->actingAs($admin)->get(route('admin.registrations.print', $broadcast))
            ->assertOk()->assertSee('Registration List / Simulation Sheet')->assertSee('Simulation Sequence #')->assertSee('BROADCAST TEAM');
        $this->get(route('admin.registrations.print-batch', ['contest_type' => 'group', 'phase' => 1, 'category_name' => 'Radio Script Writing & Broadcasting']))
            ->assertOk()->assertSee('Simulation Sequence #');
        $this->get(route('admin.registrations.print', $television))
            ->assertOk()->assertSee('Simulation Sequence #')->assertSee('colspan="11"', false);
        $this->get(route('admin.registrations.print', $publishing))
            ->assertOk()->assertDontSee('Simulation Sequence #');
    }

    public function test_team_member_coach_migration_preserves_coaches_for_each_contestant(): void
    {
        $migration = require database_path('migrations/2026_12_13_000002_move_team_member_coaches_to_contestants.php');
        $migration->down();

        $contest = $this->createContest('group');
        $division = Division::factory()->create();
        $first = Contestant::factory()->for($contest)->for($division)->create(['coach' => 'Coach One']);
        $second = Contestant::factory()->for($contest)->for($division)->create(['coach' => 'Coach Two']);
        DB::table('team_members')->insert([
            ['contestant_id' => $first->id, 'name' => 'Member One', 'role' => 'Anchor', 'coach' => 'Coach One; Coach Three'],
            ['contestant_id' => $second->id, 'name' => 'Member Two', 'role' => 'Reporter', 'coach' => 'Coach Four'],
        ]);

        $migration->up();

        $this->assertSame('Coach One; Coach Three', $first->fresh()->coach);
        $this->assertSame('Coach Two; Coach Four', $second->fresh()->coach);
        $this->assertFalse(Schema::hasColumn('team_members', 'coach'));
    }

    public function test_contest_type_filter_combines_with_search_and_paginates_filtered_contests(): void
    {
        $admin = $this->admin();
        $individual = ContestCategory::factory()->create(['type' => 'individual', 'name' => 'Broadcast Individual']);
        for ($index = 1; $index <= 21; $index++) {
            $group = ContestCategory::factory()->create(['type' => 'group', 'name' => 'Broadcast Group '.$index]);
            Contest::factory()->for($group, 'category')->create(['level' => 'Elementary']);
        }
        Contest::factory()->for($individual, 'category')->create(['level' => 'Elementary']);

        $this->actingAs($admin)
            ->get(route('admin.registrations.index', ['contest_type' => 'group', 'search' => 'Broadcast', 'sort' => 'level']))
            ->assertOk()
            ->assertViewHas('contests', function ($contests): bool {
                $this->assertSame(21, $contests->total());
                $this->assertSame(20, $contests->count());
                $this->assertTrue($contests->every(fn ($contest) => $contest->category->type === 'group'));
                $this->assertStringContainsString('contest_type=group', $contests->url(2));

                return true;
            })
            ->assertSee('Group Contests')
            ->assertSee('action="'.route('admin.registrations.print-batch').'"', false)
            ->assertSee('Print all individual registration lists')
            ->assertSee('Print all individual blind codes');

        $this->get(route('admin.tabulation.index', ['contest_type' => 'individual']))
            ->assertOk()
            ->assertViewHas('contests', fn ($contests): bool => $contests->total() === 1
                && $contests->first()->category->type === 'individual');

        $this->from(route('admin.registrations.index'))
            ->get(route('admin.registrations.index', ['contest_type' => 'invalid']))
            ->assertSessionHasErrors('contest_type');
    }

    public function test_admin_registration_creates_blind_codes_for_each_individual_phase(): void
    {
        $contest = $this->createContest('individual');
        $division = Division::factory()->create();

        $response = $this->actingAs($this->admin())->post(
            route('admin.registrations.store', $contest),
            $this->validEntry($division)
        );

        $contestant = Contestant::query()->sole();

        $response->assertRedirect(route('admin.registrations.show', $contest))
            ->assertSessionHas('status', 'Registration saved. Blind code: '.$contestant->pen_name);
        $this->assertSame(
            $contestant->phaseCodes()->where('phase', 1)->value('code'),
            $contestant->pen_name
        );
        $this->assertSame('SAMPLE CONTESTANT', $contestant->full_name);
        $this->assertMatchesRegularExpression('/^[A-Z0-9]+[ES][EF]-\d{5}$/', $contestant->registration_id);
        $this->assertSame([1, 2, 3], $contestant->phaseCodes()->orderBy('phase')->pluck('phase')->all());
    }

    public function test_mobile_journalism_registration_creates_only_phase_one_blind_codes(): void
    {
        $contest = $this->createContest('individual', 'Mobile Journalism');
        $division = Division::factory()->create();
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.registrations.create', $contest))
            ->assertOk()->assertSee('Individual · 1 Phase')->assertDontSee('Phase 2')->assertDontSee('Phase 3');
        $this->post(route('admin.registrations.store', $contest), $this->validEntry($division))
            ->assertRedirect(route('admin.registrations.show', $contest));

        $contestant = Contestant::query()->sole();
        $this->assertSame([1], $contestant->phaseCodes()->orderBy('phase')->pluck('phase')->all());
        $this->get(route('admin.registrations.show', $contest))
            ->assertOk()->assertSee('Individual · 1 Phase')->assertDontSee('Phase 2')->assertDontSee('Phase 3');

        $this->from(route('admin.registrations.show', $contest))
            ->get(route('admin.registrations.print-phase-codes', [$contest, 'phase' => 2]))
            ->assertRedirect(route('admin.registrations.show', $contest))
            ->assertSessionHasErrors('phase');
    }

    public function test_registration_rejects_a_second_individual_entry_from_the_same_division(): void
    {
        $contest = $this->createContest('individual');
        $division = Division::factory()->create();
        $this->actingAs($this->admin())
            ->post(route('admin.registrations.store', $contest), $this->validEntry($division))
            ->assertRedirect();

        $this->from(route('admin.registrations.create', $contest))
            ->post(route('admin.registrations.store', $contest), $this->validEntry($division, 'Another Journalist'))
            ->assertSessionHasErrors('division_id');

        $this->assertDatabaseCount('contestants', 1);
        $this->assertDatabaseCount('phase_codes', 3);
    }

    public function test_school_paper_registration_replaces_entry_name_with_school_head(): void
    {
        $contest = $this->createContest('school_paper');
        $division = Division::factory()->create();

        $this->actingAs($this->admin())
            ->get(route('admin.registrations.create', $contest))
            ->assertOk()
            ->assertSee('School head')
            ->assertDontSee('Entry name');

        $entry = $this->validEntry($division, 'Ignored Entry Name', 'The Campus Voice');
        $entry['school_head'] = 'Maria Santos';

        $this->actingAs($this->admin())
            ->post(route('admin.registrations.store', $contest), $entry)
            ->assertRedirect(route('admin.registrations.show', $contest));

        $this->assertDatabaseHas('contestants', [
            'contest_id' => $contest->id,
            'full_name' => 'THE CAMPUS VOICE',
            'school_paper_name' => 'The Campus Voice',
            'school_head' => 'Maria Santos',
        ]);
    }

    public function test_school_paper_registration_follows_redirect_to_the_registration_list(): void
    {
        $contest = $this->createContest('school_paper');
        $entry = $this->validEntry(Division::factory()->create(), 'Unused', 'The Beacon');
        unset($entry['full_name']);
        $entry['school_head'] = 'School Head';

        $this->actingAs($this->admin())
            ->followingRedirects()
            ->post(route('admin.registrations.store', $contest), $entry)
            ->assertOk()
            ->assertSee('1 school-paper event(s) registered. Blind code:')
            ->assertSee('The Beacon')
            ->assertSee('School Head');

        $this->assertDatabaseHas('contestants', [
            'contest_id' => $contest->id,
            'school_paper_name' => 'The Beacon',
            'school_head' => 'School Head',
        ]);
    }

    public function test_school_paper_registration_suggests_existing_schools_coaches_and_papers(): void
    {
        $contest = $this->createContest('school_paper');
        $individual = $this->createContest('individual');
        $group = $this->createContest('group');
        Contestant::factory()->for($individual)->create([
            'school' => 'Central School',
            'coach' => 'Adviser One',
            'school_paper_name' => 'The Voice',
        ]);
        $team = Contestant::factory()->for($group)->create([
            'school' => 'Combined schools',
            'coach' => 'Coach Two; Adviser Three',
            'school_paper_name' => 'the voice',
        ]);
        $team->teamMembers()->create([
            'name' => 'Team Member',
            'role' => 'Writer',
            'school' => 'North School',
        ]);
        Contestant::factory()->for($individual)->create([
            'full_name' => 'NO ENTRY',
            'school' => 'NO ENTRY',
            'coach' => 'NO ENTRY',
        ]);

        $this->actingAs($this->admin())
            ->get(route('admin.registrations.create', $contest))
            ->assertOk()
            ->assertViewHas('registrationSuggestions', fn (array $suggestions): bool => $suggestions['schools'] === ['Central School', 'Combined schools', 'Division Office', 'North School', 'Regional Office']
                && $suggestions['coaches'] === ['Adviser One', 'Adviser Three', 'Coach Two']
                && $suggestions['papers'] === ['The Voice'])
            ->assertSee('Add a new school')
            ->assertSee('list="school-paper-suggestions"', false)
            ->assertSee('list="coach-suggestions"', false);
    }

    public function test_school_paper_autofill_uses_the_most_recent_matching_registration(): void
    {
        $contest = $this->createContest('school_paper');
        $latestDivision = Division::factory()->create();
        Contestant::factory()->for($contest)->for($latestDivision)->create([
            'school_paper_name' => 'The Beacon',
            'school' => 'Latest School',
            'school_head' => 'Latest Head',
            'coach' => 'Latest Adviser',
            'created_at' => now(),
        ]);
        Contestant::factory()->for($contest)->create([
            'school_paper_name' => '  THE BEACON  ',
            'school' => 'Older School',
            'school_head' => 'Older Head',
            'coach' => 'Older Adviser',
            'created_at' => now()->subDay(),
        ]);
        Contestant::factory()->for($contest)->create([
            'full_name' => 'NO ENTRY',
            'school_paper_name' => 'The Beacon',
            'created_at' => now()->addDay(),
        ]);

        $this->actingAs($this->admin())
            ->get(route('admin.registrations.create', $contest))
            ->assertOk()
            ->assertViewHas('registrationSuggestions', function (array $suggestions) use ($latestDivision): bool {
                $this->assertSame([[
                    'name' => 'The Beacon',
                    'division_id' => $latestDivision->id,
                    'school' => 'Latest School',
                    'school_head' => 'Latest Head',
                    'coach' => 'Latest Adviser',
                ]], $suggestions['paper_details']);

                return true;
            })
            ->assertSee('fillPaper($event.target.value)', false);
    }

    public function test_new_school_is_available_after_registration_and_survives_validation_errors(): void
    {
        $contest = $this->createContest('school_paper');
        $entry = $this->validEntry(Division::factory()->create(), 'Unused', 'The Beacon');
        unset($entry['full_name']);
        $entry['school'] = 'New School';
        $admin = $this->admin();

        $invalidEntry = $entry;
        $invalidEntry['coach'] = '';
        $this->actingAs($admin)
            ->from(route('admin.registrations.create', $contest))
            ->post(route('admin.registrations.store', $contest), $invalidEntry)
            ->assertSessionHasErrors('coach');

        $this->get(route('admin.registrations.create', $contest))
            ->assertOk()
            ->assertSee('value="New School"', false);

        $this->post(route('admin.registrations.store', $contest), $entry)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.registrations.show', $contest));

        $contestant = $contest->contestants()->sole();
        $this->assertSame('New School', $contestant->school);

        foreach ([
            route('admin.registrations.create', $contest),
            route('admin.registrations.edit', [$contest, $contestant]),
        ] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertViewHas('registrationSuggestions', fn (array $suggestions): bool => in_array('New School', $suggestions['schools'], true));
        }
    }

    public function test_school_paper_registration_allows_more_than_five_entries_per_division(): void
    {
        $contest = $this->createContest('school_paper');
        $division = Division::factory()->create();
        $admin = $this->admin();

        for ($entryNumber = 1; $entryNumber <= 6; $entryNumber++) {
            $this->actingAs($admin)
                ->post(
                    route('admin.registrations.store', $contest),
                    $this->validEntry($division, 'Paper Entry '.$entryNumber, 'School Paper '.$entryNumber)
                )
                ->assertRedirect(route('admin.registrations.show', $contest))
                ->assertSessionHasNoErrors();
        }

        $this->assertDatabaseCount('contestants', 6);
        $this->assertDatabaseCount('phase_codes', 6);
    }

    public function test_school_paper_registers_across_eligible_events_with_one_blind_code(): void
    {
        $origin = $this->createContest('school_paper', 'News');
        $other = $this->createContest('school_paper', 'Features');
        $other->update(['level' => 'Secondary', 'language' => 'Filipino']);
        $closed = $this->createContest('school_paper', 'Editorial');
        $closed->update(['status' => 'locked']);
        $full = $this->createContest('school_paper', 'Sports');
        $division = Division::factory()->create();
        Contestant::factory()->count(60)->for($full)->for($division)->create();
        $entry = $this->validEntry($division, 'Unused', 'The Beacon');
        unset($entry['full_name']);

        $this->actingAs($this->admin())
            ->post(route('admin.registrations.store', $origin), $entry)
            ->assertRedirect(route('admin.registrations.show', $origin))
            ->assertSessionHas('status', fn (string $status): bool => str_contains($status, '2 school-paper event(s) registered.'))
            ->assertSessionHas('school_paper_skipped', fn (array $skipped): bool => count($skipped) === 2
                && str_contains(implode(' ', $skipped), 'registration closed')
                && str_contains(implode(' ', $skipped), '60-entry blind-code limit reached'));

        $entries = Contestant::query()->where('school_paper_name', 'The Beacon')->with('phaseCodes')->get();
        $this->assertCount(2, $entries);
        $this->assertSame([$origin->id, $other->id], $entries->pluck('contest_id')->sort()->values()->all());
        $this->assertCount(1, $entries->pluck('school_paper_id')->unique());
        $this->assertCount(1, $entries->pluck('pen_name')->unique());
        $this->assertTrue($entries->every(fn (Contestant $item): bool => $item->phaseCodes->sole()->code === $item->pen_name));

        $entry['school_paper_name'] = '  THE BEACON  ';
        $this->post(route('admin.registrations.store', $origin), $entry)
            ->assertSessionHasNoErrors();
        $this->assertSame(2, Contestant::query()->whereNotNull('school_paper_id')->count());
    }

    public function test_retry_registers_an_existing_school_paper_in_an_event_with_five_division_entries(): void
    {
        $origin = $this->createContest('school_paper', 'News');
        $division = Division::factory()->create();
        $entry = $this->validEntry($division, 'Unused', 'The Beacon');
        $this->actingAs($this->admin())->post(route('admin.registrations.store', $origin), $entry)
            ->assertSessionHasNoErrors();
        $existing = $origin->contestants()->sole();

        $other = $this->createContest('school_paper', 'Features');
        Contestant::factory()->count(5)->for($other)->for($division)->create();

        $this->post(route('admin.registrations.store', $origin), $entry)
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', '1 school-paper event(s) registered. Blind code: '.$existing->pen_name);

        $new = $other->contestants()->where('school_paper_id', $existing->school_paper_id)->sole();
        $this->assertSame($existing->pen_name, $new->pen_name);
        $this->assertSame($existing->pen_name, $new->phaseCodes()->sole()->code);
        $this->assertSame(6, $other->contestants()->where('division_id', $division->id)->count());
    }

    public function test_editing_school_paper_updates_all_linked_events_without_changing_codes(): void
    {
        $origin = $this->createContest('school_paper', 'News');
        $other = $this->createContest('school_paper', 'Features');
        $division = Division::factory()->create();
        $entry = $this->validEntry($division, 'Unused', 'The Beacon');
        unset($entry['full_name']);
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.registrations.store', $origin), $entry)->assertSessionHasNoErrors();
        $contestant = $origin->contestants()->sole();
        $originalCode = $contestant->pen_name;
        $other->update(['status' => 'published']);
        $entry['school_paper_name'] = 'The New Beacon';
        $entry['school'] = 'Updated School';
        $entry['school_head'] = 'Updated Head';

        $this->put(route('admin.registrations.update', [$origin, $contestant]), $entry)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.registrations.show', $origin));

        $entries = Contestant::query()->where('school_paper_id', $contestant->school_paper_id)->with('phaseCodes')->get();
        $this->assertCount(2, $entries);
        $this->assertTrue($entries->every(fn (Contestant $item): bool => $item->school_paper_name === 'The New Beacon'
            && $item->school === 'Updated School'
            && $item->school_head === 'Updated Head'
            && $item->pen_name === $originalCode
            && $item->phaseCodes->sole()->code === $originalCode));
    }

    public function test_school_paper_can_move_to_a_division_with_five_entries(): void
    {
        $origin = $this->createContest('school_paper', 'News');
        $other = $this->createContest('school_paper', 'Features');
        $division = Division::factory()->create();
        $otherDivision = Division::factory()->create();
        $admin = $this->admin();

        foreach ([$origin, $other] as $contest) {
            Contestant::factory()->count(5)->for($contest)->for($division)->create();
        }

        $entry = $this->validEntry($otherDivision, 'Unused', 'The Beacon');
        $this->actingAs($admin)->post(route('admin.registrations.store', $origin), $entry)
            ->assertSessionHasNoErrors();
        $contestant = $origin->contestants()->where('school_paper_name', 'The Beacon')->sole();
        $entry['division_id'] = $division->id;

        $this->put(route('admin.registrations.update', [$origin, $contestant]), $entry)
            ->assertSessionHasNoErrors();

        $this->assertSame(2, Contestant::query()
            ->where('school_paper_id', $contestant->school_paper_id)
            ->where('division_id', $division->id)
            ->count());
    }

    public function test_legacy_school_paper_entry_can_move_to_a_division_with_five_entries(): void
    {
        $contest = $this->createContest('school_paper');
        $division = Division::factory()->create();
        Contestant::factory()->count(5)->for($contest)->for($division)->create();
        $legacy = Contestant::factory()->for($contest)->create(['school_paper_name' => 'The Beacon']);
        $entry = $this->validEntry($division, 'Unused', 'The Beacon');

        $this->actingAs($this->admin())
            ->put(route('admin.registrations.update', [$contest, $legacy]), $entry)
            ->assertSessionHasNoErrors();

        $this->assertSame($division->id, $legacy->fresh()->division_id);
    }

    public function test_assigned_registrar_can_register_school_paper_in_unassigned_events(): void
    {
        $origin = $this->createContest('school_paper', 'News');
        $other = $this->createContest('school_paper', 'Features');
        $registrar = User::factory()->create();
        $registrar->assignRole(Role::findOrCreate('registrar', 'web'));
        $origin->registrars()->attach($registrar);
        $entry = $this->validEntry(Division::factory()->create(), 'Unused', 'The Beacon');
        unset($entry['full_name']);

        $this->actingAs($registrar)->post(route('admin.registrations.store', $origin), $entry)
            ->assertSessionHasNoErrors();
        $this->assertSame(1, $other->contestants()->count());
    }

    public function test_shared_school_paper_blind_codes_cannot_be_reassigned_for_one_event(): void
    {
        $contest = $this->createContest('school_paper');
        $entry = $this->validEntry(Division::factory()->create(), 'Unused', 'The Beacon');
        $this->actingAs($this->admin())->post(route('admin.registrations.store', $contest), $entry)
            ->assertSessionHasNoErrors();
        $code = $contest->contestants()->sole()->pen_name;

        $this->post(route('admin.registrations.regenerate-phase-codes', $contest), ['phase' => 1])
            ->assertSessionHasErrors('phase');
        $this->assertSame($code, $contest->contestants()->sole()->pen_name);
    }

    public function test_group_registration_saves_team_members_and_rejects_judges(): void
    {
        $contest = $this->createContest('group');
        $division = Division::factory()->create();
        $entry = $this->validEntry($division);
        unset($entry['gender'], $entry['school']);
        $entry['coach'] = 'Coach One; Coach Two';
        $entry['team_members'] = [
            ['name' => 'Member One', 'role' => 'Anchor, Reporter', 'gender' => 'Male', 'school' => 'School One'],
            ['name' => 'Member Two', 'role' => 'Reporter', 'gender' => 'Female', 'school' => 'School Two'],
        ];

        $this->actingAs($this->admin())
            ->post(route('admin.registrations.store', $contest), $entry)
            ->assertRedirect(route('admin.registrations.show', $contest));

        $this->assertDatabaseCount('team_members', 2);
        $this->assertDatabaseCount('phase_codes', 1);
        $this->assertDatabaseHas('contestants', [
            'contest_id' => $contest->id,
            'coach' => 'Coach One; Coach Two',
        ]);
        $this->assertDatabaseHas('team_members', [
            'name' => 'Member One',
            'role' => 'Anchor, Reporter',
            'gender' => 'Male',
            'school' => 'School One',
        ]);

        $this->actingAs($this->admin())
            ->get(route('admin.registrations.show', $contest))
            ->assertOk()
            ->assertSee('Coach One; Coach Two')
            ->assertSee('Role: Anchor, Reporter')
            ->assertDontSee('Coach:');

        $printResponse = $this->actingAs($this->admin())
            ->get(route('admin.registrations.print', $contest));
        $printResponse
            ->assertOk()
            ->assertSee('Role: Anchor, Reporter')
            ->assertDontSee('Coach:');
        $this->assertSame(
            2,
            substr_count($printResponse->getContent(), '<div class="team-member-signature')
        );

        $judgeUser = User::factory()->create();
        $judgeUser->assignRole(Role::findOrCreate('judge', 'web'));
        Judge::create(['user_id' => $judgeUser->id, 'name' => 'Judge User']);

        $this->actingAs($judgeUser)
            ->get(route('admin.registrations.index'))
            ->assertForbidden();
    }

    public function test_admin_can_edit_entry_without_changing_its_blind_codes(): void
    {
        $contest = $this->createContest('individual');
        $division = Division::factory()->create();
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.registrations.store', $contest), $this->validEntry($division))
            ->assertRedirect(route('admin.registrations.show', $contest));

        $contestant = Contestant::query()->sole();
        $blindCode = $contestant->pen_name;
        $phaseCodes = $contestant->phaseCodes()->orderBy('phase')->pluck('code')->all();
        $updatedEntry = $this->validEntry($division, 'Corrected Contestant');

        $this->actingAs($admin)
            ->get(route('admin.registrations.edit', [$contest, $contestant]))
            ->assertOk()
            ->assertSee('Edit registered entry');

        $this->actingAs($admin)
            ->put(route('admin.registrations.update', [$contest, $contestant]), $updatedEntry)
            ->assertRedirect(route('admin.registrations.show', $contest))
            ->assertSessionHas('status', 'Registration updated. Blind code remains: '.$blindCode);

        $contestant->refresh();
        $this->assertSame('CORRECTED CONTESTANT', $contestant->full_name);
        $this->assertSame($blindCode, $contestant->pen_name);
        $this->assertSame($phaseCodes, $contestant->phaseCodes()->orderBy('phase')->pluck('code')->all());
    }

    public function test_broadcast_registration_requires_and_saves_station_name(): void
    {
        $contest = $this->createContest('group', 'Radio Script Writing & Broadcasting');
        $division = Division::factory()->create();
        $entry = $this->validEntry($division);
        unset($entry['gender'], $entry['school']);
        $entry['team_members'] = [[
            'name' => 'Member One',
            'role' => 'Anchor',
            'gender' => 'Male',
            'school' => 'Sample School',
        ]];

        $this->actingAs($this->admin())
            ->get(route('admin.registrations.create', $contest))
            ->assertOk()
            ->assertSee('Station name')
            ->assertDontSee('School paper name');

        $this->actingAs($this->admin())
            ->from(route('admin.registrations.create', $contest))
            ->post(route('admin.registrations.store', $contest), $entry)
            ->assertSessionHasErrors('station_name');

        $entry['station_name'] = 'Caraga Campus Radio';

        $this->actingAs($this->admin())
            ->post(route('admin.registrations.store', $contest), $entry)
            ->assertRedirect(route('admin.registrations.show', $contest));

        $this->assertDatabaseHas('contestants', [
            'contest_id' => $contest->id,
            'station_name' => 'Caraga Campus Radio',
        ]);
    }

    public function test_school_paper_name_is_available_for_individual_and_non_broadcast_group_entries(): void
    {
        foreach ([
            ['individual', 'News Writing'],
            ['group', 'Collaborative Desktop Publishing'],
        ] as [$type, $categoryName]) {
            $contest = $this->createContest($type, $categoryName);
            $division = Division::factory()->create();
            $entry = $this->validEntry($division);
            $entry['school_paper_name'] = 'The Campus Voice';

            if ($type === 'group') {
                unset($entry['gender'], $entry['school']);
                $entry['team_members'] = [[
                    'name' => 'Member One',
                    'role' => 'Designer',
                    'gender' => 'Female',
                    'school' => 'Sample School',
                ]];
            }

            $this->actingAs($this->admin())
                ->get(route('admin.registrations.create', $contest))
                ->assertOk()
                ->assertSee('School paper name');

            $this->actingAs($this->admin())
                ->post(route('admin.registrations.store', $contest), $entry)
                ->assertRedirect(route('admin.registrations.show', $contest));

            $this->assertDatabaseHas('contestants', [
                'contest_id' => $contest->id,
                'school_paper_name' => 'The Campus Voice',
            ]);
        }
    }

    public function test_locked_contests_reject_new_registrations(): void
    {
        $contest = $this->createContest('individual');
        $contest->update(['status' => 'locked']);

        $this->actingAs($this->admin())
            ->post(
                route('admin.registrations.store', $contest),
                $this->validEntry(Division::factory()->create())
            )
            ->assertSessionHasErrors('contest');

        $this->assertDatabaseCount('contestants', 0);
        $this->assertDatabaseCount('phase_codes', 0);
    }

    public function test_unscored_registration_can_be_cleared_and_its_blind_codes_are_removed(): void
    {
        $contest = $this->createContest('individual');
        $this->actingAs($this->admin())
            ->post(
                route('admin.registrations.store', $contest),
                $this->validEntry(Division::factory()->create())
            )
            ->assertRedirect();

        $contestant = Contestant::query()->sole();

        $this->actingAs($this->admin())
            ->delete(route('admin.registrations.destroy', [$contest, $contestant]))
            ->assertRedirect(route('admin.registrations.show', $contest))
            ->assertSessionHas('status', 'Registration entry removed.');

        $this->assertDatabaseMissing('contestants', ['id' => $contestant->id]);
        $this->assertDatabaseMissing('phase_codes', ['contestant_id' => $contestant->id]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'deleted_contestant_registration',
            'model_id' => (string) $contestant->id,
        ]);
    }

    public function test_registration_with_phase_results_cannot_be_cleared(): void
    {
        $contest = $this->createContest('individual');
        $this->actingAs($this->admin())
            ->post(
                route('admin.registrations.store', $contest),
                $this->validEntry(Division::factory()->create())
            )
            ->assertRedirect();

        $contestant = Contestant::query()->sole();
        PhaseResult::create([
            'contest_id' => $contest->id,
            'contestant_id' => $contestant->id,
            'phase' => 1,
            'total_score' => 90,
            'rank' => 1,
        ]);

        $this->actingAs($this->admin())
            ->from(route('admin.registrations.show', $contest))
            ->delete(route('admin.registrations.destroy', [$contest, $contestant]))
            ->assertSessionHasErrors('contestant');

        $this->assertDatabaseHas('contestants', ['id' => $contestant->id]);
    }

    public function test_admin_can_clear_all_entries_from_a_draft_contest(): void
    {
        $contest = $this->createContest('individual');
        $admin = $this->admin();

        foreach (['Division One', 'Division Two'] as $divisionName) {
            $division = Division::factory()->create(['name' => $divisionName]);
            $this->actingAs($admin)
                ->post(route('admin.registrations.store', $contest), $this->validEntry($division))
                ->assertRedirect();
        }

        $this->assertDatabaseCount('contestants', 2);
        $this->assertDatabaseCount('phase_codes', 6);

        $this->actingAs($admin)
            ->delete(route('admin.registrations.clear', $contest))
            ->assertRedirect(route('admin.registrations.show', $contest))
            ->assertSessionHas('status', 'All entries for this contest have been cleared.');

        $this->assertDatabaseCount('contestants', 0);
        $this->assertDatabaseCount('phase_codes', 0);
    }

    public function test_admin_can_clear_entries_from_multiple_selected_contests(): void
    {
        $admin = $this->admin();
        $firstContest = $this->createContest('individual', 'Contest One');
        $secondContest = $this->createContest('group', 'Contest Two');

        foreach ([$firstContest, $secondContest] as $contest) {
            $division = Division::factory()->create();
            $entry = $this->validEntry($division);

            if ($contest->category->type === 'group') {
                unset($entry['gender'], $entry['school']);
                $entry['team_members'] = [[
                    'name' => 'Member One',
                    'role' => 'Reporter',
                    'gender' => 'Male',
                    'school' => 'Sample School',
                ]];
            }

            $this->actingAs($admin)
                ->post(route('admin.registrations.store', $contest), $entry)
                ->assertRedirect();
        }

        $this->actingAs($admin)
            ->delete(route('admin.registrations.bulk-clear'), [
                'contests' => [$firstContest->id, $secondContest->id],
            ])
            ->assertRedirect(route('admin.registrations.index'))
            ->assertSessionHas('status', '2 contest(s) cleared successfully.');

        $this->assertDatabaseCount('contestants', 0);
        $this->assertDatabaseCount('team_members', 0);
        $this->assertDatabaseCount('phase_codes', 0);
    }

    public function test_admin_can_remove_multiple_selected_entries_from_one_contest(): void
    {
        $admin = $this->admin();
        $contest = $this->createContest('individual');
        $contestants = collect();

        foreach (['Division One', 'Division Two'] as $divisionName) {
            $division = Division::factory()->create(['name' => $divisionName]);
            $this->actingAs($admin)
                ->post(route('admin.registrations.store', $contest), $this->validEntry($division))
                ->assertRedirect();
            $contestants->push($contest->contestants()->where('division_id', $division->id)->sole());
        }

        $this->actingAs($admin)
            ->delete(route('admin.registrations.entries.clear', $contest), [
                'contestants' => $contestants->pluck('id')->all(),
            ])
            ->assertRedirect(route('admin.registrations.show', $contest))
            ->assertSessionHas('status', '2 selected registration(s) removed.');

        $this->assertDatabaseCount('contestants', 0);
        $this->assertDatabaseCount('phase_codes', 0);
        $this->assertDatabaseCount('audit_logs', 2);
    }

    public function test_bulk_clear_is_all_or_nothing_when_one_contest_is_locked(): void
    {
        $admin = $this->admin();
        $firstContest = $this->createContest('individual', 'Contest One');
        $secondContest = $this->createContest('individual', 'Contest Two');
        $contestants = [];

        foreach ([$firstContest, $secondContest] as $contest) {
            $division = Division::factory()->create();
            $this->actingAs($admin)
                ->post(route('admin.registrations.store', $contest), $this->validEntry($division))
                ->assertRedirect();
            $contestants[] = $contest->contestants()->sole()->id;
        }

        $secondContest->update(['status' => 'locked']);

        $this->actingAs($admin)
            ->from(route('admin.registrations.index'))
            ->delete(route('admin.registrations.bulk-clear'), [
                'contests' => [$firstContest->id, $secondContest->id],
            ])
            ->assertRedirect(route('admin.registrations.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('contestants', ['id' => $contestants[0]]);
        $this->assertDatabaseHas('contestants', ['id' => $contestants[1]]);
    }

    public function test_registration_list_can_be_sorted_and_printed_with_signature_column(): void
    {
        $contest = $this->createContest('individual');
        $admin = $this->admin();

        foreach ([
            ['ADN', 'Agusan del Norte', 'Alpha Reporter'],
            ['ADS', 'Agusan del Sur', 'Zebra Reporter'],
        ] as [$code, $divisionName, $fullName]) {
            $division = Division::factory()->create(['code' => $code, 'name' => $divisionName]);
            $this->actingAs($admin)
                ->post(
                    route('admin.registrations.store', $contest),
                    $this->validEntry($division, $fullName)
                )
                ->assertRedirect();
        }

        $this->actingAs($admin)
            ->get(route('admin.registrations.show', [
                'contest' => $contest,
                'sort' => 'entry',
                'direction' => 'desc',
            ]))
            ->assertOk()
            ->assertSee('Signature')
            ->assertSee('Coach')
            ->assertSee('Sample Coach')
            ->assertSee('Clear entry')
            ->assertViewHas(
                'contestants',
                fn ($contestants): bool => $contestants->getCollection()->pluck('full_name')->all()
                    === ['ZEBRA REPORTER', 'ALPHA REPORTER']
            );

        $this->actingAs($admin)
            ->get(route('admin.registrations.show', [
                'contest' => $contest,
                'sort' => 'division',
                'direction' => 'asc',
            ]))
            ->assertViewHas(
                'contestants',
                fn ($contestants): bool => $contestants->getCollection()->pluck('full_name')->all()
                    === ['ALPHA REPORTER', 'ZEBRA REPORTER']
            );

        $this->actingAs($admin)
            ->get(route('admin.registrations.print', [
                'contest' => $contest,
                'sort' => 'entry',
                'direction' => 'desc',
            ]))
            ->assertOk()
            ->assertSee('Contest Registration List')
            ->assertSee('ZEBRA REPORTER')
            ->assertSee('Coach')
            ->assertSee('Sample Coach')
            ->assertSee('Signature')
            ->assertSee('Time returned to RTWG-Core')
            ->assertSee('Received by: (Name and Signature of RTWG-Core)')
            ->assertSee('Print sheet generated')
            ->assertDontSee('Contest status:');

        $this->assertDatabaseHas('print_logs', [
            'contest_id' => $contest->id,
            'user_id' => $admin->id,
            'document_type' => 'registration_sheet',
            'contest_status' => $contest->status,
        ]);
    }

    public function test_registration_page_generates_printable_phase_codes_for_available_phase(): void
    {
        $admin = $this->admin();
        $contest = $this->createContest('group', 'Printable Group Contest');
        $division = Division::factory()->create();
        $contestant = Contestant::factory()->for($contest)->for($division)->create([
            'full_name' => 'Printable Learner',
        ]);
        PhaseCode::factory()->create([
            'contest_id' => $contest->id,
            'contestant_id' => $contestant->id,
            'phase' => 1,
            'suffix' => 7,
            'code' => 'PRINTABLE-PHASE-CODE',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.registrations.show', $contest))
            ->assertOk()
            ->assertSee('Generate printable phase codes');

        $this->actingAs($admin)
            ->get(route('admin.registrations.print-phase-codes', [
                'contest' => $contest,
                'phase' => 1,
            ]))
            ->assertOk()
            ->assertSee('Phase 1 Blind Codes')
            ->assertSee('PRINTABLE-PHASE-CODE');

        $this->assertDatabaseHas('print_logs', [
            'contest_id' => $contest->id,
            'user_id' => $admin->id,
            'document_type' => 'registration_sheet',
        ]);
    }

    public function test_registration_page_can_reassign_phase_codes_before_printing_them(): void
    {
        $admin = $this->admin();
        $contest = $this->createContest('individual', 'Reassignable Phase Codes');
        $contestant = Contestant::factory()->for($contest)->create();
        $generator = app(PhaseCodeGenerator::class);
        $initialCodes = $generator->generateForContest($contest);
        $oldPhaseTwoCode = $initialCodes->first(
            fn (PhaseCode $code): bool => $code->contestant_id === $contestant->id && $code->phase === 2
        )->code;
        $phaseOneCode = $initialCodes->first(
            fn (PhaseCode $code): bool => $code->contestant_id === $contestant->id && $code->phase === 1
        )->code;
        $phaseThreeCode = $initialCodes->first(
            fn (PhaseCode $code): bool => $code->contestant_id === $contestant->id && $code->phase === 3
        )->code;

        $this->actingAs($admin)
            ->get(route('admin.registrations.show', $contest))
            ->assertOk()
            ->assertSee('Reassign blind codes')
            ->assertSee('Reassign and print new codes');

        $this->post(route('admin.registrations.regenerate-phase-codes', $contest), [
            'phase' => 2,
        ])
            ->assertOk()
            ->assertSee('New blind codes assigned for this phase.')
            ->assertDontSee($oldPhaseTwoCode);

        $newPhaseTwoCode = $contestant->phaseCodes()->where('phase', 2)->value('code');
        $this->assertNotSame($oldPhaseTwoCode, $newPhaseTwoCode);
        $this->assertSame($phaseOneCode, $contestant->phaseCodes()->where('phase', 1)->value('code'));
        $this->assertSame($phaseThreeCode, $contestant->phaseCodes()->where('phase', 3)->value('code'));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'reassigned_phase_blind_codes',
            'model_id' => (string) $contest->id,
        ]);
        $this->assertDatabaseHas('print_logs', [
            'contest_id' => $contest->id,
            'user_id' => $admin->id,
        ]);
    }

    public function test_phase_codes_cannot_be_reassigned_after_phase_results_exist(): void
    {
        $admin = $this->admin();
        $contest = $this->createContest('individual', 'Scored Phase Codes');
        $contestant = Contestant::factory()->for($contest)->create();
        app(PhaseCodeGenerator::class)->generateForContest($contest);
        $oldCode = $contestant->phaseCodes()->where('phase', 2)->value('code');
        PhaseResult::create([
            'contest_id' => $contest->id,
            'contestant_id' => $contestant->id,
            'phase' => 2,
            'total_score' => 90,
            'rank' => 1,
        ]);

        $this->actingAs($admin)
            ->from(route('admin.registrations.show', $contest))
            ->post(route('admin.registrations.regenerate-phase-codes', $contest), [
                'phase' => 2,
            ])
            ->assertSessionHasErrors('phase');

        $this->assertSame($oldCode, $contestant->phaseCodes()->where('phase', 2)->value('code'));
        $this->assertDatabaseMissing('audit_logs', ['action' => 'reassigned_phase_blind_codes']);
    }

    public function test_registration_phase_two_codes_can_print_without_prior_validation(): void
    {
        $admin = $this->admin();
        $contest = $this->createContest('individual', 'Unverified Printable Contest');
        $entry = Contestant::factory()->for($contest)->create();
        PhaseCode::factory()->create([
            'contest_id' => $contest->id,
            'contestant_id' => $entry->id,
            'phase' => 2,
            'suffix' => 1,
            'code' => 'UNVERIFIED-PHASE-TWO-CODE',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.registrations.print-phase-codes', [
                'contest' => $contest,
                'phase' => 2,
            ]))
            ->assertOk()
            ->assertSee('UNVERIFIED-PHASE-TWO-CODE');

        $this->assertDatabaseHas('print_logs', ['contest_id' => $contest->id]);
    }

    public function test_registration_blind_code_printouts_have_cuttable_cards_ordered_by_division(): void
    {
        $contest = $this->createContest('individual', 'Cut-out Contest');
        $alpha = Division::factory()->create(['name' => 'Alpha Division']);
        $zeta = Division::factory()->create(['name' => 'Zeta Division']);

        foreach ([[$zeta, 1], [$zeta, 2], [$alpha, 3], [$alpha, 4]] as [$division, $suffix]) {
            $entry = Contestant::factory()->for($contest)->for($division)->create([
                'full_name' => 'PRIVATE LEARNER '.$suffix,
            ]);
            PhaseCode::factory()->create([
                'contest_id' => $contest->id,
                'contestant_id' => $entry->id,
                'phase' => 1,
                'suffix' => $suffix,
                'code' => 'CUT-CODE-'.$suffix,
            ]);
        }

        $noEntry = Contestant::factory()->for($contest)->for($alpha)->create(['full_name' => 'NO ENTRY']);
        PhaseCode::factory()->create([
            'contest_id' => $contest->id,
            'contestant_id' => $noEntry->id,
            'phase' => 1,
            'suffix' => 5,
            'code' => 'EXCLUDED-CODE',
        ]);

        $this->actingAs($this->admin());
        foreach ([
            route('admin.registrations.print-phase-codes', ['contest' => $contest, 'phase' => 1]),
            route('admin.registrations.print-individual-blind-codes', ['phase' => 1]),
        ] as $url) {
            $response = $this->get($url)
                ->assertOk()
                ->assertSee('border: 1px dashed #555', false)
                ->assertDontSee('PRIVATE LEARNER')
                ->assertDontSee('Alpha Division')
                ->assertDontSee('Zeta Division')
                ->assertDontSee('EXCLUDED-CODE');

            $document = new \DOMDocument;
            $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
            $xpath = new \DOMXPath($document);
            $rows = $xpath->query('//table[@class="blind-code-cards"]/tbody/tr');
            $cards = $xpath->query('//table[@class="blind-code-cards"]/tbody/tr/td[strong]');

            $this->assertCount(2, $rows);
            $this->assertCount(4, $cards);
            $this->assertCount(3, $xpath->query('td', $rows->item(1)));
            $this->assertCount(0, $xpath->query('//table[@class="blind-code-cards"]//span'));
            foreach (['CUT-CODE-3', 'CUT-CODE-4', 'CUT-CODE-1', 'CUT-CODE-2'] as $index => $code) {
                $this->assertSame($code, $xpath->evaluate('string(strong)', $cards->item($index)));
            }
        }
    }

    public function test_registry_shows_group_event_registration_buttons_and_filters_by_event(): void
    {
        $admin = $this->admin();
        $cdp = $this->createContest('group', 'Collaborative Desktop Publishing');
        $tvsb = $this->createContest('group', 'TV Script Writing & Broadcasting');
        $division = Division::factory()->create();
        Contestant::factory()->for($cdp)->for($division)->create([
            'full_name' => 'CDP Learner',
            'school_paper_name' => 'CDP Paper',
        ]);
        Contestant::factory()->for($tvsb)->for($division)->create([
            'full_name' => 'TVSB Learner',
            'station_name' => 'TVSB Station',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.registrations.index'))
            ->assertOk()
            ->assertSee('Print TVSB registration list')
            ->assertSee('Print RSWB registration list')
            ->assertSee('Print OP registration list')
            ->assertSee('Print CDP registration list');

        $this->actingAs($admin)
            ->get(route('admin.registrations.print-batch', [
                'contest_type' => 'group',
                'category_name' => 'Collaborative Desktop Publishing',
                'phase' => 1,
            ]))
            ->assertOk()
            ->assertSee('CDP Learner')
            ->assertDontSee('TVSB Learner');
    }

    public function test_bulk_print_uses_selected_phase_codes_without_prior_validation(): void
    {
        $admin = $this->admin();
        $ready = $this->createContest('individual', 'Ready Contest');
        $alsoReady = $this->createContest('individual', 'Also Ready Contest');
        $unready = $this->createContest('individual', 'Pending Contest');
        $other = $this->createContest('group', 'Group Contest');
        $division = Division::factory()->create();
        ContestPhaseVerification::create([
            'contest_id' => $ready->id,
            'phase' => 1,
            'verified_by' => $admin->id,
            'verified_at' => now(),
        ]);
        ContestPhaseVerification::create([
            'contest_id' => $alsoReady->id,
            'phase' => 1,
            'verified_by' => $admin->id,
            'verified_at' => now(),
        ]);
        $readyEntry = Contestant::factory()->for($ready)->for($division)->create([
            'full_name' => 'Ready Learner',
            'pen_name' => 'PHASE-ONE-CODE',
        ]);
        PhaseCode::factory()->create([
            'contest_id' => $ready->id,
            'contestant_id' => $readyEntry->id,
            'phase' => 2,
            'suffix' => 12,
            'code' => 'PHASE-TWO-CODE',
        ]);
        Contestant::factory()->for($unready)->for($division)->create(['full_name' => 'Pending Learner']);
        Contestant::factory()->for($other)->for($division)->create(['full_name' => 'Group Learner']);

        $this->actingAs($admin)
            ->get(route('admin.registrations.print-batch', ['contest_type' => 'individual', 'phase' => 2]))
            ->assertOk()
            ->assertSee('Ready Learner')
            ->assertSee('PHASE-TWO-CODE')
            ->assertDontSee('PHASE-ONE-CODE')
            ->assertSee('Pending Contest')
            ->assertSee('Pending Learner')
            ->assertDontSee('Group Learner')
            ->assertSee('Registration List · Phase 2')
            ->assertSee('Time returned to RTWG-Core')
            ->assertViewHas('sheets', fn (array $sheets): bool => count($sheets) === 3);

        $this->assertDatabaseHas('print_logs', ['contest_id' => $ready->id, 'user_id' => $admin->id, 'document_type' => 'registration_sheet']);
        $this->assertDatabaseHas('print_logs', ['contest_id' => $alsoReady->id, 'user_id' => $admin->id, 'document_type' => 'registration_sheet']);
        $this->assertDatabaseHas('print_logs', ['contest_id' => $unready->id]);
        $this->assertDatabaseMissing('print_logs', ['contest_id' => $other->id]);
    }

    public function test_bulk_individual_blind_codes_include_contests_without_prior_validation(): void
    {
        $admin = $this->admin();
        $ready = $this->createContest('individual', 'Ready Blind Code Contest');
        $unready = $this->createContest('individual', 'Unready Blind Code Contest');
        $group = $this->createContest('group', 'Excluded Group Contest');
        $division = Division::factory()->create();
        ContestPhaseVerification::create([
            'contest_id' => $ready->id,
            'phase' => 1,
            'verified_by' => $admin->id,
            'verified_at' => now(),
        ]);
        $readyEntry = Contestant::factory()->for($ready)->for($division)->create([
            'full_name' => 'Ready Blind Code Learner',
        ]);
        PhaseCode::factory()->create([
            'contest_id' => $ready->id,
            'contestant_id' => $readyEntry->id,
            'phase' => 2,
            'suffix' => 9,
            'code' => 'ALL-INDIVIDUAL-BLIND-CODE',
        ]);
        Contestant::factory()->for($unready)->for($division)->create([
            'full_name' => 'Unready Blind Code Learner',
        ]);
        Contestant::factory()->for($group)->for($division)->create([
            'full_name' => 'Excluded Group Learner',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.registrations.print-individual-blind-codes', ['phase' => 2]))
            ->assertOk()
            ->assertSee('ALL-INDIVIDUAL-BLIND-CODE')
            ->assertSee('Unready Blind Code Contest')
            ->assertDontSee('Phase 1 has not been verified')
            ->assertDontSee('Excluded Group Contest')
            ->assertDontSee('Ready Blind Code Learner');

        $this->assertDatabaseHas('print_logs', [
            'contest_id' => $ready->id,
            'user_id' => $admin->id,
            'document_type' => 'registration_sheet',
        ]);
        $this->assertDatabaseHas('print_logs', ['contest_id' => $unready->id]);
        $this->assertDatabaseMissing('print_logs', ['contest_id' => $group->id]);
    }

    public function test_bulk_group_blind_codes_include_assigned_events_in_division_order(): void
    {
        $url = route('admin.registrations.print-group-blind-codes');
        $this->get($url)->assertRedirect(route('login'));

        $registrar = User::factory()->create();
        $registrar->assignRole(Role::findOrCreate('registrar', 'web'));
        $radio = $this->createContest('group', 'Radio Script Writing & Broadcasting');
        $tv = $this->createContest('group', 'TV Script Writing & Broadcasting');
        $unassigned = $this->createContest('group', 'Online Publishing');
        $individual = $this->createContest('individual', 'Individual Contest');
        $radio->registrars()->attach($registrar);
        $tv->registrars()->attach($registrar);
        $alpha = Division::factory()->create(['name' => 'Alpha Division']);
        $zeta = Division::factory()->create(['name' => 'Zeta Division']);

        foreach ([
            [$radio, $zeta, 'RADIO-ZETA', 1],
            [$radio, $alpha, 'RADIO-ALPHA', 2],
            [$tv, $alpha, 'TV-CODE', 3],
            [$unassigned, $alpha, 'UNASSIGNED-CODE', 4],
            [$individual, $alpha, 'INDIVIDUAL-CODE', 5],
        ] as [$contest, $division, $code, $suffix]) {
            $entry = Contestant::factory()->for($contest)->for($division)->create([
                'full_name' => 'PRIVATE ENTRY '.$suffix,
            ]);
            PhaseCode::factory()->create([
                'contest_id' => $contest->id,
                'contestant_id' => $entry->id,
                'phase' => 1,
                'suffix' => $suffix,
                'code' => $code,
            ]);
        }

        $noEntry = Contestant::factory()->for($radio)->for($alpha)->create(['full_name' => 'NO ENTRY']);
        PhaseCode::factory()->create([
            'contest_id' => $radio->id,
            'contestant_id' => $noEntry->id,
            'phase' => 1,
            'suffix' => 6,
            'code' => 'NO-ENTRY-CODE',
        ]);

        $this->actingAs($registrar)
            ->get(route('admin.registrations.index'))
            ->assertOk()
            ->assertSee($url)
            ->assertSee('Print all group blind codes');

        $this->get($url)
            ->assertOk()
            ->assertSee('Group Contest Phase 1 Blind Codes')
            ->assertSee('border: 1px dashed #555', false)
            ->assertSeeInOrder(['RADIO-ALPHA', 'RADIO-ZETA', 'TV-CODE'])
            ->assertDontSee('UNASSIGNED-CODE')
            ->assertDontSee('INDIVIDUAL-CODE')
            ->assertDontSee('NO-ENTRY-CODE')
            ->assertDontSee('PRIVATE ENTRY')
            ->assertDontSee('Alpha Division')
            ->assertViewHas('sheets', fn (array $sheets): bool => count($sheets) === 2);

        $this->assertDatabaseHas('print_logs', ['contest_id' => $radio->id, 'user_id' => $registrar->id]);
        $this->assertDatabaseHas('print_logs', ['contest_id' => $tv->id, 'user_id' => $registrar->id]);
        $this->assertDatabaseMissing('print_logs', ['contest_id' => $unassigned->id, 'user_id' => $registrar->id]);

        $this->actingAs($this->admin())
            ->get($url)
            ->assertOk()
            ->assertSee('UNASSIGNED-CODE')
            ->assertDontSee('INDIVIDUAL-CODE');
    }

    public function test_bulk_group_blind_codes_reports_when_no_assigned_contests_are_available(): void
    {
        $registrar = User::factory()->create();
        $registrar->assignRole(Role::findOrCreate('registrar', 'web'));
        $this->createContest('group', 'Unassigned Event');

        $this->actingAs($registrar)
            ->get(route('admin.registrations.print-group-blind-codes'))
            ->assertOk()
            ->assertSee('No eligible group contests are available')
            ->assertDontSee('onclick="window.print()"', false);
    }

    public function test_bulk_print_limits_registrars_to_assigned_contests_and_validates_phase(): void
    {
        $this->get(route('admin.registrations.print-batch', ['contest_type' => 'group', 'phase' => 1]))
            ->assertRedirect(route('login'));

        $registrar = User::factory()->create();
        $registrar->assignRole(Role::findOrCreate('registrar', 'web'));
        $assigned = $this->createContest('group', 'Assigned Group');
        $unassigned = $this->createContest('group', 'Unassigned Group');
        $assigned->registrars()->attach($registrar);
        $division = Division::factory()->create();
        Contestant::factory()->for($assigned)->for($division)->create(['full_name' => 'Assigned Entry']);
        Contestant::factory()->for($unassigned)->for($division)->create(['full_name' => 'Unassigned Entry']);

        $this->actingAs($registrar)
            ->get(route('admin.registrations.print-batch', ['contest_type' => 'group', 'phase' => 1]))
            ->assertOk()
            ->assertSee('Assigned Entry')
            ->assertSee('CODE NOT AVAILABLE')
            ->assertDontSee('Unassigned Entry');
        $this->assertDatabaseHas('print_logs', ['contest_id' => $assigned->id, 'user_id' => $registrar->id]);
        $this->assertDatabaseMissing('print_logs', ['contest_id' => $unassigned->id]);

        $this->from(route('admin.registrations.index'))
            ->get(route('admin.registrations.print-batch', ['contest_type' => 'group', 'phase' => 2]))
            ->assertSessionHasErrors('phase');
    }

    public function test_bulk_print_school_paper_phase_one_and_individual_phase_three_without_validation(): void
    {
        $admin = $this->admin();
        $paper = $this->createContest('school_paper', 'School Paper Event');
        $individual = $this->createContest('individual', 'Unverified Event');
        $entry = Contestant::factory()->for($paper)->create(['full_name' => 'School Paper Learner']);
        PhaseCode::factory()->create([
            'contest_id' => $paper->id,
            'contestant_id' => $entry->id,
            'phase' => 1,
            'code' => 'PAPER-PHASE-ONE',
        ]);
        $individualEntry = Contestant::factory()->for($individual)->create([
            'full_name' => 'Individual Phase Three Learner',
        ]);
        PhaseCode::factory()->create([
            'contest_id' => $individual->id,
            'contestant_id' => $individualEntry->id,
            'phase' => 3,
            'suffix' => 1,
            'code' => 'INDIVIDUAL-PHASE-THREE',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.registrations.print-batch', ['contest_type' => 'school_paper', 'phase' => 1]))
            ->assertOk()
            ->assertSee('School Paper Learner')
            ->assertSee('PAPER-PHASE-ONE')
            ->assertDontSee('Unverified Event');

        $this->get(route('admin.registrations.print-batch', ['contest_type' => 'individual', 'phase' => 3]))
            ->assertOk()
            ->assertSee('Unverified Event')
            ->assertSee('Individual Phase Three Learner')
            ->assertSee('INDIVIDUAL-PHASE-THREE')
            ->assertDontSee('Phase 2 has not been verified');
        $this->assertDatabaseHas('print_logs', ['contest_id' => $individual->id]);
    }

    public function test_school_paper_print_all_links_print_only_accessible_school_paper_contests(): void
    {
        $assigned = $this->createContest('school_paper', 'News Paper');
        $unassigned = $this->createContest('school_paper', 'Sports Paper');
        $individual = $this->createContest('individual', 'Individual Event');
        $registrar = User::factory()->create();
        $registrar->assignRole(Role::findOrCreate('registrar', 'web'));
        $assigned->registrars()->attach($registrar);
        $assignedEntry = Contestant::factory()->for($assigned)->create(['full_name' => 'Assigned Paper']);
        Contestant::factory()->for($unassigned)->create(['full_name' => 'Other Paper']);
        Contestant::factory()->for($individual)->create(['full_name' => 'Individual Entry']);
        PhaseCode::factory()->create([
            'contest_id' => $assigned->id,
            'contestant_id' => $assignedEntry->id,
            'phase' => 1,
            'code' => 'ASSIGNED-PAPER-CODE',
        ]);
        $url = route('admin.registrations.print-batch', ['contest_type' => 'school_paper', 'phase' => 1]);

        $this->actingAs($registrar);
        foreach ([route('admin.registrations.index'), route('admin.registrations.show', $assigned)] as $page) {
            $this->get($page)
                ->assertOk()
                ->assertSee('Print all school-paper registration lists')
                ->assertSee('href="'.e($url).'"', false);
        }

        $this->get($url)
            ->assertOk()
            ->assertSee('Assigned Paper')
            ->assertSee('ASSIGNED-PAPER-CODE')
            ->assertDontSee('Other Paper')
            ->assertDontSee('Individual Entry')
            ->assertViewHas('sheets', fn (array $sheets): bool => count($sheets) === 1);
        $this->assertDatabaseHas('print_logs', ['contest_id' => $assigned->id, 'user_id' => $registrar->id]);
        $this->assertDatabaseMissing('print_logs', ['contest_id' => $unassigned->id, 'user_id' => $registrar->id]);

        $this->actingAs($this->admin())->get($url)
            ->assertOk()
            ->assertSee('Assigned Paper')
            ->assertSee('Other Paper')
            ->assertDontSee('Individual Entry')
            ->assertViewHas('sheets', fn (array $sheets): bool => count($sheets) === 2);
    }

    private function createContest(string $type, string $name = 'Test Contest'): Contest
    {
        $category = ContestCategory::factory()->create([
            'name' => $name,
            'type' => $type,
        ]);

        return Contest::factory()
            ->for($category, 'category')
            ->create([
                'level' => 'Elementary',
                'language' => 'English',
            ]);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('RTWG_admin', 'web'));

        return $user;
    }

    private function validEntry(
        Division $division,
        string $fullName = 'Sample Contestant',
        ?string $schoolPaperName = null
    ): array {
        return [
            'division_id' => $division->id,
            'full_name' => $fullName,
            'gender' => 'Female',
            'school' => 'Sample School',
            'coach' => 'Sample Coach',
            'school_paper_name' => $schoolPaperName,
            'station_name' => null,
        ];
    }
}
