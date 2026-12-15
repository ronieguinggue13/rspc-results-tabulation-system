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
