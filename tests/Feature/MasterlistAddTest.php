<?php

namespace Tests\Feature;

use App\Models\CoachSchool;
use App\Models\Contest;
use App\Models\Contestant;
use App\Models\ContestCategory;
use App\Models\Division;
use App\Models\LearnerContestant;
use App\Models\RoleTaskOption;
use App\Models\SchoolOfficeOption;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MasterlistAddTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_adds_standalone_masterlist_records_and_can_rename_saved_roles(): void
    {
        Role::findOrCreate('super_admin', 'web');
        Role::findOrCreate('judge', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $judge = User::factory()->create();
        $judge->assignRole('judge');
        $this->actingAs($judge)->post(route('admin.reports.masterlists.store', 'coach'), ['name' => 'Coach One'])->assertForbidden();
        $this->actingAs($admin)->post(route('admin.reports.masterlists.store', 'school'), ['name' => 'New School'])->assertSessionHasNoErrors();
        $this->post(route('admin.reports.masterlists.store', 'coach'), ['name' => 'Coach One', 'school' => 'New School'])->assertSessionHasNoErrors();
        $this->post(route('admin.reports.masterlists.store', 'role'), ['name' => 'Photo Editor'])->assertSessionHasNoErrors();
        $this->post(route('admin.reports.masterlists.store', 'learner'), ['name' => 'Jane Learner', 'academy_number' => 'A-1'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('school_office_options', ['name' => 'New School']);
        $this->assertDatabaseHas('coach_schools', ['normalized_name' => 'coach one', 'school' => 'New School']);
        $this->assertDatabaseHas('role_task_options', ['normalized_name' => 'photo editor']);
        $this->assertDatabaseHas('learner_contestants', ['full_name' => 'JANE LEARNER', 'lrn' => null, 'academy_number' => 'A-1']);
        $this->get(route('admin.reports.masterlists'))->assertOk()
            ->assertSee('Add school / office')->assertSee('Add coach / adviser')->assertSee('Add role / task')->assertSee('Add learner')
            ->assertSee('JANE LEARNER')
            ->assertViewHas('masterlists', function (array $lists): bool {
                $this->assertSame(0, collect($lists['coaches'])->firstWhere('name', 'Coach One')['entry_count']);
                $this->assertSame(0, collect($lists['roles'])->firstWhere('name', 'Photo Editor')['entry_count']);

                return true;
            });
        $this->patch(route('admin.reports.masterlists.update', 'role'), ['old_name' => 'Photo Editor', 'new_name' => 'Picture Editor'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('role_task_options', ['normalized_name' => 'picture editor']);
        $this->patch(route('admin.reports.masterlists.update', 'coach'), ['old_name' => 'Coach One', 'new_name' => 'Coach Renamed'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('coach_schools', ['normalized_name' => 'coach renamed', 'school' => 'New School']);
        $this->post(route('admin.reports.masterlists.store', 'coach'), ['name' => 'coach renamed'])->assertSessionHasErrors('name');
        $this->post(route('admin.reports.masterlists.store', 'role'), ['name' => 'Two, Roles'])->assertSessionHasErrors('name');
        $this->post(route('admin.reports.masterlists.store', 'school'), ['name' => 'new school'])->assertSessionHasErrors('name');
        $this->post(route('admin.reports.masterlists.store', 'learner'), ['name' => 'Other', 'lrn' => '123'])->assertSessionHasErrors('lrn');
    }

    public function test_saved_learner_without_lrn_can_be_selected_for_individual_and_group_registrations(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $learner = LearnerContestant::create(['full_name' => 'JANE LEARNER', 'academy_number' => 'A-1']);
        CoachSchool::create(['name' => 'Coach One', 'normalized_name' => 'coach one']);
        RoleTaskOption::create(['name' => 'Picture Editor', 'normalized_name' => 'picture editor']);
        SchoolOfficeOption::create(['name' => 'Test School']);
        $individual = Contest::factory()->for(ContestCategory::factory()->create(['type' => 'individual']), 'category')->create();
        $group = Contest::factory()->for(ContestCategory::factory()->create(['type' => 'group']), 'category')->create();
        $division = Division::factory()->create();
        $this->actingAs($admin)->get(route('admin.registrations.create', $group))
            ->assertOk()->assertSee('JANE LEARNER')->assertSee('Picture Editor')->assertSee('Coach One')
            ->assertSee('<option value="Test School">', false);
        $this->post(route('admin.registrations.store', $individual), [
            'division_id' => $division->id, 'full_name' => 'JANE LEARNER', 'school' => 'Test School',
            'coach' => 'Coach One', 'learner_contestant_id' => $learner->id,
        ])->assertSessionHasNoErrors();
        $this->post(route('admin.registrations.store', $group), [
            'division_id' => $division->id, 'full_name' => 'Team', 'coach' => 'Coach One',
            'team_members' => [[
                'name' => 'JANE LEARNER', 'role' => 'Picture Editor', 'school' => 'Test School',
                'gender' => 'Female', 'learner_contestant_id' => $learner->id,
            ]],
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('contestants', ['contest_id' => $individual->id, 'learner_contestant_id' => $learner->id]);
        $team = Contestant::where('contest_id', $group->id)->firstOrFail();
        $this->assertDatabaseHas('team_members', ['contestant_id' => $team->id, 'learner_contestant_id' => $learner->id]);
        $this->assertSame(1, LearnerContestant::where('full_name', 'JANE LEARNER')->count());
    }

    public function test_unused_learner_can_be_edited_but_linked_learner_cannot(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('super_admin', 'web'));
        $learner = LearnerContestant::create(['full_name' => 'OLD NAME']);
        $other = LearnerContestant::create(['full_name' => 'OTHER', 'lrn' => '123456789012']);
        $url = route('admin.reports.masterlists.learners.update', $learner);
        $this->actingAs($admin)->patch($url, ['name' => 'New Name', 'lrn' => $other->lrn])->assertSessionHasErrors('lrn');
        $this->patch($url, ['name' => 'New Name', 'academy_number' => 'A-2'])->assertSessionHasNoErrors();
        $this->assertSame('NEW NAME', $learner->fresh()->full_name);
        $this->assertSame('A-2', $learner->fresh()->academy_number);
        $contest = Contest::factory()->for(ContestCategory::factory()->create(['type' => 'individual']), 'category')->create();
        Contestant::factory()->for($contest)->create(['learner_contestant_id' => $learner->id]);
        $this->patch($url, ['name' => 'Changed Again'])->assertSessionHasErrors('learner');
        $this->assertSame('NEW NAME', $learner->fresh()->full_name);
    }

    public function test_registrar_cannot_select_unassigned_or_mismatched_learner_profiles(): void
    {
        $registrar = User::factory()->create();
        $registrar->assignRole(Role::findOrCreate('registrar', 'web'));
        $assigned = Contest::factory()->for(ContestCategory::factory()->create(['type' => 'individual']), 'category')->create();
        $unassigned = Contest::factory()->for(ContestCategory::factory()->create(['type' => 'individual']), 'category')->create();
        $assigned->registrars()->attach($registrar);
        $private = LearnerContestant::create(['full_name' => 'PRIVATE LEARNER']);
        $available = LearnerContestant::create(['full_name' => 'AVAILABLE LEARNER']);
        Contestant::factory()->for($unassigned)->create(['learner_contestant_id' => $private->id]);
        $division = Division::factory()->create();
        $this->actingAs($registrar)->get(route('admin.registrations.create', $assigned))
            ->assertSee('AVAILABLE LEARNER')->assertDontSee('PRIVATE LEARNER');
        $payload = ['division_id' => $division->id, 'school' => 'School', 'coach' => 'Coach', 'full_name' => 'PRIVATE LEARNER', 'learner_contestant_id' => $private->id];
        $this->post(route('admin.registrations.store', $assigned), $payload)->assertSessionHasErrors('learner_contestant_id');
        $payload['learner_contestant_id'] = $available->id;
        $this->post(route('admin.registrations.store', $assigned), $payload)->assertSessionHasErrors('learner_contestant_id');
        $this->assertSame(0, $assigned->contestants()->count());
    }

    public function test_saved_roles_remain_global_when_filtered_and_can_be_merged(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('super_admin', 'web'));
        $category = ContestCategory::factory()->create(['type' => 'group']);
        $contest = Contest::factory()->for($category, 'category')->create();
        $team = Contestant::factory()->for($contest)->create();
        $member = TeamMember::factory()->for($team, 'contestant')->create(['role' => 'Writer, Reporter']);
        RoleTaskOption::create(['name' => 'Author', 'normalized_name' => 'author']);
        RoleTaskOption::create(['name' => 'Editor', 'normalized_name' => 'editor']);
        $otherCategory = ContestCategory::factory()->create(['type' => 'group']);

        $response = $this->actingAs($admin)->get(route('admin.reports.masterlists', ['role_category_id' => $otherCategory->id]))->assertOk();
        $this->assertSame(['Author', 'Editor'], collect($response->viewData('masterlists')['roles'])->pluck('name')->all());
        $this->patch(route('admin.reports.masterlists.roles.merge'), [
            'roles' => ['Author', 'Writer'], 'canonical_name' => 'Editor', 'role_category_id' => $otherCategory->id,
        ])->assertSessionHasNoErrors();
        $this->assertSame('Editor, Reporter', $member->fresh()->role);
        $this->assertDatabaseMissing('role_task_options', ['normalized_name' => 'author']);
        $this->assertSame(1, RoleTaskOption::where('normalized_name', 'editor')->count());
    }

    public function test_group_edits_preserve_existing_members_and_reject_identity_replacement(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('super_admin', 'web'));
        $contest = Contest::factory()->for(ContestCategory::factory()->create(['type' => 'group']), 'category')->create();
        $team = Contestant::factory()->for($contest)->create(['coach' => 'Coach']);
        $existing = TeamMember::factory()->for($team, 'contestant')->create([
            'name' => 'EXISTING LEARNER', 'learner_contestant_id' => null, 'gender' => 'Female', 'school' => 'School', 'role' => 'Writer',
        ]);
        $selected = LearnerContestant::create(['full_name' => 'NEW LEARNER']);
        $member = ['id' => $existing->id, 'name' => 'EXISTING LEARNER', 'role' => 'Writer', 'gender' => 'Female', 'school' => 'School'];
        $newMember = ['name' => 'NEW LEARNER', 'role' => 'Editor', 'gender' => 'Female', 'school' => 'School', 'learner_contestant_id' => $selected->id];
        $payload = ['division_id' => $team->division_id, 'full_name' => $team->full_name, 'coach' => 'Coach', 'team_members' => [$member, $newMember]];
        $url = route('admin.registrations.update', [$contest, $team]);
        $this->actingAs($admin)->put($url, $payload)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('team_members', ['contestant_id' => $team->id, 'name' => 'NEW LEARNER', 'learner_contestant_id' => $selected->id]);
        $current = $team->teamMembers()->where('name', 'EXISTING LEARNER')->firstOrFail();
        $replacement = LearnerContestant::create(['full_name' => 'EXISTING LEARNER']);
        $member['id'] = $current->id;
        $member['learner_contestant_id'] = $replacement->id;
        $payload['team_members'] = [$member];
        $this->put($url, $payload)->assertSessionHasErrors('team_members');
        $this->assertNull($current->fresh()->learner_contestant_id);
        $this->assertSame(2, $team->teamMembers()->count());
    }

    public function test_only_unused_coaches_can_be_removed(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('super_admin', 'web'));
        CoachSchool::create(['name' => 'Available Coach', 'normalized_name' => 'available coach', 'school' => 'School']);
        CoachSchool::create(['name' => 'Used Coach', 'normalized_name' => 'used coach']);
        Contestant::factory()->create(['coach' => 'Other Coach; Used Coach']);
        $url = route('admin.reports.masterlists.coaches.remove');
        $this->actingAs($admin)->get(route('admin.reports.masterlists'))
            ->assertSee('Show school breakdown')->assertSee('Remove unused coach');
        $this->delete($url, ['name' => 'Used Coach'])->assertSessionHasErrors('name');
        $this->assertDatabaseHas('coach_schools', ['normalized_name' => 'used coach']);
        $this->delete($url, ['name' => 'Available Coach'])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('coach_schools', ['normalized_name' => 'available coach']);
    }
}
