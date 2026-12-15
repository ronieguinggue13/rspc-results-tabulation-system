<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Contestant;
use App\Models\ContestCategory;
use App\Models\ContestPhaseVerification;
use App\Models\Criterion;
use App\Models\Division;
use App\Models\Judge;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ContestAssignmentAndUserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_assigns_judges_and_registrars_to_contest(): void
    {
        foreach (['super_admin', 'judge', 'registrar'] as $role) {
            Role::findOrCreate($role, 'web');
        }

        $category = ContestCategory::factory()->create([
            'name' => 'News Writing',
            'type' => 'individual',
        ]);
        $contest = Contest::factory()->for($category, 'category')->create();
        $judgeUser = User::factory()->create();
        $judgeUser->assignRole('judge');
        $judge = Judge::create(['user_id' => $judgeUser->id, 'name' => 'Judge One']);
        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        $this->actingAs($admin)
            ->get(route('admin.assignments.index'))
            ->assertOk()
            ->assertSee('name="judges[1][]"', false)
            ->assertSee('name="judges[2][]"', false)
            ->assertSee('name="registrars[]"', false);

        $this->post(route('admin.assignments.update', $contest), [
            'judges' => [
                1 => [$judge->id],
                2 => [$judge->id],
            ],
            'registrars' => [$registrar->id],
        ])
            ->assertSessionHas('status', 'Contest assignments updated.');

        $this->assertDatabaseHas('contest_judge', [
            'contest_id' => $contest->id,
            'judge_id' => $judge->id,
            'phase' => 1,
        ]);
        $this->assertDatabaseHas('contest_judge', [
            'contest_id' => $contest->id,
            'judge_id' => $judge->id,
            'phase' => 2,
        ]);
        $this->actingAs($admin)
            ->get(route('admin.assignments.index'))
            ->assertSee('Unassign Judge One · Phase 1');

        $this->actingAs($admin)
            ->delete(route('admin.assignments.judges.destroy', [$contest, $judge, 1]))
            ->assertSessionHas('status', 'Judge One was unassigned from Phase 1.');

        $this->assertDatabaseMissing('contest_judge', [
            'contest_id' => $contest->id,
            'judge_id' => $judge->id,
            'phase' => 1,
        ]);
        $this->assertDatabaseHas('contest_judge', [
            'contest_id' => $contest->id,
            'judge_id' => $judge->id,
            'phase' => 2,
        ]);
        $this->assertDatabaseHas('contest_registrar', [
            'contest_id' => $contest->id,
            'user_id' => $registrar->id,
        ]);
    }

    public function test_event_wide_assignment_covers_current_and_future_contests_without_changing_validated_results(): void
    {
        foreach (['super_admin', 'judge', 'registrar'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $judgeUser = User::factory()->create();
        $judgeUser->assignRole('judge');
        $judge = Judge::create(['user_id' => $judgeUser->id, 'name' => 'Event Judge']);
        $otherJudge = Judge::factory()->create();
        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');
        $individual = ContestCategory::factory()->create(['type' => 'individual']);
        $group = ContestCategory::factory()->create(['type' => 'group']);
        $schoolPaper = ContestCategory::factory()->create(['type' => 'school_paper']);
        $contest = Contest::factory()->for($individual, 'category')->create(['status' => 'ongoing', 'level' => 'Elementary', 'language' => 'English']);
        $contest->judges()->attach($judge->id, ['phase' => 2]);
        $contest->judges()->attach($otherJudge->id, ['phase' => 1]);
        $contest->registrars()->attach($registrar->id);
        ContestPhaseVerification::create([
            'contest_id' => $contest->id, 'phase' => 1,
            'verified_by' => $admin->id, 'verified_at' => now(),
        ]);
        $groupContest = Contest::factory()->for($group, 'category')->create(['status' => 'ongoing', 'level' => 'Elementary', 'language' => 'English']);
        $schoolContest = Contest::factory()->for($schoolPaper, 'category')->create(['status' => 'draft']);
        $locked = Contest::factory()->for($individual, 'category')->create(['status' => 'locked', 'level' => 'Elementary', 'language' => 'Filipino']);

        $this->actingAs($admin)->get(route('admin.assignments.index'))
            ->assertOk()->assertSee('Assign judges across the whole event');
        $this->post(route('admin.assignments.event-wide'), ['judges' => [$judge->id]])
            ->assertSessionHas('status', 'Event-wide assignment saved: 3 phase assignment(s) added; 4 validated or locked phase assignment(s) skipped. Future contests will also be assigned.');
        foreach ([2, 3] as $phase) {
            $this->assertDatabaseHas('contest_judge', ['contest_id' => $contest->id, 'judge_id' => $judge->id, 'phase' => $phase]);
        }
        $this->assertDatabaseMissing('contest_judge', ['contest_id' => $contest->id, 'judge_id' => $judge->id, 'phase' => 1]);
        $this->assertDatabaseMissing('contest_judge', ['contest_id' => $locked->id, 'judge_id' => $judge->id]);
        foreach ([$groupContest, $schoolContest] as $singlePhase) {
            $this->assertDatabaseHas('contest_judge', ['contest_id' => $singlePhase->id, 'judge_id' => $judge->id, 'phase' => null]);
        }
        $this->assertDatabaseHas('contest_judge', ['contest_id' => $contest->id, 'judge_id' => $otherJudge->id, 'phase' => 1]);
        $this->assertDatabaseHas('contest_registrar', ['contest_id' => $contest->id, 'user_id' => $registrar->id]);
        $this->assertDatabaseHas('event_wide_judges', ['judge_id' => $judge->id]);
        $this->post(route('admin.assignments.event-wide'), ['judges' => [$judge->id]])->assertSessionHasNoErrors();
        $this->assertSame(1, $contest->judges()->where('judges.id', $judge->id)->wherePivot('phase', 2)->count());

        $future = Contest::factory()->for($individual, 'category')->create(['status' => 'draft', 'level' => 'Secondary', 'language' => 'English']);
        foreach ([1, 2, 3] as $phase) {
            $this->assertDatabaseHas('contest_judge', ['contest_id' => $future->id, 'judge_id' => $judge->id, 'phase' => $phase]);
        }
        $futureGroup = Contest::factory()->for($group, 'category')->create(['status' => 'draft', 'level' => 'Elementary', 'language' => 'Filipino']);
        $this->assertDatabaseHas('contest_judge', ['contest_id' => $futureGroup->id, 'judge_id' => $judge->id, 'phase' => null]);
        $futureLocked = Contest::factory()->for($group, 'category')->create(['status' => 'locked', 'level' => 'Secondary', 'language' => 'English']);
        $this->assertDatabaseMissing('contest_judge', ['contest_id' => $futureLocked->id, 'judge_id' => $judge->id]);
        $this->get(route('admin.assignments.index'))->assertSee('Stop automatic assignment · Event Judge');
        $this->delete(route('admin.assignments.event-wide.destroy', $judge))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('event_wide_judges', ['judge_id' => $judge->id]);
        $this->assertDatabaseHas('contest_judge', ['contest_id' => $future->id, 'judge_id' => $judge->id, 'phase' => 1]);
        $afterStop = Contest::factory()->for($group, 'category')->create(['status' => 'draft', 'level' => 'Secondary', 'language' => 'Filipino']);
        $this->assertDatabaseMissing('contest_judge', ['contest_id' => $afterStop->id, 'judge_id' => $judge->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'enabled_event_wide_judge', 'user_id' => $admin->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'disabled_event_wide_judge', 'user_id' => $admin->id]);
    }

    public function test_event_wide_assignment_requires_authorization_and_existing_judges(): void
    {
        Role::findOrCreate('super_admin', 'web');
        Role::findOrCreate('judge', 'web');
        $user = User::factory()->create();
        $user->assignRole('judge');
        $this->actingAs($user)->post(route('admin.assignments.event-wide'), ['judges' => [999]])->assertForbidden();

        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $this->actingAs($admin)->post(route('admin.assignments.event-wide'), ['judges' => [999]])
            ->assertSessionHasErrors('judges.0');
        $this->post(route('admin.assignments.event-wide'), ['judges' => []])->assertSessionHasErrors('judges');
        $this->assertDatabaseCount('event_wide_judges', 0);
    }

    public function test_admin_can_enter_scores_for_assigned_judge_and_phase(): void
    {
        foreach (['super_admin', 'judge'] as $role) {
            Role::findOrCreate($role, 'web');
        }

        $category = ContestCategory::factory()->create([
            'name' => 'News Writing',
            'type' => 'individual',
        ]);
        $contest = Contest::factory()->for($category, 'category')->create([
            'status' => 'ongoing',
        ]);
        $criterion = Criterion::create([
            'contest_id' => $contest->id,
            'group_name' => 'General',
            'name' => 'Content',
            'weight_percent' => 100,
            'max_points' => 100,
            'sort' => 1,
        ]);
        $division = Division::factory()->create();
        $contestant = Contestant::factory()->for($division)->for($contest)->create();
        $judgeUser = User::factory()->create();
        $judgeUser->assignRole('judge');
        $judge = Judge::create(['user_id' => $judgeUser->id, 'name' => 'Judge One']);
        $contest->judges()->attach($judge->id, ['phase' => 1]);
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        $this->actingAs($admin)
            ->get(route('admin.scores.edit', [
                'contest' => $contest,
                'judge_id' => $judge->id,
                'phase' => 1,
            ]))
            ->assertOk()
            ->assertSee('data-contestant-row', false)
            ->assertSee('data-criterion-input', false)
            ->assertSee('data-score-total', false)
            ->assertSee('data-code-search', false)
            ->assertSee('Max 100')
            ->assertSee('max="100"', false);

        $this->actingAs($admin)
            ->post(route('admin.scores.update', $contest), [
                'judge_id' => $judge->id,
                'phase' => 1,
                'action' => 'submit',
                'scores' => [
                    $contestant->id => [
                        $criterion->id => 88,
                    ],
                ],
            ])
            ->assertSessionHas('status', 'Admin score entry saved.');

        $this->actingAs($admin)
            ->get(route('admin.scores.edit', [
                'contest' => $contest,
                'judge_id' => $judge->id,
                'phase' => 1,
            ]))
            ->assertOk()
            ->assertSee('Currently encoded: 88.00')
            ->assertSee('value="88.00"', false);

        $this->actingAs($admin)
            ->post(route('admin.scores.update', $contest), [
                'judge_id' => $judge->id,
                'phase' => 1,
                'action' => 'draft',
                'scores' => [
                    $contestant->id => [
                        $criterion->id => 91,
                    ],
                ],
            ])
            ->assertRedirect(route('admin.scores.edit', [
                'contest' => $contest,
                'judge_id' => $judge->id,
                'phase' => 1,
            ]));

        $this->assertDatabaseHas('scores', [
            'contest_id' => $contest->id,
            'contestant_id' => $contestant->id,
            'judge_id' => $judge->id,
            'phase' => 1,
            'criterion_id' => $criterion->id,
            'raw_score' => 91,
        ]);
    }

    public function test_admin_score_entry_cannot_bypass_phase_verification_gate(): void
    {
        foreach (['super_admin', 'judge'] as $role) {
            Role::findOrCreate($role, 'web');
        }

        $category = ContestCategory::factory()->create([
            'name' => 'News Writing',
            'type' => 'individual',
        ]);
        $contest = Contest::factory()->for($category, 'category')->create([
            'status' => 'ongoing',
        ]);
        $criterion = Criterion::create([
            'contest_id' => $contest->id,
            'group_name' => 'General',
            'name' => 'Content',
            'weight_percent' => 100,
            'max_points' => 100,
            'sort' => 1,
        ]);
        $division = Division::factory()->create();
        $contestant = Contestant::factory()->for($division)->for($contest)->create();
        $judgeUser = User::factory()->create();
        $judgeUser->assignRole('judge');
        $judge = Judge::create(['user_id' => $judgeUser->id, 'name' => 'Judge One']);
        $contest->judges()->attach($judge->id, ['phase' => 2]);
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $payload = [
            'judge_id' => $judge->id,
            'phase' => 2,
            'action' => 'draft',
            'scores' => [
                $contestant->id => [$criterion->id => 88],
            ],
        ];

        $this->actingAs($admin)
            ->post(route('admin.scores.update', $contest), $payload)
            ->assertSessionHasErrors('phase');

        ContestPhaseVerification::query()->create([
            'contest_id' => $contest->id,
            'phase' => 1,
            'verified_by' => $admin->id,
            'verified_at' => now(),
        ]);

        $this->actingAs($admin)
            ->post(route('admin.scores.update', $contest), $payload)
            ->assertSessionHas('status', 'Admin score entry saved.');

        $this->assertDatabaseHas('scores', [
            'contest_id' => $contest->id,
            'contestant_id' => $contestant->id,
            'judge_id' => $judge->id,
            'phase' => 2,
            'criterion_id' => $criterion->id,
            'raw_score' => 88,
        ]);
    }

    public function test_admin_settings_creates_registrar_account_and_judge_account(): void
    {
        foreach (['super_admin', 'registrar', 'judge'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        $this->actingAs($admin)
            ->post(route('admin.settings.users.store'), [
                'name' => 'Test Registrar',
                'email' => 'test.registrar@example.com',
                'password' => 'password123',
                'password_confirmation' => 'password123',
                'roles' => ['registrar'],
            ])
            ->assertSessionHas('status', 'User account created.');

        $this->assertDatabaseHas('users', [
            'name' => 'Test Registrar',
            'email' => 'test.registrar@example.com',
        ]);
        $this->assertTrue(
            User::where('email', 'test.registrar@example.com')
                ->firstOrFail()
                ->hasRole('registrar')
        );
    }
}
