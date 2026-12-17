<?php

namespace Tests\Feature;

use App\Exports\JudgeScoreSheetExport;
use App\Models\Contest;
use App\Models\Contestant;
use App\Models\ContestCategory;
use App\Models\ContestPhaseVerification;
use App\Models\Criterion;
use App\Models\Division;
use App\Models\Judge;
use App\Models\JudgeScoreComponent;
use App\Models\JudgeScoreSheet;
use App\Models\PhaseCode;
use App\Models\Score;
use App\Models\User;
use App\Services\Tabulation\ContestTabulationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class JudgeScoreSheetTest extends TestCase
{
    use RefreshDatabase;

    public function test_tv_score_entry_and_registration_lists_use_the_current_phase_code(): void
    {
        Role::findOrCreate('judge', 'web');
        Role::findOrCreate('super_admin', 'web');
        $category = ContestCategory::factory()->create(['name' => 'TV Script Writing & Broadcasting', 'type' => 'group']);
        $contest = Contest::factory()->for($category, 'category')->create(['status' => 'ongoing']);
        $contestant = Contestant::factory()->for($contest)->create(['pen_name' => 'OLD-TV-CODE']);
        PhaseCode::create([
            'contest_id' => $contest->id, 'contestant_id' => $contestant->id,
            'phase' => 1, 'suffix' => 7, 'code' => 'NEW-TV-CODE',
        ]);
        $criterion = Criterion::create([
            'contest_id' => $contest->id, 'group_name' => 'General', 'name' => 'Production',
            'max_points' => 100, 'weight_percent' => 100, 'sort' => 1,
        ]);
        $judgeUser = User::factory()->create();
        $judgeUser->assignRole('judge');
        $judge = Judge::factory()->create(['user_id' => $judgeUser->id]);
        $contest->judges()->attach($judge, ['phase' => null]);
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        foreach ([
            route('admin.scores.edit', ['contest' => $contest, 'judge_id' => $judge->id]),
            route('admin.tabulation.show', $contest),
            route('admin.registrations.show', ['contest' => $contest, 'search' => 'NEW-TV-CODE']),
            route('admin.registrations.print', $contest),
            route('admin.registrations.print-batch', ['contest_type' => 'group', 'phase' => 1, 'category_name' => $category->name]),
        ] as $url) {
            $this->actingAs($admin)->get($url)->assertOk()
                ->assertSee('NEW-TV-CODE')->assertDontSee('OLD-TV-CODE');
        }

        $this->actingAs($judgeUser)->get(route('judge.score-sheets.edit', $contest))
            ->assertOk()->assertSee('NEW-TV-CODE')->assertDontSee('OLD-TV-CODE');
        $this->post(route('judge.score-sheets.update', $contest), [
            'action' => 'draft', 'scores' => [$contestant->id => [$criterion->id => 85]],
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('scores', [
            'contestant_id' => $contestant->id, 'judge_id' => $judge->id, 'raw_score' => 85,
        ]);
        $this->assertSame('OLD-TV-CODE', $contestant->fresh()->pen_name);

        $second = Contestant::factory()->for($contest)->create(['pen_name' => 'ZZZ-OLD-CODE']);
        PhaseCode::create([
            'contest_id' => $contest->id, 'contestant_id' => $second->id,
            'phase' => 1, 'suffix' => 8, 'code' => 'AAA-TV-CODE',
        ]);
        Contestant::factory()->for($contest)->create(['pen_name' => 'BBB-FALLBACK']);
        $this->actingAs($admin)->get(route('admin.registrations.show', ['contest' => $contest, 'sort' => 'code']))
            ->assertOk()->assertSeeInOrder(['AAA-TV-CODE', 'BBB-FALLBACK', 'NEW-TV-CODE']);

        $response = $this->get(route('admin.tabulation.show', $contest))
            ->assertOk()->assertSee('NEW-TV-CODE')->assertSee('BBB-FALLBACK')
            ->assertDontSee('OLD-TV-CODE');
        $this->assertSame(2, substr_count($response->getContent(), 'NEW-TV-CODE'));
        $this->assertSame(2, substr_count($response->getContent(), 'BBB-FALLBACK'));
    }

    public function test_assigned_judge_saves_draft_and_submits_blind_scores(): void
    {
        $fixture = $this->createFixture();

        $this->actingAs($fixture['judge_user'])
            ->get(route('judge.score-sheets.edit', [
                'contest' => $fixture['contest'],
                'phase' => 1,
            ]))
            ->assertOk()
            ->assertSee('ADN-001-E')
            ->assertSee('data-code-search', false)
            ->assertSee('Max 100')
            ->assertDontSee($fixture['contestant']->full_name);

        $this->actingAs($fixture['judge_user'])
            ->post(route('judge.score-sheets.update', [
                'contest' => $fixture['contest'],
                'phase' => 1,
            ]), [
                'action' => 'draft',
                'scores' => [
                    $fixture['contestant']->id => [
                        $fixture['criterion']->id => 85,
                    ],
                ],
            ])
            ->assertRedirect(route('judge.score-sheets.index'))
            ->assertSessionHas('status', 'Score sheet draft saved.');

        $this->assertDatabaseHas('scores', [
            'contest_id' => $fixture['contest']->id,
            'contestant_id' => $fixture['contestant']->id,
            'judge_id' => $fixture['judge']->id,
            'phase' => 1,
            'criterion_id' => $fixture['criterion']->id,
            'raw_score' => 85,
        ]);
        $this->assertDatabaseHas('judge_score_sheets', [
            'contest_id' => $fixture['contest']->id,
            'judge_id' => $fixture['judge']->id,
            'phase' => 1,
            'status' => 'draft',
        ]);

        $this->actingAs($fixture['judge_user'])
            ->post(route('judge.score-sheets.update', [
                'contest' => $fixture['contest'],
                'phase' => 1,
            ]), [
                'action' => 'submit',
                'scores' => [
                    $fixture['contestant']->id => [
                        $fixture['criterion']->id => 90,
                    ],
                ],
            ])
            ->assertRedirect(route('judge.score-sheets.index'))
            ->assertSessionHas('status', 'Score sheet submitted and locked.');

        $this->assertDatabaseHas('judge_score_sheets', [
            'contest_id' => $fixture['contest']->id,
            'judge_id' => $fixture['judge']->id,
            'phase' => 1,
            'status' => 'submitted',
        ]);

        $this->actingAs($fixture['judge_user'])
            ->post(route('judge.score-sheets.update', [
                'contest' => $fixture['contest'],
                'phase' => 1,
            ]), [
                'action' => 'draft',
                'scores' => [
                    $fixture['contestant']->id => [
                        $fixture['criterion']->id => 50,
                    ],
                ],
            ])
            ->assertSessionHasErrors('sheet');

        $this->assertDatabaseHas('scores', [
            'contest_id' => $fixture['contest']->id,
            'judge_id' => $fixture['judge']->id,
            'raw_score' => 90,
        ]);
    }

    public function test_assigned_judge_can_score_later_phases_without_previous_verification(): void
    {
        $fixture = $this->createFixture();
        $contest = $fixture['contest'];
        $contestant = $fixture['contestant'];
        $criterion = $fixture['criterion'];
        $judge = $fixture['judge'];

        foreach ([2, 3] as $phase) {
            $contest->judges()->attach($judge->id, ['phase' => $phase]);
            PhaseCode::create([
                'contest_id' => $contest->id,
                'contestant_id' => $contestant->id,
                'phase' => $phase,
                'suffix' => 1,
                'code' => "BLIND-P{$phase}",
            ]);
        }

        $this->actingAs($fixture['judge_user'])
            ->get(route('judge.score-sheets.index'))
            ->assertOk()
            ->assertSee(route('judge.score-sheets.edit', ['contest' => $contest, 'phase' => 2]))
            ->assertSee(route('judge.score-sheets.edit', ['contest' => $contest, 'phase' => 3]))
            ->assertDontSee('Waiting for Phase');

        foreach ([2 => 'draft', 3 => 'submit'] as $phase => $action) {
            $this->get(route('judge.score-sheets.edit', ['contest' => $contest, 'phase' => $phase]))
                ->assertOk()->assertSee("BLIND-P{$phase}")->assertDontSee($contestant->full_name);
            $this->post(route('judge.score-sheets.update', ['contest' => $contest, 'phase' => $phase]), [
                'action' => $action,
                'scores' => [$contestant->id => [$criterion->id => 80 + $phase]],
            ])->assertSessionHasNoErrors();
            $this->assertDatabaseHas('scores', [
                'contest_id' => $contest->id, 'contestant_id' => $contestant->id,
                'judge_id' => $judge->id, 'phase' => $phase, 'raw_score' => 80 + $phase,
            ]);
        }
        $this->assertDatabaseCount('contest_phase_verifications', 0);

        ContestPhaseVerification::create([
            'contest_id' => $contest->id,
            'phase' => 2,
            'verified_by' => User::factory()->create()->id,
            'verified_at' => now(),
        ]);
        $this->get(route('judge.score-sheets.edit', ['contest' => $contest, 'phase' => 2]))->assertForbidden();
        $this->post(route('judge.score-sheets.update', ['contest' => $contest, 'phase' => 2]), [
            'action' => 'draft', 'scores' => [$contestant->id => [$criterion->id => 10]],
        ])->assertForbidden();

        $contest->update(['status' => 'locked']);
        $this->get(route('judge.score-sheets.edit', ['contest' => $contest, 'phase' => 3]))->assertForbidden();
        $this->assertDatabaseHas('scores', [
            'contest_id' => $contest->id, 'judge_id' => $judge->id, 'phase' => 2, 'raw_score' => 82,
        ]);
    }

    public function test_no_entry_is_not_scored_on_individual_or_group_sheets(): void
    {
        $fixture = $this->createFixture();
        $placeholder = Contestant::factory()->for($fixture['contest'])->create([
            'full_name' => 'NO ENTRY', 'pen_name' => 'PLACEHOLDER-CODE',
        ]);
        $url = route('judge.score-sheets.update', ['contest' => $fixture['contest'], 'phase' => 1]);
        $this->actingAs($fixture['judge_user'])
            ->get(route('judge.score-sheets.edit', ['contest' => $fixture['contest'], 'phase' => 1]))
            ->assertOk()->assertDontSee('PLACEHOLDER-CODE');
        $this->post($url, [
            'action' => 'submit',
            'scores' => [
                $fixture['contestant']->id => [$fixture['criterion']->id => 0],
                $placeholder->id => [$fixture['criterion']->id => 90],
            ],
        ])->assertSessionHasErrors('scores');
        $this->post($url, [
            'action' => 'submit',
            'scores' => [$fixture['contestant']->id => [$fixture['criterion']->id => 0]],
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('scores', ['contestant_id' => $placeholder->id]);

        $group = Contest::factory()->for(ContestCategory::factory()->create(['type' => 'group']), 'category')->create();
        $team = Contestant::factory()->for($group)->create();
        $emptyTeam = Contestant::factory()->for($group)->create(['full_name' => 'NO ENTRY', 'pen_name' => 'EMPTY-TEAM']);
        $criterion = Criterion::create([
            'contest_id' => $group->id, 'group_name' => 'General', 'name' => 'Content',
            'weight_percent' => 100, 'max_points' => 100, 'sort' => 1,
        ]);
        $group->judges()->attach($fixture['judge']);
        $this->get(route('judge.score-sheets.edit', $group))->assertOk()->assertDontSee('EMPTY-TEAM');
        $this->assertCount(1, (new JudgeScoreSheetExport($group, $fixture['judge'], null))->collection());
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $this->actingAs($admin)->get(route('admin.scores.edit', ['contest' => $group, 'judge_id' => $fixture['judge']->id]))
            ->assertOk()->assertDontSee('EMPTY-TEAM');
        $this->actingAs($fixture['judge_user']);
        $this->post(route('judge.score-sheets.update', $group), [
            'action' => 'submit', 'scores' => [$team->id => [$criterion->id => 75]],
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('scores', ['contestant_id' => $emptyTeam->id]);
    }

    public function test_submit_requires_all_scores_and_rejects_out_of_range_values(): void
    {
        $fixture = $this->createFixture();

        $this->actingAs($fixture['judge_user'])
            ->post(route('judge.score-sheets.update', [
                'contest' => $fixture['contest'],
                'phase' => 1,
            ]), [
                'action' => 'submit',
                'scores' => [
                    $fixture['contestant']->id => [
                        $fixture['criterion']->id => 101,
                    ],
                ],
            ])
            ->assertSessionHasErrors("scores.{$fixture['contestant']->id}.{$fixture['criterion']->id}");

        $this->assertDatabaseCount('scores', 0);
    }

    public function test_former_weights_become_max_scores_and_scores_are_added_directly(): void
    {
        $fixture = $this->createFixture();

        $maxScoreMigration = require database_path('migrations/2026_12_15_000004_convert_criterion_weights_to_max_scores.php');
        $maxScoreMigration->down();
        $fixture['criterion']->update([
            'weight_percent' => 50,
            'max_points' => 100,
        ]);

        DB::table('scores')->insert([
            'contest_id' => $fixture['contest']->id,
            'contestant_id' => $fixture['contestant']->id,
            'judge_id' => $fixture['judge']->id,
            'phase' => 1,
            'criterion_id' => $fixture['criterion']->id,
            'raw_score' => 80,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $scoreMigration = require database_path('migrations/2026_12_15_000003_rescale_scores_to_criterion_weights.php');
        $scoreMigration->up();
        $maxScoreMigration->up();

        $this->assertDatabaseHas('scores', [
            'contest_id' => $fixture['contest']->id,
            'criterion_id' => $fixture['criterion']->id,
            'raw_score' => 40,
        ]);
        $this->assertDatabaseHas('criteria', [
            'id' => $fixture['criterion']->id,
            'max_points' => 50,
        ]);

        $this->actingAs($fixture['judge_user'])
            ->get(route('judge.score-sheets.edit', [
                'contest' => $fixture['contest'],
                'phase' => 1,
            ]))
            ->assertOk()
            ->assertSee('max="50"', false);

        $this->actingAs($fixture['judge_user'])
            ->post(route('judge.score-sheets.update', [
                'contest' => $fixture['contest'],
                'phase' => 1,
            ]), [
                'action' => 'draft',
                'scores' => [
                    $fixture['contestant']->id => [
                        $fixture['criterion']->id => 51,
                    ],
                ],
            ])
            ->assertSessionHasErrors("scores.{$fixture['contestant']->id}.{$fixture['criterion']->id}");

        $maxScoreMigration->down();
        $scoreMigration->down();

        $this->assertDatabaseHas('scores', [
            'contest_id' => $fixture['contest']->id,
            'criterion_id' => $fixture['criterion']->id,
            'raw_score' => 80,
        ]);
        $this->assertDatabaseHas('criteria', [
            'id' => $fixture['criterion']->id,
            'max_points' => 100,
        ]);
    }

    public function test_judge_cannot_open_an_unassigned_phase(): void
    {
        $fixture = $this->createFixture();

        $this->actingAs($fixture['other_user'])
            ->get(route('judge.score-sheets.edit', [
                'contest' => $fixture['contest'],
                'phase' => 1,
            ]))
            ->assertForbidden();
    }

    public function test_publishing_section_scores_preserve_legacy_validate_and_tabulate_exact_average(): void
    {
        Role::findOrCreate('judge', 'web');
        Role::findOrCreate('super_admin', 'web');
        $category = ContestCategory::factory()->create(['name' => 'Collaborative Desktop Publishing', 'type' => 'group']);
        $contest = Contest::factory()->for($category, 'category')->create(['status' => 'ongoing']);
        $contestant = Contestant::factory()->for(Division::factory())->for($contest)->create();
        $criteria = collect(['Content' => 50, 'Technical' => 40, 'Ethics' => 10])->map(
            fn ($maximum, $name) => Criterion::create([
                'contest_id' => $contest->id, 'group_name' => 'General', 'name' => $name, 'max_points' => $maximum,
                'weight_percent' => $maximum, 'sort' => match ($name) {'Content' => 1, 'Technical' => 2, default => 3},
            ])
        );
        $user = User::factory()->create();
        $user->assignRole('judge');
        $judge = Judge::factory()->create(['user_id' => $user->id]);
        $contest->judges()->attach($judge, ['phase' => null]);
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        JudgeScoreSheet::create(['contest_id' => $contest->id, 'judge_id' => $judge->id, 'status' => 'draft']);
        foreach ($criteria as $criterion) {
            Score::create([
                'contest_id' => $contest->id, 'contestant_id' => $contestant->id,
                'judge_id' => $judge->id, 'criterion_id' => $criterion->id, 'raw_score' => 1,
            ]);
        }

        $judgeEdit = route('judge.score-sheets.edit', $contest);
        $judgeUpdate = route('judge.score-sheets.update', $contest);
        $this->actingAs($user)->get($judgeEdit)->assertOk()
            ->assertSeeInOrder(['News', 'Content', 'Technical', 'Ethics', 'Editorial', 'Feature', 'Sports'])
            ->assertSee('Existing combined score: 1.00');
        $this->post($judgeUpdate, ['action' => 'submit'])->assertSessionHasNoErrors();
        $this->assertEquals(3, Score::where('contest_id', $contest->id)->sum('raw_score'));
        $this->assertDatabaseCount('judge_score_components', 0);

        $adminUpdate = route('admin.scores.update', $contest);
        $components = [$contestant->id => $criteria->mapWithKeys(
            fn ($criterion) => [$criterion->id => [1 => '0.01', 2 => '0', 3 => '0', 4 => '0']]
        )->all()];
        $partial = $components;
        $partial[$contestant->id][$criteria['Content']->id][4] = null;
        $this->actingAs($admin)->get(route('admin.scores.edit', ['contest' => $contest, 'judge_id' => $judge->id]))
            ->assertOk()->assertSeeInOrder(['News', 'Content', 'Technical', 'Ethics', 'Editorial', 'Feature', 'Sports']);
        $this->post($adminUpdate, ['judge_id' => $judge->id, 'action' => 'submit', 'components' => $partial])
            ->assertSessionHasErrors("components.{$contestant->id}.{$criteria['Content']->id}");
        $tooHigh = $components;
        $tooHigh[$contestant->id][$criteria['Content']->id][1] = 51;
        $this->post($adminUpdate, ['judge_id' => $judge->id, 'action' => 'submit', 'components' => $tooHigh])
            ->assertSessionHasErrors("components.{$contestant->id}.{$criteria['Content']->id}.1");
        $tooPrecise = $components;
        $tooPrecise[$contestant->id][$criteria['Content']->id][1] = '0.001';
        $this->post($adminUpdate, ['judge_id' => $judge->id, 'action' => 'submit', 'components' => $tooPrecise])
            ->assertSessionHasErrors("components.{$contestant->id}.{$criteria['Content']->id}.1");
        $this->post($adminUpdate, ['judge_id' => $judge->id, 'action' => 'draft', 'components' => $partial])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('scores', [
            'contestant_id' => $contestant->id, 'criterion_id' => $criteria['Content']->id, 'raw_score' => 1,
        ]);
        $this->actingAs($user)->get($judgeEdit)->assertOk()->assertSee('Last saved combined score: 1.00');
        $this->post($judgeUpdate, ['action' => 'submit', 'components' => $components])
            ->assertSessionHasNoErrors();
        $this->actingAs($admin)->post($adminUpdate, ['judge_id' => $judge->id, 'action' => 'submit', 'components' => $components])
            ->assertSessionHasNoErrors();
        foreach ($criteria as $criterion) {
            $this->assertDatabaseHas('scores', [
                'contestant_id' => $contestant->id, 'criterion_id' => $criterion->id, 'raw_score' => 0.0025,
            ]);
        }
        $this->assertSame('0.0025', (new JudgeScoreSheetExport($contest, $judge, null))->collection()->first()['Content']);
        $preview = app(ContestTabulationService::class)->previewGroup($contest);
        $this->assertSame(0.01, $preview['judgeTotals'][$judge->id][$contestant->id]);
        $this->get(route('admin.tabulation.show', $contest))->assertOk()->assertSee('0.01');
    }

    public function test_broadcast_components_save_drafts_validate_and_average_for_both_entry_roles(): void
    {
        Role::findOrCreate('judge', 'web');
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create(['name' => 'Admin Encoder']);
        $admin->assignRole('super_admin');

        foreach ([
            ['Radio Script Writing & Broadcasting', 'News Presenter'],
            ['TV Script Writing & Broadcasting', 'Reporter'],
        ] as [$categoryName, $presenterName]) {
            $category = ContestCategory::factory()->create(['name' => $categoryName, 'type' => 'group']);
            $contest = Contest::factory()->for($category, 'category')->create(['status' => 'ongoing']);
            $contestant = Contestant::factory()->for(Division::factory())->for($contest)->create();
            $anchor = Criterion::create([
                'contest_id' => $contest->id, 'group_name' => 'Delivery', 'name' => 'Anchor', 'max_points' => 15, 'weight_percent' => 15, 'sort' => 1,
            ]);
            $presenter = Criterion::create([
                'contest_id' => $contest->id, 'group_name' => 'Delivery', 'name' => $presenterName, 'max_points' => 10, 'weight_percent' => 10, 'sort' => 2,
            ]);
            $user = User::factory()->create(['name' => 'Judge Encoder']);
            $user->assignRole('judge');
            $judge = Judge::factory()->create(['user_id' => $user->id]);
            $contest->judges()->attach($judge->id, ['phase' => null]);
            $route = route('judge.score-sheets.update', ['contest' => $contest]);
            $partial = [$contestant->id => [$anchor->id => [1 => 14, 2 => null]]];

            $this->actingAs($user)->get(route('judge.score-sheets.edit', ['contest' => $contest]))
                ->assertOk()->assertSee('Anchor 1')->assertSee($presenterName.' 3')
                ->assertSee($presenterName.' 4 (Max 10; optional)');
            $this->post($route, ['action' => 'draft', 'components' => $partial])
                ->assertSessionHasNoErrors();
            $this->assertDatabaseHas('judge_score_components', [
                'contestant_id' => $contestant->id, 'criterion_id' => $anchor->id, 'position' => 1, 'raw_score' => 14,
            ]);
            $this->assertDatabaseMissing('scores', ['contestant_id' => $contestant->id]);
            $this->get(route('judge.score-sheets.edit', ['contest' => $contest]))
                ->assertOk()->assertSee('value="14.00"', false);
            $this->post($route, ['action' => 'submit', 'components' => $partial])
                ->assertSessionHasErrors("components.{$contestant->id}.{$anchor->id}");

            $full = [$contestant->id => [
                $anchor->id => [1 => 14, 2 => 12],
                $presenter->id => [1 => 9, 2 => 8, 3 => 7],
            ]];
            $missingRequired = $full;
            $missingRequired[$contestant->id][$presenter->id][2] = null;
            $missingRequired[$contestant->id][$presenter->id][4] = 4;
            $this->post($route, ['action' => 'submit', 'components' => $missingRequired])
                ->assertSessionHasErrors("components.{$contestant->id}.{$presenter->id}");
            $tooHigh = $full;
            $tooHigh[$contestant->id][$presenter->id][2] = 11;
            $this->post($route, ['action' => 'submit', 'components' => $tooHigh])
                ->assertSessionHasErrors("components.{$contestant->id}.{$presenter->id}.2");
            $tooHigh[$contestant->id][$presenter->id][2] = 8;
            $tooHigh[$contestant->id][$presenter->id][4] = 11;
            $this->post($route, ['action' => 'submit', 'components' => $tooHigh])
                ->assertSessionHasErrors("components.{$contestant->id}.{$presenter->id}.4");
            $this->post($route, ['action' => 'submit', 'components' => $full, 'scores' => [
                $contestant->id => [$anchor->id => 0, $presenter->id => 0],
            ]])->assertSessionHasNoErrors();
            $this->assertDatabaseHas('scores', ['contestant_id' => $contestant->id, 'criterion_id' => $anchor->id, 'raw_score' => 13]);
            $presenterAverage = 8;
            $this->assertDatabaseHas('scores', ['contestant_id' => $contestant->id, 'criterion_id' => $presenter->id, 'raw_score' => $presenterAverage]);

            $full[$contestant->id][$anchor->id][2] = 10;
            $full[$contestant->id][$presenter->id][4] = 0;
            $this->actingAs($admin)->post(route('admin.scores.update', $contest), [
                'judge_id' => $judge->id, 'action' => 'submit', 'components' => $full,
            ])->assertSessionHasNoErrors();
            $this->assertDatabaseHas('scores', ['contestant_id' => $contestant->id, 'criterion_id' => $anchor->id, 'raw_score' => 12]);
            $this->assertDatabaseHas('scores', ['contestant_id' => $contestant->id, 'criterion_id' => $presenter->id, 'raw_score' => 6]);
            $this->assertDatabaseHas('judge_score_components', [
                'contestant_id' => $contestant->id, 'criterion_id' => $presenter->id, 'position' => 4, 'raw_score' => 0,
            ]);
            $this->get(route('admin.scores.edit', ['contest' => $contest, 'judge_id' => $judge->id]))
                ->assertOk()->assertSee('Admin Encoder')->assertSee('Judge Encoder')->assertSee('value="10.00"', false);
            $this->get(route('admin.tabulation.show', $contest))
                ->assertOk()->assertSee('18.00')->assertSee('Judge Encoder, Admin Encoder');
            $full[$contestant->id][$presenter->id][4] = null;
            $this->post(route('admin.scores.update', $contest), [
                'judge_id' => $judge->id, 'action' => 'submit', 'components' => $full,
            ])->assertSessionHasNoErrors();
            $this->assertDatabaseHas('scores', ['contestant_id' => $contestant->id, 'criterion_id' => $presenter->id, 'raw_score' => 8]);
            $this->assertDatabaseHas('judge_score_components', [
                'contestant_id' => $contestant->id, 'criterion_id' => $presenter->id, 'position' => 4, 'raw_score' => null,
            ]);
            $full[$contestant->id][$anchor->id][2] = null;
            $this->post(route('admin.scores.update', $contest), [
                'judge_id' => $judge->id, 'action' => 'draft', 'components' => $full,
            ])->assertSessionHasNoErrors();
            $this->assertDatabaseHas('scores', ['contestant_id' => $contestant->id, 'criterion_id' => $anchor->id, 'raw_score' => 12]);
            $this->get(route('admin.scores.edit', ['contest' => $contest, 'judge_id' => $judge->id]))
                ->assertOk()->assertSee('Last saved combined score: 12.00');
            $this->post(route('admin.scores.update', $contest), [
                'judge_id' => $judge->id, 'action' => 'submit', 'components' => $full,
            ])->assertSessionHasErrors("components.{$contestant->id}.{$anchor->id}");
        }
    }

    public function test_legacy_combined_broadcast_scores_are_preserved_without_individual_details(): void
    {
        Role::findOrCreate('judge', 'web');
        $category = ContestCategory::factory()->create(['name' => 'Radio Script Writing & Broadcasting', 'type' => 'group']);
        $contest = Contest::factory()->for($category, 'category')->create(['status' => 'ongoing']);
        $contestant = Contestant::factory()->for(Division::factory())->for($contest)->create();
        $criterion = Criterion::create([
            'contest_id' => $contest->id, 'group_name' => 'Delivery', 'name' => 'Anchor', 'max_points' => 15, 'weight_percent' => 15, 'sort' => 1,
        ]);
        $user = User::factory()->create();
        $user->assignRole('judge');
        $judge = Judge::factory()->create(['user_id' => $user->id]);
        $contest->judges()->attach($judge->id, ['phase' => null]);
        JudgeScoreSheet::create(['contest_id' => $contest->id, 'judge_id' => $judge->id, 'status' => 'draft']);
        Score::create([
            'contest_id' => $contest->id, 'contestant_id' => $contestant->id,
            'judge_id' => $judge->id, 'criterion_id' => $criterion->id, 'raw_score' => 12,
        ]);

        $this->actingAs($user)->get(route('judge.score-sheets.edit', $contest))
            ->assertOk()->assertSee('Existing combined score: 12.00');
        $this->post(route('judge.score-sheets.update', $contest), ['action' => 'submit'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('scores', ['contestant_id' => $contestant->id, 'criterion_id' => $criterion->id, 'raw_score' => 12]);
        $this->assertDatabaseCount('judge_score_components', 0);
    }

    public function test_existing_tv_reporter_scores_can_be_resubmitted_without_reporter_four(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $category = ContestCategory::factory()->create(['name' => 'TV Script Writing & Broadcasting', 'type' => 'group']);
        $contest = Contest::factory()->for($category, 'category')->create(['status' => 'ongoing']);
        $contestant = Contestant::factory()->for($contest)->create();
        $criterion = Criterion::create([
            'contest_id' => $contest->id, 'group_name' => 'Delivery', 'name' => 'Reporter',
            'max_points' => 10, 'weight_percent' => 10, 'sort' => 1,
        ]);
        $judge = Judge::factory()->create();
        $contest->judges()->attach($judge);
        $sheet = JudgeScoreSheet::create([
            'contest_id' => $contest->id, 'judge_id' => $judge->id, 'status' => 'submitted', 'submitted_at' => now(),
        ]);
        Score::create([
            'contest_id' => $contest->id, 'contestant_id' => $contestant->id,
            'judge_id' => $judge->id, 'criterion_id' => $criterion->id, 'raw_score' => 8,
        ]);
        foreach ([1 => 9, 2 => 8, 3 => 7] as $position => $score) {
            JudgeScoreComponent::create([
                'judge_score_sheet_id' => $sheet->id, 'contestant_id' => $contestant->id,
                'criterion_id' => $criterion->id, 'position' => $position, 'raw_score' => $score,
            ]);
        }
        $components = [$contestant->id => [$criterion->id => [1 => 9, 2 => 8, 3 => 7]]];

        $this->actingAs($admin)->get(route('admin.scores.edit', ['contest' => $contest, 'judge_id' => $judge->id]))
            ->assertOk()->assertSee('Reporter 4 (Max 10; optional)')->assertDontSee('Last saved combined score: 8.00');
        $this->post(route('admin.scores.update', $contest), [
            'judge_id' => $judge->id, 'action' => 'submit', 'components' => $components,
        ])->assertSessionHasNoErrors();
        $this->assertSame('submitted', $sheet->fresh()->status);
        $this->assertDatabaseHas('scores', ['contestant_id' => $contestant->id, 'criterion_id' => $criterion->id, 'raw_score' => 8]);

        $components[$contestant->id][$criterion->id][4] = 4;
        $this->post(route('admin.scores.update', $contest), [
            'judge_id' => $judge->id, 'action' => 'submit', 'components' => $components,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('scores', ['contestant_id' => $contestant->id, 'criterion_id' => $criterion->id, 'raw_score' => 7]);
        $this->assertDatabaseHas('judge_score_components', [
            'judge_score_sheet_id' => $sheet->id, 'contestant_id' => $contestant->id,
            'criterion_id' => $criterion->id, 'position' => 4, 'raw_score' => 4,
        ]);
    }

    private function createFixture(): array
    {
        Role::findOrCreate('judge', 'web');

        $category = ContestCategory::factory()->create([
            'name' => 'News Writing',
            'type' => 'individual',
        ]);
        $contest = Contest::factory()->for($category, 'category')->create([
            'level' => 'Elementary',
            'language' => 'English',
            'status' => 'ongoing',
        ]);
        $division = Division::factory()->create(['code' => 'ADN']);
        $contestant = Contestant::factory()
            ->for($division)
            ->for($contest)
            ->create([
                'full_name' => 'Secret Contestant',
                'pen_name' => 'temporary-code',
            ]);
        $criterion = Criterion::create([
            'contest_id' => $contest->id,
            'category_id' => null,
            'group_name' => 'General',
            'name' => 'Content',
            'weight_percent' => 100,
            'max_points' => 100,
            'sort' => 1,
        ]);

        $judgeUser = User::factory()->create();
        $judgeUser->assignRole('judge');
        $judge = Judge::create([
            'user_id' => $judgeUser->id,
            'name' => 'Assigned Judge',
        ]);
        $contest->judges()->attach($judge->id, ['phase' => 1]);
        PhaseCode::create([
            'contest_id' => $contest->id,
            'contestant_id' => $contestant->id,
            'phase' => 1,
            'suffix' => 1,
            'code' => 'ADN-001-E',
        ]);

        $otherUser = User::factory()->create();
        $otherUser->assignRole('judge');
        Judge::create([
            'user_id' => $otherUser->id,
            'name' => 'Other Judge',
        ]);

        return [
            'contest' => $contest,
            'contestant' => $contestant,
            'criterion' => $criterion,
            'judge' => $judge,
            'judge_user' => $judgeUser,
            'other_user' => $otherUser,
        ];
    }
}
