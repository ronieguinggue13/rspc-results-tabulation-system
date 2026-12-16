<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Contestant;
use App\Models\ContestCategory;
use App\Models\ContestPhaseVerification;
use App\Models\Criterion;
use App\Models\Division;
use App\Models\Judge;
use App\Models\JudgeScoreSheet;
use App\Models\PhaseCode;
use App\Models\PhaseResult;
use App\Models\Score;
use App\Models\User;
use App\Services\Tabulation\ContestTabulationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TabulationTest extends TestCase
{
    use RefreshDatabase;

    public function test_contest_list_filters_by_level_medium_and_blind_code(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $matching = Contest::factory()->for(
            ContestCategory::factory()->create(['name' => 'Matching Event']),
            'category'
        )->create(['level' => 'Elementary', 'language' => 'English']);
        $other = Contest::factory()->for(
            ContestCategory::factory()->create(['name' => 'Other Event']),
            'category'
        )->create(['level' => 'Secondary', 'language' => 'English']);
        $contestant = Contestant::factory()->for($matching)->create();
        PhaseCode::create([
            'contest_id' => $matching->id,
            'contestant_id' => $contestant->id,
            'phase' => 2,
            'suffix' => 1,
            'code' => 'CODE-024',
        ]);
        Contestant::factory()->for($other)->create(['pen_name' => 'CODE-024']);

        $this->actingAs($admin)
            ->get(route('admin.tabulation.index', ['level' => 'Elementary', 'medium' => 'English', 'code' => '024']))
            ->assertOk()
            ->assertSee('Matching Event')
            ->assertDontSee('Other Event');
        $this->get(route('admin.tabulation.index', ['level' => 'Secondary', 'medium' => 'Filipino', 'code' => '024']))
            ->assertOk()
            ->assertDontSee('Matching Event')
            ->assertDontSee('Other Event');
        $this->get(route('admin.tabulation.index', ['code' => '0']))
            ->assertOk()
            ->assertSee('Matching Event')
            ->assertSee('Other Event');
    }

    public function test_admin_can_view_and_recompute_an_individual_contest(): void
    {
        $fixture = $this->createIndividualFixture();

        $response = $this->actingAs($fixture['admin'])
            ->get(route('admin.tabulation.show', $fixture['contest']));

        $response->assertOk()
            ->assertSee('News Writing')
            ->assertSee($fixture['contestant_a']->pen_name)
            ->assertSee('Recompute now');

        $this->actingAs($fixture['admin'])
            ->post(route('admin.tabulation.recompute-now', $fixture['contest']))
            ->assertRedirect();

        $this->assertDatabaseHas('phase_results', [
            'contest_id' => $fixture['contest']->id,
            'contestant_id' => $fixture['contestant_a']->id,
            'phase' => 1,
            'rank' => 1,
        ]);
        $this->assertDatabaseHas('final_results', [
            'contest_id' => $fixture['contest']->id,
            'contestant_id' => $fixture['contestant_a']->id,
            'rank_sum' => 3,
            'final_rank' => 1,
        ]);
        $this->assertDatabaseHas('overall_points', [
            'division_id' => $fixture['contestant_a']->division_id,
            'contest_id' => $fixture['contest']->id,
            'rank' => 1,
            'points_awarded' => 10,
        ]);
    }

    public function test_phase_result_order_quotes_mysql_rank_and_places_unranked_entries_last(): void
    {
        $sql = PhaseResult::on('mysql')->orderedByRank()->toSql();
        $this->assertStringContainsString('CASE WHEN `rank` IS NULL THEN 1 ELSE 0 END', $sql);

        $contest = Contest::factory()->create();
        $contestants = Contestant::factory()->count(3)->for($contest)->create();
        foreach ([null, 2, 1] as $index => $rank) {
            PhaseResult::create([
                'contest_id' => $contest->id, 'contestant_id' => $contestants[$index]->id,
                'phase' => 1, 'rank' => $rank, 'total_score' => 90,
            ]);
        }

        $this->assertSame(
            [$contestants[2]->id, $contestants[1]->id, $contestants[0]->id],
            $contest->phaseResults()->orderedByRank()->pluck('contestant_id')->all()
        );
    }

    public function test_phase_comparison_shows_saved_and_preliminary_rankings_without_saving_previews(): void
    {
        $fixture = $this->createIndividualFixture();
        $contest = $fixture['contest'];
        $contestants = $contest->contestants()->orderBy('id')->get();
        foreach ([1, 2, 3] as $phase) {
            foreach ($contestants as $index => $contestant) {
                PhaseCode::create([
                    'contest_id' => $contest->id, 'contestant_id' => $contestant->id,
                    'phase' => $phase, 'suffix' => $index + 1, 'code' => "PHASE-{$phase}-ENTRY-{$index}",
                ]);
            }
        }

        app(ContestTabulationService::class)->recomputePhase($contest, 1);
        ContestPhaseVerification::create([
            'contest_id' => $contest->id, 'phase' => 1,
            'verified_by' => $fixture['admin']->id, 'verified_at' => now(),
        ]);
        Score::query()->where('contest_id', $contest->id)->where('contestant_id', $contestants[0]->id)
            ->where('phase', 1)->update(['raw_score' => 1]);
        Score::query()->where('contest_id', $contest->id)->where('contestant_id', $contestants[1]->id)
            ->where('phase', 2)->update(['raw_score' => 96]);

        Role::findOrCreate('validator', 'web');
        $validator = User::factory()->create();
        $validator->assignRole('validator');
        $this->actingAs($validator)->get(route('validator.index'))
            ->assertOk()->assertSee(route('validator.phase.compare', $contest));

        $validatorResponse = $this->get(route('validator.phase.compare', $contest))
            ->assertOk()->assertSee('Phase results side by side')
            ->assertSee('Verified')->assertSee('Preliminary / not verified')
            ->assertSee(route('validator.phase.compare.print', $contest))
            ->assertSee('Available after Phase 2 is verified.')
            ->assertDontSee($contestants[0]->full_name);
        $adminResponse = $this->actingAs($fixture['admin'])
            ->get(route('admin.tabulation.show', $contest))
            ->assertOk()->assertSee('Phase results side by side')
            ->assertSee(route('admin.tabulation.phases.print', $contest));

        foreach ([$validatorResponse, $adminResponse] as $response) {
            $phases = $response->viewData('phaseComparison');
            $this->assertTrue($phases[0]['verified']);
            $this->assertSame('PHASE-1-ENTRY-0', $phases[0]['rows'][0]['code']);
            $this->assertEquals(88, $phases[0]['rows'][0]['total_score']);
            $this->assertFalse($phases[1]['verified']);
            $this->assertSame('PHASE-2-ENTRY-1', $phases[1]['rows'][0]['code']);
            $this->assertEquals(96, $phases[1]['rows'][0]['total_score']);
            $this->assertSame(1, $phases[1]['rows'][0]['rank']);
            $this->assertSame([], $phases[2]['rows']);
        }
        $this->assertDatabaseCount('phase_results', 2);
        $this->assertDatabaseCount('contest_phase_verifications', 1);

        foreach ([
            [$validator, route('validator.phase.compare.print', $contest)],
            [$fixture['admin'], route('admin.tabulation.phases.print', $contest)],
        ] as [$user, $url]) {
            $print = $this->actingAs($user)->get($url)
                ->assertOk()->assertSee('Verified Phase Results')
                ->assertSee('Phase rankings are not confirmed final results.')
                ->assertSee($contestants[0]->full_name)
                ->assertSee($contestants[0]->division->code)
                ->assertSee('PHASE-1-ENTRY-0')->assertSee('88.00')
                ->assertSee($fixture['admin']->name)
                ->assertSee('Not verified; results are not included.')
                ->assertDontSee('PHASE-2-ENTRY-1')->assertDontSee('96.00');
            $this->assertSame([], $print->viewData('phaseComparison')[1]['rows']);
        }

        JudgeScoreSheet::query()->where('contest_id', $contest->id)->where('phase', 2)->update(['status' => 'draft']);
        $this->actingAs($validator)->get(route('validator.phase.compare', $contest))
            ->assertOk()->assertSee('Every judge must submit all contestant scores for phase 2.');
        $this->assertDatabaseCount('phase_results', 2);

        $contest->update(['status' => 'locked']);
        $this->get(route('validator.phase.compare', $contest))
            ->assertOk()->assertSee('This phase is not verified and the contest is closed.');

        $group = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'group']),
            'category'
        )->create();
        $this->get(route('validator.phase.compare', $group))->assertNotFound();
        $this->get(route('validator.phase.compare.print', $group))->assertNotFound();
        $this->actingAs($fixture['admin'])->get(route('admin.tabulation.phases.print', $group))->assertNotFound();
    }

    public function test_printed_phase_comparison_includes_all_three_verified_phases(): void
    {
        $fixture = $this->createIndividualFixture();
        $contest = $fixture['contest'];
        $contestant = $fixture['contestant_a'];

        foreach ([1, 2, 3] as $phase) {
            PhaseCode::create([
                'contest_id' => $contest->id, 'contestant_id' => $contestant->id,
                'phase' => $phase, 'suffix' => 1, 'code' => "PRINT-PHASE-{$phase}",
            ]);
            app(ContestTabulationService::class)->recomputePhase($contest, $phase);
            ContestPhaseVerification::create([
                'contest_id' => $contest->id, 'phase' => $phase,
                'verified_by' => $fixture['admin']->id, 'verified_at' => now(),
            ]);
        }

        $this->actingAs($fixture['admin'])->get(route('admin.tabulation.phases.print', $contest))
            ->assertOk()
            ->assertSeeInOrder(['Phase 1', 'PRINT-PHASE-1', 'Phase 2', 'PRINT-PHASE-2', 'Phase 3', 'PRINT-PHASE-3'])
            ->assertDontSee('Not verified; results are not included.');
    }

    public function test_group_tabulation_sums_criterion_scores_instead_of_weighting_them_again(): void
    {
        $category = ContestCategory::factory()->create([
            'name' => 'Broadcast Contest',
            'type' => 'group',
        ]);
        $contest = Contest::factory()->for($category, 'category')->create();
        $criteria = collect([
            ['name' => 'Criterion A', 'max_points' => 50],
            ['name' => 'Criterion B', 'max_points' => 40],
            ['name' => 'Criterion C', 'max_points' => 10],
        ])->map(fn (array $criterion, int $index): Criterion => Criterion::create([
            'contest_id' => $contest->id,
            'group_name' => 'General',
            'name' => $criterion['name'],
            'weight_percent' => $criterion['max_points'],
            'max_points' => $criterion['max_points'],
            'sort' => $index + 1,
        ]));

        $divisionA = Division::factory()->create();
        $divisionB = Division::factory()->create();
        $contestantA = Contestant::factory()->for($divisionA)->for($contest)->create();
        $contestantB = Contestant::factory()->for($divisionB)->for($contest)->create();
        $judgeUser = User::factory()->create();
        $judge = Judge::create([
            'user_id' => $judgeUser->id,
            'name' => 'Test Judge',
        ]);
        $contest->judges()->attach($judge->id);
        JudgeScoreSheet::create([
            'contest_id' => $contest->id,
            'judge_id' => $judge->id,
            'phase' => null,
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);

        foreach ([
            $contestantA->id => [38, 38, 10],
            $contestantB->id => [50, 0, 0],
        ] as $contestantId => $scores) {
            foreach ($criteria as $index => $criterion) {
                Score::create([
                    'contest_id' => $contest->id,
                    'contestant_id' => $contestantId,
                    'judge_id' => $judge->id,
                    'phase' => null,
                    'criterion_id' => $criterion->id,
                    'raw_score' => $scores[$index],
                ]);
            }
        }

        app(ContestTabulationService::class)->recompute($contest);

        $this->assertDatabaseHas('final_results', [
            'contest_id' => $contest->id,
            'contestant_id' => $contestantA->id,
            'final_rank' => 1,
        ]);
        $this->assertDatabaseHas('final_results', [
            'contest_id' => $contest->id,
            'contestant_id' => $contestantB->id,
            'final_rank' => 2,
        ]);
    }

    public function test_validator_sees_which_group_score_sheet_or_team_is_missing(): void
    {
        Role::findOrCreate('validator', 'web');
        $validator = User::factory()->create();
        $validator->assignRole('validator');
        $category = ContestCategory::factory()->create([
            'name' => 'Radio Broadcasting',
            'type' => 'group',
        ]);
        $contest = Contest::factory()->for($category, 'category')->create([
            'level' => 'Secondary',
            'language' => 'English',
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
        $first = Contestant::factory()->for($contest)->create(['pen_name' => 'TEAM-001']);
        $second = Contestant::factory()->for($contest)->create(['pen_name' => 'TEAM-002']);
        $judge = Judge::factory()->create(['name' => 'Judge One']);
        $contest->judges()->attach($judge);
        $url = route('validator.confirm', $contest);
        $missingSheet = 'Judge Judge One has not submitted a score sheet for Radio Broadcasting (Secondary / English).';

        $this->actingAs($validator)->post($url)->assertSessionHasErrors(['scores' => $missingSheet]);
        $sheet = JudgeScoreSheet::create([
            'contest_id' => $contest->id,
            'judge_id' => $judge->id,
            'phase' => null,
            'status' => 'draft',
        ]);
        $this->post($url)->assertSessionHasErrors(['scores' => $missingSheet]);

        $sheet->update(['status' => 'submitted', 'submitted_at' => now()]);
        Score::create([
            'contest_id' => $contest->id,
            'contestant_id' => $first->id,
            'judge_id' => $judge->id,
            'phase' => null,
            'criterion_id' => $criterion->id,
            'raw_score' => 90,
        ]);
        $this->post($url)->assertSessionHasErrors([
            'scores' => "Judge Judge One's submitted score sheet for Radio Broadcasting (Secondary / English) is missing team TEAM-002. Ask an administrator to complete and resubmit the sheet.",
        ]);
        $this->assertDatabaseCount('final_results', 0);
        $this->assertSame('ongoing', $contest->fresh()->status);

        Score::create([
            'contest_id' => $contest->id,
            'contestant_id' => $second->id,
            'judge_id' => $judge->id,
            'phase' => null,
            'criterion_id' => $criterion->id,
            'raw_score' => 80,
        ]);
        $this->post($url)->assertSessionHasNoErrors();
        $this->assertSame('locked', $contest->fresh()->status);
        $this->assertDatabaseHas('final_results', ['contest_id' => $contest->id, 'contestant_id' => $first->id, 'final_rank' => 1]);
    }

    public function test_validator_locks_school_paper_contest_with_fractional_scores(): void
    {
        Role::findOrCreate('validator', 'web');
        $validator = User::factory()->create();
        $validator->assignRole('validator');
        $category = ContestCategory::factory()->create(['name' => 'News', 'type' => 'school_paper']);
        $contest = Contest::factory()->for($category, 'category')->create(['status' => 'ongoing']);
        $criterion = Criterion::create([
            'contest_id' => $contest->id, 'group_name' => 'General', 'name' => 'Content',
            'weight_percent' => 100, 'max_points' => 100, 'sort' => 1,
        ]);
        $judges = Judge::factory()->count(2)->create();
        foreach ($judges as $judge) {
            $contest->judges()->attach($judge);
            JudgeScoreSheet::create([
                'contest_id' => $contest->id, 'judge_id' => $judge->id, 'status' => 'submitted', 'submitted_at' => now(),
            ]);
        }

        foreach ([[83.38, 83.40], [66.66, 66.68]] as $index => $scores) {
            $contestant = Contestant::factory()->for($contest)->create();
            foreach ($judges as $judgeIndex => $judge) {
                Score::create([
                    'contest_id' => $contest->id, 'contestant_id' => $contestant->id,
                    'judge_id' => $judge->id, 'criterion_id' => $criterion->id, 'raw_score' => $scores[$judgeIndex],
                ]);
            }
            $contestants[$index] = $contestant;
        }

        $this->actingAs($validator)->get(route('validator.index'))
            ->assertOk()->assertSee('Verify Results and Lock')->assertSee(route('validator.confirm', $contest));
        $this->post(route('validator.confirm', $contest))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Validator confirmed the results and locked the contest.');
        $this->assertSame('locked', $contest->fresh()->status);
        $this->assertNotNull($contest->fresh()->validator_confirmed_at);
        $this->get(route('validator.index'))->assertOk()->assertDontSee('Verify Results and Lock');
        $this->assertDatabaseHas('final_results', [
            'contest_id' => $contest->id, 'contestant_id' => $contestants[0]->id, 'rank_sum' => 83.39, 'final_rank' => 1,
        ]);
        $this->assertDatabaseHas('final_results', [
            'contest_id' => $contest->id, 'contestant_id' => $contestants[1]->id, 'rank_sum' => 66.67, 'final_rank' => 2,
        ]);
    }

    private function createIndividualFixture(): array
    {
        Role::findOrCreate('super_admin', 'web');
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
        $criterion = Criterion::create([
            'contest_id' => $contest->id,
            'group_name' => 'General',
            'name' => 'Content',
            'weight_percent' => 100,
            'max_points' => 100,
            'sort' => 1,
        ]);
        $divisionA = Division::factory()->create(['code' => 'ADN']);
        $divisionB = Division::factory()->create(['code' => 'ADS']);
        $contestantA = Contestant::factory()->for($divisionA)->for($contest)->create([
            'pen_name' => 'ADN-001-E',
        ]);
        $contestantB = Contestant::factory()->for($divisionB)->for($contest)->create([
            'pen_name' => 'ADS-001-E',
        ]);

        $judgeUser = User::factory()->create();
        $judgeUser->assignRole('judge');
        $judge = Judge::create([
            'user_id' => $judgeUser->id,
            'name' => 'Test Judge',
        ]);

        foreach ([1, 2, 3] as $phase) {
            $contest->judges()->attach($judge->id, ['phase' => $phase]);
            JudgeScoreSheet::create([
                'contest_id' => $contest->id,
                'judge_id' => $judge->id,
                'phase' => $phase,
                'status' => 'submitted',
                'submitted_at' => now(),
            ]);

            foreach ([
                $contestantA->id => 90 - ($phase * 2),
                $contestantB->id => 80 - ($phase * 2),
            ] as $contestantId => $score) {
                Score::create([
                    'contest_id' => $contest->id,
                    'contestant_id' => $contestantId,
                    'judge_id' => $judge->id,
                    'phase' => $phase,
                    'criterion_id' => $criterion->id,
                    'raw_score' => $score,
                ]);
            }
        }

        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        return [
            'admin' => $admin,
            'contest' => $contest,
            'contestant_a' => $contestantA,
        ];
    }
}
