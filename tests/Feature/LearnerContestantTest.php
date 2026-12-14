<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Contestant;
use App\Models\ContestCategory;
use App\Models\Division;
use App\Models\LearnerContestant;
use App\Models\TeamMember;
use App\Models\User;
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
