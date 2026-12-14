<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Contest;
use App\Models\Contestant;
use App\Models\ContestCategory;
use App\Models\Division;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RegistrationAttendanceActionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_individual_learner_can_be_marked_absent_with_a_required_reason(): void
    {
        $admin = $this->admin();
        [$contest, $division] = $this->contestWithDivision('individual');
        $entry = $this->entry($contest, $division, 'Absent Candidate');

        $this->actingAs($admin)
            ->get(route('admin.registrations.show', $contest))
            ->assertOk()
            ->assertSee('Mark absent')
            ->assertSee('Remove for replacement');

        $this->from(route('admin.registrations.show', $contest))
            ->post(route('admin.registrations.absent', [$contest, $entry]), [])
            ->assertSessionHasErrors('reason');

        $this->assertNull($entry->fresh()->absent_at);

        $this->post(route('admin.registrations.absent', [$contest, $entry]), [
            'reason' => 'Did not report to the event venue.',
        ])->assertRedirect(route('admin.registrations.show', $contest));

        $entry->refresh();
        $this->assertNotNull($entry->absent_at);
        $this->assertSame('Did not report to the event venue.', $entry->absence_reason);
        $this->assertSame($admin->id, $entry->absent_by);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'marked_learner_absent',
            'model' => Contestant::class,
            'model_id' => (string) $entry->id,
        ]);

        $this->get(route('admin.registrations.show', $contest))
            ->assertOk()
            ->assertSee('Did not report to the event venue.');
    }

    public function test_group_roster_member_can_be_marked_absent_without_marking_the_team_absent(): void
    {
        $admin = $this->admin();
        [$contest, $division] = $this->contestWithDivision('group');
        $entry = $this->entry($contest, $division, 'Team Entry');
        $member = $entry->teamMembers()->create([
            'name' => 'Team Learner',
            'role' => 'Reporter',
            'gender' => 'Female',
            'school' => 'Example School',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.registrations.show', $contest))
            ->assertOk()
            ->assertSee('Mark member absent');

        $this->post(route('admin.registrations.team-members.absent', [$contest, $entry, $member]), [
            'reason' => 'Unable to attend the group event.',
        ])
            ->assertRedirect(route('admin.registrations.show', $contest));

        $this->assertNotNull($member->fresh()->absent_at);
        $this->assertSame('Unable to attend the group event.', $member->fresh()->absence_reason);
        $this->assertNull($entry->fresh()->absent_at);

        $this->put(route('admin.registrations.update', [$contest, $entry]), [
            'registration_id' => $entry->registration_id,
            'division_id' => $division->id,
            'full_name' => $entry->full_name,
            'coach' => $entry->coach,
            'team_members' => [[
                'name' => $member->name,
                'role' => $member->role,
                'gender' => $member->gender,
                'school' => $member->school,
                'lrn' => '',
            ]],
        ])->assertRedirect(route('admin.registrations.show', $contest));

        $updatedMember = $entry->fresh()->teamMembers()->sole();
        $this->assertNotNull($updatedMember->absent_at);
        $this->assertSame('Unable to attend the group event.', $updatedMember->absence_reason);

        $this->get(route('admin.registrations.show', $contest))
            ->assertOk()
            ->assertSee('Unable to attend the group event.');
    }

    public function test_disqualification_can_replace_individual_entry_with_no_entry(): void
    {
        $admin = $this->admin();
        [$contest, $division] = $this->contestWithDivision('individual');
        $entry = $this->entry($contest, $division, 'Disqualified Candidate');

        $this->actingAs($admin)
            ->post(route('admin.registrations.disqualify-no-entry', [$contest, $entry]))
            ->assertRedirect(route('admin.registrations.show', $contest));

        $this->assertDatabaseMissing('contestants', ['id' => $entry->id]);
        $this->assertDatabaseHas('contestants', [
            'contest_id' => $contest->id,
            'division_id' => $division->id,
            'full_name' => 'NO ENTRY',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'disqualified_contestant_marked_no_entry',
            'model_id' => (string) $entry->id,
        ]);
    }

    public function test_existing_clear_action_can_remove_a_no_entry_placeholder(): void
    {
        $admin = $this->admin();
        [$contest, $division] = $this->contestWithDivision('individual');
        $this->actingAs($admin)
            ->post(route('admin.registrations.no-entry', [$contest, $division]))
            ->assertRedirect(route('admin.registrations.show', $contest));

        $placeholder = $contest->contestants()->sole();

        $this->delete(route('admin.registrations.destroy', [$contest, $placeholder]))
            ->assertRedirect(route('admin.registrations.show', $contest));

        $this->assertDatabaseMissing('contestants', ['id' => $placeholder->id]);
    }

    public function test_removal_for_replacement_requires_and_audits_directors_letter_attestation(): void
    {
        $admin = $this->admin();
        [$contest, $division] = $this->contestWithDivision('individual');
        $entry = $this->entry($contest, $division, 'Replacement Candidate');

        $this->actingAs($admin)
            ->from(route('admin.registrations.show', $contest))
            ->post(route('admin.registrations.disqualify-replacement', [$contest, $entry]), [])
            ->assertSessionHasErrors('regional_director_letter_submitted');

        $this->assertDatabaseHas('contestants', ['id' => $entry->id]);

        $this->post(route('admin.registrations.disqualify-replacement', [$contest, $entry]), [
            'regional_director_letter_submitted' => '1',
        ])->assertRedirect(route('admin.registrations.show', $contest));

        $this->assertDatabaseMissing('contestants', ['id' => $entry->id]);
        $this->assertDatabaseMissing('contestants', [
            'contest_id' => $contest->id,
            'division_id' => $division->id,
        ]);

        $audit = AuditLog::query()
            ->where('action', 'disqualified_contestant_removed_for_replacement')
            ->where('model_id', (string) $entry->id)
            ->firstOrFail();
        $this->assertTrue($audit->new['regional_director_letter_submitted']);
        $this->assertNotEmpty($audit->new['regional_director_letter_confirmed_at']);
    }

    private function contestWithDivision(string $type): array
    {
        $category = ContestCategory::factory()->create([
            'name' => $type === 'individual' ? 'News Writing' : 'Collaborative Desktop Publishing',
            'type' => $type,
        ]);
        $contest = Contest::factory()
            ->for($category, 'category')
            ->create([
                'level' => 'Elementary',
                'language' => 'English',
            ]);

        return [$contest, Division::factory()->create()];
    }

    private function entry(Contest $contest, Division $division, string $name): Contestant
    {
        return Contestant::factory()
            ->for($contest)
            ->for($division)
            ->create(['full_name' => $name]);
    }

    private function admin(): User
    {
        Role::findOrCreate('RTWG_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('RTWG_admin');

        return $admin;
    }
}
