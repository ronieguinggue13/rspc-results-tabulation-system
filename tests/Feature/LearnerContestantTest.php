<?php

namespace Tests\Feature;

use App\Models\AcademyLearnerFlag;
use App\Models\Contest;
use App\Models\Contestant;
use App\Models\ContestCategory;
use App\Models\Division;
use App\Models\LearnerContestant;
use App\Models\SchoolOfficeOption;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\AcademyAttendanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LearnerContestantTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_generates_new_registration_ids_and_preserves_replaced_learner_history(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $contest = $this->contest('individual');
        $division = Division::factory()->create(['code' => 'ADN']);

        $this->actingAs($admin)
            ->post(route('admin.learners.store'), $this->learnerEntry($contest, $division, [
                'full_name' => 'Previous Learner',
                'lrn' => '012345678901',
                'conference_name' => 'RSPC 2025',
            ]))
            ->assertRedirect(route('admin.learners.index'))
            ->assertSessionHas('status');

        $previousEntry = Contestant::query()->where('full_name', 'PREVIOUS LEARNER')->firstOrFail();
        $previousProfile = LearnerContestant::query()->where('lrn', '012345678901')->firstOrFail();
        $previousRegistrationId = $previousEntry->registration_id;
        $this->assertNotEmpty($previousRegistrationId);
        $this->assertSame($previousProfile->id, $previousEntry->learner_contestant_id);
        $this->assertDatabaseHas('learner_event_histories', [
            'learner_contestant_id' => $previousProfile->id,
            'conference_name' => 'RSPC 2025',
            'contest_name' => 'News Writing · Elementary · English',
            'registration_id' => $previousRegistrationId,
        ]);

        $this->delete(route('admin.registrations.destroy', [$contest, $previousEntry]))
            ->assertRedirect(route('admin.registrations.show', $contest));

        $this->post(route('admin.learners.store'), $this->learnerEntry($contest, $division, [
            'full_name' => 'Replacement Learner',
            'lrn' => '109876543210',
            'conference_name' => 'RSPC 2026',
        ]))
            ->assertRedirect(route('admin.learners.index'))
            ->assertSessionHas('status');

        $replacementEntry = Contestant::query()->where('full_name', 'REPLACEMENT LEARNER')->firstOrFail();
        $replacementProfile = LearnerContestant::query()->where('lrn', '109876543210')->firstOrFail();
        $this->assertNotSame($previousRegistrationId, $replacementEntry->registration_id);
        $this->assertDatabaseHas('learner_event_histories', [
            'learner_contestant_id' => $previousProfile->id,
            'contestant_id' => null,
            'registration_id' => $previousRegistrationId,
        ]);
        $this->assertDatabaseHas('learner_event_histories', [
            'learner_contestant_id' => $replacementProfile->id,
            'conference_name' => 'RSPC 2026',
            'registration_id' => $replacementEntry->registration_id,
        ]);

        $this->post(route('admin.learners.history.store', $replacementProfile), [
            'conference_name' => 'RSPC 2024',
            'contest_name' => 'Feature Writing',
        ])->assertRedirect(route('admin.learners.index'));

        $this->get(route('admin.learners.index'))
            ->assertOk()
            ->assertSee('PREVIOUS LEARNER')
            ->assertSee('REPLACEMENT LEARNER')
            ->assertSee('RSPC 2024')
            ->assertSee('Feature Writing')
            ->assertSee($replacementEntry->registration_id);
    }

    public function test_group_roster_members_can_be_linked_to_learner_profiles_and_event_history(): void
    {
        Role::findOrCreate('registrar', 'web');
        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');
        $contest = $this->contest('group');
        $contest->registrars()->attach($registrar);
        $division = Division::factory()->create();

        $this->actingAs($registrar)
            ->post(route('admin.registrations.store', $contest), [
                'division_id' => $division->id,
                'full_name' => 'Team Entry',
                'coach' => 'Coach Example',
                'conference_name' => 'RSPC 2026',
                'team_members' => [[
                    'name' => 'Team Learner',
                    'role' => 'Reporter',
                    'gender' => 'Female',
                    'school' => 'Example School',
                    'lrn' => '123456789012',
                ]],
            ])
            ->assertRedirect(route('admin.registrations.show', $contest));

        $member = TeamMember::query()->where('name', 'Team Learner')->firstOrFail();
        $profile = LearnerContestant::query()->where('lrn', '123456789012')->firstOrFail();
        $this->assertSame($profile->id, $member->learner_contestant_id);
        $this->assertDatabaseHas('learner_event_histories', [
            'learner_contestant_id' => $profile->id,
            'conference_name' => 'RSPC 2026',
            'contest_name' => 'Collaborative Desktop Publishing · Elementary · English',
        ]);
    }

    public function test_masterlist_edits_learner_details_without_changing_academy_identity(): void
    {
        Role::findOrCreate('super_admin', 'web');
        Role::findOrCreate('registrar', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');
        $contest = $this->contest('individual');
        $entry = Contestant::factory()->for($contest)->create(['full_name' => 'Learner']);
        $key = 'contestant:'.$entry->id;
        AcademyLearnerFlag::create(['participant_key' => $key, 'is_academy_alumnus' => true]);
        $url = route('admin.reports.masterlists.learners.details', $entry);
        $this->actingAs($registrar)->patch($url, ['academy_number' => 'A-001'])->assertForbidden();
        $this->actingAs($admin)->patch($url, ['academy_number' => 'A-001'])->assertSessionHasNoErrors();
        $entry->refresh();
        $this->assertSame($key, AcademyAttendanceService::learnerKey($entry));
        $this->assertSame('A-001', $entry->learnerContestant->academy_number);
        $this->assertNull($entry->learnerContestant->lrn);
        $this->assertDatabaseHas('academy_learner_flags', ['participant_key' => $key, 'is_academy_alumnus' => true]);
        $profileId = $entry->learner_contestant_id;
        $this->put(route('admin.registrations.update', [$contest, $entry]), [
            'division_id' => $entry->division_id, 'full_name' => 'Updated Learner',
            'school' => $entry->school, 'coach' => $entry->coach,
        ])->assertSessionHasNoErrors();
        $this->assertSame($profileId, $entry->fresh()->learner_contestant_id);
        $this->assertSame($key, AcademyAttendanceService::learnerKey($entry->fresh()));
        $this->assertSame('UPDATED LEARNER', $entry->fresh()->learnerContestant->full_name);

        $other = LearnerContestant::create(['full_name' => 'Other', 'lrn' => '123456789012']);
        $this->patch($url, ['lrn' => $other->lrn, 'academy_number' => 'A-002'])->assertSessionHasErrors('lrn');
        $this->assertSame('A-001', $entry->learnerContestant->fresh()->academy_number);
        $this->patch($url, ['lrn' => '012345678901', 'academy_number' => 'A-002'])->assertSessionHasNoErrors();
        $this->assertSame($key, AcademyAttendanceService::learnerKey($entry->fresh()));
        $this->assertSame('012345678901', $entry->fresh()->learnerContestant->lrn);
        $this->patch($url, ['academy_number' => 'A-003'])->assertSessionHasNoErrors();
        $this->assertSame('012345678901', $entry->fresh()->learnerContestant->lrn);
        $this->patch($url, ['lrn' => '012345678901'])->assertSessionHasNoErrors();
        $this->assertSame('A-003', $entry->fresh()->learnerContestant->academy_number);
        $this->get(route('admin.reports.masterlists'))->assertOk()->assertSee('A-003')->assertSee('012345678901');
    }

    public function test_academy_only_team_identity_survives_registration_edits(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $contest = $this->contest('group');
        $entry = Contestant::factory()->for($contest)->create(['coach' => 'Coach', 'school' => 'Old School']);
        $member = TeamMember::factory()->for($entry, 'contestant')->create([
            'name' => 'Old Name', 'gender' => 'Male', 'school' => 'Old School', 'role' => 'Writer',
        ]);
        $key = 'member:'.$member->id;
        $this->actingAs($admin)->patch(route('admin.reports.masterlists.learners.details', [$entry, $member]), [
            'academy_number' => 'TEAM-1',
        ])->assertSessionHasNoErrors();
        $profileId = $member->fresh()->learner_contestant_id;
        $this->put(route('admin.registrations.update', [$contest, $entry]), [
            'division_id' => $entry->division_id, 'full_name' => 'Team', 'coach' => 'Coach',
            'team_members' => [[
                'id' => $member->id, 'name' => 'New Name', 'gender' => 'Female',
                'school' => 'New School', 'role' => 'Editor',
            ]],
        ])->assertSessionHasNoErrors();
        $updated = $entry->fresh()->teamMembers->sole();
        $this->assertSame($profileId, $updated->learner_contestant_id);
        $this->assertSame($key, AcademyAttendanceService::learnerKey($updated));
        $this->assertSame('TEAM-1', $updated->learnerContestant->academy_number);
        $this->assertSame('NEW NAME', $updated->learnerContestant->full_name);
        $otherEntry = Contestant::factory()->for($contest)->create();
        $otherMember = TeamMember::factory()->for($otherEntry, 'contestant')->create();
        $this->patch(route('admin.reports.masterlists.learners.details', [$entry, $otherMember]), [
            'academy_number' => 'NOT-ALLOWED',
        ])->assertNotFound();
    }

    public function test_masterlist_removal_only_deletes_unused_standalone_records(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $contest = $this->contest('individual');
        $entry = Contestant::factory()->for($contest)->create(['school' => 'Used School']);
        SchoolOfficeOption::create(['name' => 'Used School']);
        SchoolOfficeOption::create(['name' => 'Unused School']);
        $unused = LearnerContestant::create(['full_name' => 'Unused', 'lrn' => '123456789012']);
        $linked = LearnerContestant::create(['full_name' => 'Linked', 'lrn' => '123456789013']);
        $entry->update(['learner_contestant_id' => $linked->id]);
        $this->actingAs($admin)->delete(route('admin.reports.masterlists.schools.remove'), ['name' => 'Used School'])->assertSessionHasErrors('name');
        $this->delete(route('admin.reports.masterlists.schools.remove'), ['name' => 'Unused School'])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('school_office_options', ['name' => 'Unused School']);
        $this->delete(route('admin.reports.masterlists.learners.remove', $linked))->assertSessionHasErrors('learner');
        $this->delete(route('admin.reports.masterlists.learners.remove', $unused))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('learner_contestants', ['id' => $unused->id]);
        $this->assertDatabaseHas('contestants', ['id' => $entry->id, 'school' => 'Used School']);
    }

    private function contest(string $type): Contest
    {
        $category = ContestCategory::factory()->create([
            'name' => $type === 'individual' ? 'News Writing' : 'Collaborative Desktop Publishing',
            'type' => $type,
        ]);

        return Contest::factory()->for($category, 'category')->create([
            'level' => 'Elementary',
            'language' => 'English',
        ]);
    }

    private function learnerEntry(Contest $contest, Division $division, array $overrides = []): array
    {
        return array_merge([
            'contest_id' => $contest->id,
            'division_id' => $division->id,
            'full_name' => 'Test Learner',
            'lrn' => '123456789000',
            'conference_name' => 'RSPC 2026',
            'gender' => 'Female',
            'school' => 'Example School',
            'coach' => 'Coach Example',
        ], $overrides);
    }
}
