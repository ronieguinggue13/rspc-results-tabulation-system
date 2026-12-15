<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Contestant;
use App\Models\ContestCategory;
use App\Models\Criterion;
use App\Models\Division;
use App\Models\Judge;
use App\Models\PhaseCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class JudgeScoreSheetTest extends TestCase
{
    use RefreshDatabase;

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
