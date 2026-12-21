<?php

namespace Tests\Feature;

use App\Models\CoachSchool;
use App\Models\Contest;
use App\Models\Contestant;
use App\Models\ContestCategory;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\AcademyAttendanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CoachSchoolTest extends TestCase
{
    use RefreshDatabase;

    public function test_coach_school_is_global_and_independent_from_team_members(): void
    {
        Role::findOrCreate('super_admin', 'web');
        Role::findOrCreate('registrar', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');
        $unassigned = User::factory()->create();
        $unassigned->assignRole('registrar');
        $category = ContestCategory::factory()->create(['type' => 'group']);
        $contest = Contest::factory()->for($category, 'category')->create();
        $contest->registrars()->attach($registrar);
        $team = Contestant::factory()->for($contest)->create(['school' => 'Team School', 'coach' => 'Coach One; Coach Two']);
        $first = TeamMember::factory()->for($team, 'contestant')->create(['school' => 'Member School A']);
        $second = TeamMember::factory()->for($team, 'contestant')->create(['school' => 'Member School B']);
        $other = Contestant::factory()->for($contest)->create(['school' => 'Another Team School', 'coach' => 'coach one']);
        $url = route('admin.registrations.coach-schools.update', [$contest, $team]);
        $input = ['name' => 'Coach One', 'school' => 'Coach School', 'expected_school' => 'Team School'];
        $this->actingAs($unassigned)->patch($url, $input)->assertNotFound();
        $this->actingAs($registrar)->get(route('admin.registrations.show', $contest))->assertOk()->assertSee('Coach schools');
        $this->actingAs($registrar)->get(route('admin.registrations.coach-schools.edit', [$contest, $team]))
            ->assertOk()->assertSee('Keep this school')->assertSee('Remove school');
        $this->patch($url, ['name' => 'Other Coach', 'school' => 'School', 'expected_school' => ''])->assertNotFound();
        $this->patch($url, ['name' => 'Coach One', 'school' => 'School A; School B', 'expected_school' => 'Team School'])
            ->assertSessionHasErrors('school');
        $this->patch($url, $input)->assertSessionHasNoErrors();
        $this->assertSame('Coach School', CoachSchool::where('normalized_name', 'coach one')->firstOrFail()->school);
        $this->assertSame('Team School', CoachSchool::where('normalized_name', 'coach two')->firstOrFail()->school);
        $this->assertSame('Member School A', $first->fresh()->school);
        $this->assertSame('Member School B', $second->fresh()->school);
        $this->patch($url, $input)->assertSessionHasErrors('school');
        $this->actingAs($admin)->get(route('admin.reports.masterlists'))->assertOk()
            ->assertViewHas('masterlists', function (array $lists): bool {
                $coach = collect($lists['coaches'])->first(fn (array $item): bool => strcasecmp($item['name'], 'Coach One') === 0);
                $this->assertSame(['Coach School'], $coach['schools']);
                $this->assertSame(2, $coach['entry_count']);

                return true;
            });
        $this->get(route('admin.reports.id-cards', ['contest_id' => $contest->id, 'role' => 'coach']))
            ->assertOk()->assertViewHas('cards', function (array $cards): bool {
                $this->assertSame('Coach School', collect($cards)->firstWhere('name', 'Coach One')['detail']);

                return true;
            });
        $rows = app(AcademyAttendanceService::class)->rows(collect([[
            'entry' => $team->load('division'), 'learner' => $first, 'contest' => $contest->load('category'),
        ]]), collect());
        $coach = $rows->firstWhere('name', 'ONE, COACH');
        $this->assertSame('Coach School', $coach['school']);
        $this->assertSame(app(AcademyAttendanceService::class)->coachKey($team->division_id, 'Team School', 'Coach One'), $coach['participant_key']);
        $team->update(['school' => 'Changed Team School']);
        $this->assertSame($coach['participant_key'], app(AcademyAttendanceService::class)->coachKeyForEntry($team->fresh(), 'Coach One'));
        $this->assertSame('Coach School', CoachSchool::where('normalized_name', 'coach one')->firstOrFail()->school);
        $this->patch(route('admin.reports.masterlists.coaches.school'), [
            'name' => 'Coach One', 'school' => '', 'expected_school' => 'Coach School',
        ])->assertSessionHasNoErrors();
        $this->assertNull(CoachSchool::where('normalized_name', 'coach one')->firstOrFail()->school);
        $this->assertSame('Another Team School', $other->fresh()->school);
    }

    public function test_coach_and_school_renames_preserve_assignments_and_attendance_keys(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $contest = Contest::factory()->for(ContestCategory::factory()->create(['type' => 'group']), 'category')->create();
        $team = Contestant::factory()->for($contest)->create(['school' => 'Original School', 'coach' => 'Old Coach']);
        $key = app(AcademyAttendanceService::class)->coachKeyForEntry($team, 'Old Coach');
        $this->actingAs($admin)->patch(route('admin.reports.masterlists.update', 'school'), [
            'old_name' => 'Original School', 'new_name' => 'Renamed School',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Renamed School', CoachSchool::where('normalized_name', 'old coach')->firstOrFail()->school);
        $this->assertSame($key, app(AcademyAttendanceService::class)->coachKeyForEntry($team->fresh(), 'Old Coach'));
        $this->patch(route('admin.reports.masterlists.update', 'coach'), [
            'old_name' => 'Old Coach', 'new_name' => 'New Coach',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Renamed School', CoachSchool::where('normalized_name', 'new coach')->firstOrFail()->school);
        $this->assertSame($key, app(AcademyAttendanceService::class)->coachKeyForEntry($team->fresh(), 'New Coach'));
    }

    public function test_migration_leaves_conflicting_existing_coach_schools_unassigned(): void
    {
        $category = ContestCategory::factory()->create(['type' => 'group']);
        $contest = Contest::factory()->for($category, 'category')->create();
        $first = Contestant::factory()->for($contest)->create([
            'school' => 'School A', 'coach' => 'Shared Coach; One School Coach',
        ]);
        Contestant::factory()->for($contest)->create([
            'school' => 'School B', 'coach' => 'shared coach',
        ]);
        TeamMember::factory()->for($first, 'contestant')->create(['school' => 'Unrelated Member School']);
        $migration = require database_path('migrations\\2026_12_21_000002_create_coach_schools_table.php');
        $migration->down();
        $migration->up();
        $this->assertNull(CoachSchool::where('normalized_name', 'shared coach')->firstOrFail()->school);
        $this->assertSame('School A', CoachSchool::where('normalized_name', 'one school coach')->firstOrFail()->school);
        $key = app(AcademyAttendanceService::class)->coachKeyForEntry($first->fresh(), 'Shared Coach');
        $first->update(['school' => 'Changed School']);
        $this->assertSame($key, app(AcademyAttendanceService::class)->coachKeyForEntry($first->fresh(), 'Shared Coach'));
    }
}
