<?php

namespace Tests\Feature;

use App\Exports\OfficialResultsExport;
use App\Jobs\RecomputeContestTabulation;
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
use App\Services\EventStandingDashboardService;
use App\Services\EventWideJudgeAssignmentService;
use App\Services\Reports\ReportDataService;
use App\Services\Tabulation\ContestTabulationService;
use App\Services\Tabulation\PhaseCodeGenerator;
use App\Services\Tabulation\RankSumTieDecisionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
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

    public function test_mobile_journalism_uses_only_phase_one_for_codes_scores_and_final_ranks(): void
    {
        $fixture = $this->createIndividualFixture();
        Role::findOrCreate('registrar', 'web');
        $contest = $fixture['contest'];
        $contest->category->update(['name' => 'Mobile Journalism']);
        $contest->refresh()->load('category');

        $this->assertSame([1], $contest->individualPhases());
        $this->assertSame([1], app(PhaseCodeGenerator::class)->generateForContest($contest)
            ->pluck('phase')->unique()->values()->all());
        $this->assertFalse($contest->canEnterPhaseScores(2));
        $this->assertFalse($contest->canPrintPhaseCodes(2));

        $judgeId = $contest->judges()->firstOrFail()->id;
        $this->actingAs($fixture['admin'])
            ->post(route('admin.assignments.update', $contest), ['judges' => [2 => [$judgeId]]])
            ->assertSessionHasErrors('judges');
        $this->get(route('admin.assignments.index'))
            ->assertOk()->assertSee('Individual · 1 Phase')->assertDontSee('Individual · 3 Phases');

        $this->actingAs($fixture['admin'])->get(route('admin.scores.edit', $contest))
            ->assertOk()->assertSee('Phase 1')->assertDontSee('Phase 2')->assertDontSee('Phase 3');
        $this->get(route('admin.tabulation.show', $contest))
            ->assertOk()->assertSee('P1 score')->assertDontSee('P2 score')->assertDontSee('P3 score');

        Role::findOrCreate('validator', 'web');
        $validator = User::factory()->create();
        $validator->assignRole('validator');
        $this->actingAs($validator)
            ->get(route('validator.phase.preview', [$contest, 2]))
            ->assertNotFound();

        $this->actingAs($fixture['admin']);
        app(ContestTabulationService::class)->recompute($contest);
        $this->assertDatabaseHas('phase_results', [
            'contest_id' => $contest->id,
            'contestant_id' => $fixture['contestant_a']->id,
            'phase' => 1,
            'rank' => 1,
        ]);
        $this->assertDatabaseMissing('phase_results', ['contest_id' => $contest->id, 'phase' => 2]);
        $this->assertDatabaseMissing('phase_results', ['contest_id' => $contest->id, 'phase' => 3]);
        $this->assertDatabaseHas('final_results', [
            'contest_id' => $contest->id,
            'contestant_id' => $fixture['contestant_a']->id,
            'rank_sum' => 1,
            'final_rank' => 1,
        ]);
    }

    public function test_admin_can_use_two_phases_for_one_individual_contest_and_restore_phase_three(): void
    {
        $fixture = $this->createIndividualFixture();
        $contest = $fixture['contest'];
        $contestant = $fixture['contestant_a'];
        $other = Contest::factory()->for($contest->category, 'category')->create(['level' => 'Secondary', 'language' => 'English']);
        $phaseThreeScore = Score::where('contest_id', $contest->id)->where('contestant_id', $contestant->id)->where('phase', 3)->firstOrFail();
        $phaseThreeScore->update(['raw_score' => 1]);
        app(ContestTabulationService::class)->recompute($contest);
        $this->assertDatabaseHas('final_results', ['contest_id' => $contest->id, 'contestant_id' => $contestant->id, 'rank_sum' => 4]);
        $url = route('admin.tabulation.phases.update', $contest);
        $this->actingAs($fixture['admin'])->get(route('admin.tabulation.show', $contest))->assertSee('Use only Phases 1 and 2');
        $this->post($url, ['exclude_phase_three' => 1, 'confirmed' => 1])->assertSessionHasNoErrors();
        $contest->refresh();
        $this->assertSame([1, 2], $contest->individualPhases());
        $this->assertSame([1, 2, 3], $other->fresh()->individualPhases());
        $this->assertFalse($contest->canEnterPhaseScores(3));
        $this->assertFalse($contest->canPrintPhaseCodes(3));
        $this->assertDatabaseHas('final_results', [
            'contest_id' => $contest->id, 'contestant_id' => $contestant->id, 'rank_sum' => null, 'final_rank' => null,
        ]);
        $this->assertDatabaseMissing('overall_points', ['contest_id' => $contest->id]);
        $this->assertDatabaseHas('scores', ['id' => $phaseThreeScore->id, 'raw_score' => 1]);
        $this->get(route('admin.tabulation.show', $contest))->assertOk()
            ->assertSee('Use all three phases')->assertDontSee('P3 score');
        $judge = $contest->judges()->where('contest_judge.phase', 3)->firstOrFail();
        $this->actingAs($judge->user)->get(route('judge.score-sheets.edit', ['contest' => $contest, 'phase' => 3]))->assertForbidden();
        JudgeScoreSheet::where('contest_id', $contest->id)->where('phase', 3)->update(['status' => 'draft']);
        app(ContestTabulationService::class)->recompute($contest);
        $this->assertDatabaseHas('final_results', [
            'contest_id' => $contest->id, 'contestant_id' => $contestant->id, 'rank_sum' => 2, 'final_rank' => 1,
        ]);

        Role::findOrCreate('validator', 'web');
        $validator = User::factory()->create();
        $validator->assignRole('validator');
        foreach ([1, 2] as $phase) {
            $this->actingAs($validator)->post(route('validator.phase.verify', [$contest, $phase]))->assertSessionHasNoErrors();
        }
        $this->get(route('validator.phase.preview', [$contest, 3]))->assertNotFound();
        $this->post(route('validator.confirm', $contest))->assertSessionHasNoErrors();
        $this->assertSame('locked', $contest->fresh()->status);
        $this->actingAs($fixture['admin'])->post($url, ['exclude_phase_three' => 0, 'confirmed' => 1])->assertSessionHasErrors('contest');
        $this->post(route('admin.contest.status', $contest), ['action' => 'unlock', 'confirmed' => 1])->assertSessionHasNoErrors();
        $this->post($url, ['exclude_phase_three' => 0, 'confirmed' => 1])->assertSessionHasNoErrors();
        $this->assertSame([1, 2, 3], $contest->fresh()->individualPhases());
        $this->assertDatabaseHas('scores', ['id' => $phaseThreeScore->id, 'raw_score' => 1]);
        $this->post(route('admin.tabulation.recompute-now', $contest))->assertSessionHasErrors('scores');
        JudgeScoreSheet::where('contest_id', $contest->id)->where('phase', 3)->update(['status' => 'submitted']);
        app(ContestTabulationService::class)->recompute($contest->fresh());
        $this->assertDatabaseHas('final_results', ['contest_id' => $contest->id, 'contestant_id' => $contestant->id, 'rank_sum' => 4]);
    }

    public function test_restoring_phase_three_assigns_event_wide_judges(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $contest = Contest::factory()->for(
            ContestCategory::factory()->create(['name' => 'Feature Writing', 'type' => 'individual']),
            'category'
        )->create(['status' => 'ongoing', 'exclude_phase_three' => true]);
        $judge = Judge::factory()->create();
        app(EventWideJudgeAssignmentService::class)->assign([$judge->id], $admin->id, '127.0.0.1');
        $this->assertDatabaseMissing('contest_judge', ['contest_id' => $contest->id, 'judge_id' => $judge->id, 'phase' => 3]);
        $this->actingAs($admin)->post(route('admin.tabulation.phases.update', $contest), [
            'exclude_phase_three' => 0, 'confirmed' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('contest_judge', ['contest_id' => $contest->id, 'judge_id' => $judge->id, 'phase' => 3]);
    }

    public function test_locked_and_published_results_cannot_be_recomputed_even_by_an_already_queued_job(): void
    {
        $fixture = $this->createIndividualFixture();
        $contest = $fixture['contest'];
        $tabulation = app(ContestTabulationService::class);
        $tabulation->recompute($contest);
        Queue::fake();

        foreach (['locked', 'published'] as $status) {
            $contest->update(['status' => $status]);
            $this->actingAs($fixture['admin'])->get(route('admin.tabulation.show', $contest))
                ->assertOk()->assertDontSee('Recompute now')->assertDontSee('Queue recompute');
            $this->post(route('admin.tabulation.recompute-now', $contest))->assertSessionHasErrors('contest');
            $this->post(route('admin.tabulation.recompute', $contest))->assertSessionHasErrors('contest');
            Queue::assertNothingPushed();

            try {
                (new RecomputeContestTabulation($contest->id))->handle($tabulation);
                $this->fail('A queued job must not recompute a closed contest.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('contest', $exception->errors());
            }
            $this->assertDatabaseHas('final_results', [
                'contest_id' => $contest->id, 'contestant_id' => $fixture['contestant_a']->id,
                'rank_sum' => 3, 'final_rank' => 1,
            ]);
        }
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

    public function test_individual_no_entries_are_automatically_ranked_after_a_real_zero_score(): void
    {
        $fixture = $this->createIndividualFixture();
        $contest = $fixture['contest'];
        $criterion = $contest->criteria()->firstOrFail();
        $judge = $contest->judges()->firstOrFail();
        $zero = Contestant::factory()->for($contest)->create();
        $placeholders = Contestant::factory()->count(2)->for($contest)->create(['full_name' => 'NO ENTRY']);

        foreach ([1, 2, 3] as $phase) {
            foreach ([[$zero, 0], [$placeholders[0], 99]] as [$contestant, $score]) {
                Score::create([
                    'contest_id' => $contest->id, 'contestant_id' => $contestant->id,
                    'judge_id' => $judge->id, 'phase' => $phase,
                    'criterion_id' => $criterion->id, 'raw_score' => $score,
                ]);
            }
        }

        $tabulation = app(ContestTabulationService::class);
        $preview = collect($tabulation->previewPhase($contest, 1))->keyBy('contestant_id');
        $this->assertEquals(3, $preview[$zero->id]['rank']);
        $this->assertEquals(4.5, $preview[$placeholders[0]->id]['rank']);
        $this->assertEquals(0, $preview[$placeholders[0]->id]['total_score']);
        $tabulation->recompute($contest);

        foreach ($placeholders as $placeholder) {
            foreach ([1, 2, 3] as $phase) {
                $this->assertDatabaseHas('phase_results', [
                    'contest_id' => $contest->id, 'contestant_id' => $placeholder->id,
                    'phase' => $phase, 'total_score' => 0, 'rank' => 4.5,
                ]);
            }
            $this->assertDatabaseHas('final_results', [
                'contest_id' => $contest->id, 'contestant_id' => $placeholder->id,
                'rank_sum' => 13.5, 'final_rank' => 4.5, 'needs_committee_decision' => false,
            ]);
            $this->assertDatabaseMissing('overall_points', [
                'contest_id' => $contest->id, 'division_id' => $placeholder->division_id,
            ]);
        }
        $this->assertDatabaseHas('final_results', [
            'contest_id' => $contest->id, 'contestant_id' => $zero->id, 'final_rank' => 3,
        ]);
        $this->assertCount(3, app(ReportDataService::class)->officialResults($contest)['results']);
        $this->assertCount(3, (new OfficialResultsExport($contest))->collection());
        $this->actingAs($fixture['admin'])->get(route('admin.tabulation.show', $contest))
            ->assertOk()->assertDontSee('99.00');
    }

    public function test_group_no_entries_do_not_trigger_or_interfere_with_real_tie_decisions(): void
    {
        $category = ContestCategory::factory()->create(['type' => 'group']);
        $contest = Contest::factory()->for($category, 'category')->create(['status' => 'ongoing']);
        $criterion = Criterion::create([
            'contest_id' => $contest->id, 'group_name' => 'General', 'name' => 'Content',
            'weight_percent' => 100, 'max_points' => 100, 'sort' => 1,
        ]);
        $entrants = Contestant::factory()->count(3)->for($contest)->create();
        $placeholders = Contestant::factory()->count(2)->for($contest)->create(['full_name' => 'NO ENTRY']);
        $judges = Judge::factory()->count(3)->create();
        foreach ($judges as $judge) {
            $contest->judges()->attach($judge);
            JudgeScoreSheet::create([
                'contest_id' => $contest->id, 'judge_id' => $judge->id,
                'status' => 'submitted', 'submitted_at' => now(),
            ]);
            foreach ($entrants as $index => $entrant) {
                Score::create([
                    'contest_id' => $contest->id, 'contestant_id' => $entrant->id,
                    'judge_id' => $judge->id, 'criterion_id' => $criterion->id,
                    'raw_score' => $index === 2 ? 0 : 90,
                ]);
            }
        }

        $tabulation = app(ContestTabulationService::class);
        $preview = $tabulation->previewGroup($contest);
        $this->assertDatabaseCount('final_results', 0);
        foreach ($placeholders as $placeholder) {
            $this->assertEquals(0, $preview['judgeTotals'][$judges[0]->id][$placeholder->id]);
            $this->assertEquals(4.5, $preview['judgeRankings'][$judges[0]->id][$placeholder->id]);
        }
        $tabulation->recompute($contest);
        $this->assertDatabaseHas('final_results', [
            'contest_id' => $contest->id, 'contestant_id' => $entrants[0]->id, 'needs_committee_decision' => true,
        ]);
        foreach ($placeholders as $placeholder) {
            $this->assertDatabaseHas('final_results', [
                'contest_id' => $contest->id, 'contestant_id' => $placeholder->id,
                'rank_sum' => 13.5, 'final_rank' => 4.5, 'needs_committee_decision' => false,
            ]);
        }
        $user = User::factory()->create();
        app(RankSumTieDecisionService::class)->resolve(
            $contest, 3, [$entrants[0]->id => 1, $entrants[1]->id => 2],
            'validator', 'Decision', $user->id, '127.0.0.1', $tabulation
        );
        $tabulation->recompute($contest);
        $this->assertDatabaseHas('final_results', [
            'contest_id' => $contest->id, 'contestant_id' => $entrants[0]->id,
            'final_rank' => 1, 'needs_committee_decision' => false,
        ]);
        $this->assertDatabaseHas('final_results', [
            'contest_id' => $contest->id, 'contestant_id' => $entrants[2]->id, 'final_rank' => 3,
        ]);
        foreach ($placeholders as $placeholder) {
            $this->assertDatabaseMissing('overall_points', [
                'contest_id' => $contest->id, 'division_id' => $placeholder->division_id,
            ]);
        }

        $contest->update(['status' => 'published']);
        $standings = app(EventStandingDashboardService::class)->forGroup()['standings'];
        $this->assertCount(3, $standings);
        $this->assertCount(3, app(ReportDataService::class)->standings());

        $contest->update(['status' => 'ongoing']);
        $entrants[0]->finalResult->update(['is_disqualified' => true]);
        $tabulation->recompute($contest);
        $this->assertDatabaseHas('final_results', [
            'contest_id' => $contest->id, 'contestant_id' => $placeholders[0]->id,
            'final_rank' => 3.5, 'rank_sum' => 10.5, 'needs_committee_decision' => false,
        ]);
        $this->assertDatabaseMissing('overall_points', ['contest_id' => $contest->id, 'division_id' => $entrants[0]->division_id]);
    }

    public function test_only_no_entries_receive_shared_ranks_without_scores(): void
    {
        foreach (['individual', 'group'] as $type) {
            $contest = Contest::factory()->for(
                ContestCategory::factory()->create(['type' => $type]), 'category'
            )->create();
            Criterion::create([
                'contest_id' => $contest->id, 'group_name' => 'General', 'name' => 'Content',
                'weight_percent' => 100, 'max_points' => 100, 'sort' => 1,
            ]);
            $placeholders = Contestant::factory()->count(2)->for($contest)->create(['full_name' => 'NO ENTRY']);
            $judge = Judge::factory()->create();
            foreach ($type === 'individual' ? [1, 2, 3] : [null] as $phase) {
                $contest->judges()->attach($judge, ['phase' => $phase]);
            }
            app(ContestTabulationService::class)->recompute($contest);
            foreach ($placeholders as $placeholder) {
                $this->assertDatabaseHas('final_results', [
                    'contest_id' => $contest->id, 'contestant_id' => $placeholder->id,
                    'final_rank' => 1.5, 'rank_sum' => $type === 'individual' ? 4.5 : 1.5,
                    'needs_committee_decision' => false,
                ]);
                $this->assertDatabaseMissing('overall_points', ['contest_id' => $contest->id]);
            }
            $this->assertCount(0, app(ReportDataService::class)->officialResults($contest)['results']);
        }
    }

    public function test_single_no_entry_is_not_a_winner_or_standings_entry(): void
    {
        $contest = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'group']), 'category'
        )->create(['status' => 'ongoing']);
        $criterion = Criterion::create([
            'contest_id' => $contest->id, 'group_name' => 'General', 'name' => 'Content',
            'weight_percent' => 100, 'max_points' => 100, 'sort' => 1,
        ]);
        $entrant = Contestant::factory()->for($contest)->create();
        $placeholder = Contestant::factory()->for($contest)->create(['full_name' => 'NO ENTRY']);
        $judge = Judge::factory()->create();
        $contest->judges()->attach($judge);
        JudgeScoreSheet::create([
            'contest_id' => $contest->id, 'judge_id' => $judge->id, 'status' => 'submitted', 'submitted_at' => now(),
        ]);
        Score::create([
            'contest_id' => $contest->id, 'contestant_id' => $entrant->id,
            'judge_id' => $judge->id, 'criterion_id' => $criterion->id, 'raw_score' => 0,
        ]);
        app(ContestTabulationService::class)->recompute($contest);
        $this->assertDatabaseHas('final_results', [
            'contest_id' => $contest->id, 'contestant_id' => $placeholder->id,
            'final_rank' => 2, 'needs_committee_decision' => false,
        ]);
        $this->assertDatabaseMissing('overall_points', ['contest_id' => $contest->id, 'division_id' => $placeholder->division_id]);
        $reports = app(ReportDataService::class);
        $this->assertCount(1, $reports->officialResults($contest)['results']);
        $this->assertCount(1, $reports->certificates());
        $this->assertCount(1, (new OfficialResultsExport($contest))->collection());
        $contest->update(['status' => 'published']);
        $this->assertCount(1, $reports->standings());
        $this->assertCount(1, app(EventStandingDashboardService::class)->forGroup()['topFivePerformingDivisions']);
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
