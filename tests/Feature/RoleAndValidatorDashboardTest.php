<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Contest;
use App\Models\Contestant;
use App\Models\ContestCategory;
use App\Models\ContestPhaseVerification;
use App\Models\Criterion;
use App\Models\Division;
use App\Models\FinalResult;
use App\Models\Judge;
use App\Models\JudgeScoreSheet;
use App\Models\PhaseCode;
use App\Models\PhaseResult;
use App\Models\Score;
use App\Models\User;
use App\Services\ContestStatusService;
use App\Services\Tabulation\ContestTabulationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RoleAndValidatorDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_group_preview_shows_submitted_scores_and_provisional_ties_without_saving(): void
    {
        Role::findOrCreate('validator', 'web');
        Role::findOrCreate('super_admin', 'web');
        $validator = User::factory()->create();
        $validator->assignRole('validator');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $category = ContestCategory::factory()->create(['type' => 'group', 'name' => 'Group Preview Event']);
        $contest = Contest::factory()->for($category, 'category')->create(['status' => 'ongoing']);
        $other = Contest::factory()->for(ContestCategory::factory()->create(['type' => 'group', 'name' => 'Other Event']), 'category')->create(['status' => 'ongoing']);
        $criterion = Criterion::create([
            'contest_id' => $contest->id, 'group_name' => 'General', 'name' => 'Content',
            'weight_percent' => 100, 'max_points' => 100, 'sort' => 1,
        ]);
        $entries = Contestant::factory()->count(3)->for($contest)->create();
        foreach ($entries as $index => $entry) {
            $entry->update(['full_name' => 'PRIVATE TEAM '.$index]);
            PhaseCode::create([
                'contest_id' => $contest->id, 'contestant_id' => $entry->id, 'phase' => 1,
                'suffix' => $index + 1, 'code' => 'GROUP-CODE-'.($index + 1),
            ]);
        }
        FinalResult::create([
            'contest_id' => $contest->id, 'contestant_id' => $entries[2]->id,
            'is_disqualified' => true,
        ]);
        foreach ([[90, 80], [80, 90]] as $index => $scores) {
            $judge = Judge::factory()->create(['name' => 'Judge '.($index + 1)]);
            $contest->judges()->attach($judge->id, ['phase' => null]);
            JudgeScoreSheet::create(['contest_id' => $contest->id, 'judge_id' => $judge->id, 'phase' => null, 'status' => 'submitted']);
            foreach ($scores as $entryIndex => $score) {
                Score::create([
                    'contest_id' => $contest->id, 'contestant_id' => $entries[$entryIndex]->id,
                    'judge_id' => $judge->id, 'phase' => null, 'criterion_id' => $criterion->id, 'raw_score' => $score,
                ]);
            }
        }

        $this->actingAs($validator)->get(route('validator.index'))
            ->assertOk()->assertSee(route('validator.group.preview', $contest))->assertSee('Preview Group Scores');
        $preview = $this->get(route('validator.group.preview', $contest));
        $preview->assertOk()->assertSee('Group Score Preview')->assertSee('Preliminary preview only')
            ->assertSee('GROUP-CODE-1')->assertSee('GROUP-CODE-2')->assertSee('GROUP-CODE-3')
            ->assertSee('90.00')->assertSee('80.00')->assertSee('Awaiting tie-breaker')->assertSee('DQ')
            ->assertDontSee('PRIVATE TEAM');
        $this->assertDatabaseCount('final_results', 1);
        $this->assertDatabaseCount('overall_points', 0);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'recomputed_tabulation']);

        $this->post(route('validator.confirm', $contest))->assertSessionHasErrors('contest');
        $this->get(route('validator.index', ['result_status' => 'tie_breaker']))
            ->assertSee('Group Preview Event')->assertSee('Awaiting tie-breaker')->assertDontSee('Other Event');
        $this->get(route('validator.index', ['result_status' => 'awaiting']))
            ->assertSee('Other Event')->assertDontSee('Group Preview Event');
        $this->actingAs($admin)->get(route('admin.tabulation.show', $contest))->assertSee('Awaiting tie-breaker');
        $this->actingAs($validator)->post(route('validator.ties.resolve', [$contest, 3]), [
            'decision_source' => 'validator', 'note' => 'Decision',
            'ranks' => [$entries[0]->id => 1, $entries[1]->id => 2],
        ])->assertSessionHas('status');
        $this->get(route('validator.group.preview', $contest))->assertOk()->assertDontSee('Awaiting tie-breaker');
        $this->assertDatabaseHas('rank_sum_tie_decisions', ['contest_id' => $contest->id]);
        Score::query()->where('contest_id', $contest->id)->where('contestant_id', $entries[0]->id)->where('raw_score', 90)->update(['raw_score' => 91]);
        $this->get(route('validator.group.preview', $contest))->assertOk()->assertSee('Awaiting tie-breaker');
        $this->assertDatabaseHas('rank_sum_tie_decisions', ['contest_id' => $contest->id]);
        $this->assertSame('ongoing', $other->status);
    }

    public function test_group_preview_requires_submitted_sheets_and_respects_access_rules(): void
    {
        Role::findOrCreate('validator', 'web');
        Role::findOrCreate('judge', 'web');
        Role::findOrCreate('registrar', 'web');
        $validator = User::factory()->create();
        $validator->assignRole('validator');
        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');
        $contest = Contest::factory()->for(ContestCategory::factory()->create(['type' => 'group']), 'category')->create(['status' => 'ongoing']);
        Criterion::create(['contest_id' => $contest->id, 'group_name' => 'General', 'name' => 'Content', 'weight_percent' => 100, 'max_points' => 100, 'sort' => 1]);
        Contestant::factory()->for($contest)->create();
        $judgeUser = User::factory()->create();
        $judgeUser->assignRole(['judge', 'validator']);
        $judge = Judge::factory()->create(['user_id' => $judgeUser->id]);
        $contest->judges()->attach($judge->id, ['phase' => null]);
        $url = route('validator.group.preview', $contest);

        $this->actingAs($registrar)->get($url)->assertForbidden();
        $this->actingAs($judgeUser)->get(route('validator.index'))->assertDontSee($url);
        $this->get($url)->assertForbidden();
        $this->actingAs($validator)->get($url)->assertRedirect(route('validator.index'))->assertSessionHasErrors('scores');
        $contest->update(['status' => 'locked']);
        $this->get($url)->assertNotFound();
        $individual = Contest::factory()->for(ContestCategory::factory()->create(['type' => 'individual']), 'category')->create();
        $this->get(route('validator.group.preview', $individual))->assertNotFound();
    }

    public function test_validator_can_unpublish_and_unlock_with_an_audited_reason(): void
    {
        Role::findOrCreate('validator', 'web');
        Role::findOrCreate('registrar', 'web');
        $validator = User::factory()->create();
        $validator->assignRole('validator');
        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');
        $contest = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'individual', 'name' => 'Unlock Event']),
            'category'
        )->create([
            'status' => 'published',
            'validator_confirmed_at' => now(),
            'validator_confirmed_by' => $validator->id,
            'confirmed_results_printed_at' => now(),
        ]);
        ContestPhaseVerification::create([
            'contest_id' => $contest->id, 'phase' => 1,
            'verified_by' => $validator->id, 'verified_at' => now(),
        ]);

        $url = route('validator.unlock', $contest);
        $this->actingAs($registrar)->post($url, ['reason' => 'Correction'])->assertForbidden();
        $this->actingAs($validator)->get(route('validator.index'))
            ->assertOk()->assertSee('Unpublish contest')->assertSee($url);
        $this->post($url, ['reason' => '   '])->assertSessionHasErrors('reason');
        $this->assertSame('published', $contest->fresh()->status);
        $this->post($url, ['reason' => 'Remove publication for correction'])->assertSessionHas('status');
        $this->assertSame('locked', $contest->fresh()->status);
        $this->assertNotNull($contest->fresh()->validator_confirmed_at);
        $this->get(route('validator.index'))->assertSee('Unlock contest')->assertSee('retract a phase validation');
        $this->post($url, ['reason' => '  Correct scores  '])->assertSessionHas('status');
        $contest->refresh();
        $this->assertSame('ongoing', $contest->status);
        $this->assertNull($contest->validator_confirmed_at);
        $this->assertNull($contest->confirmed_results_printed_at);
        $this->assertDatabaseHas('contest_phase_verifications', ['contest_id' => $contest->id, 'phase' => 1]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'changed_contest_status_from_published_to_locked',
            'user_id' => $validator->id,
            'model_id' => (string) $contest->id,
        ]);
        $log = AuditLog::query()->where('action', 'changed_contest_status_from_locked_to_ongoing')->firstOrFail();
        $this->assertSame('Correct scores', $log->new['reason']);
        $this->assertSame($validator->id, $log->user_id);
        $this->post($url, ['reason' => 'Already unlocked'])->assertSessionHasErrors('action');
    }

    public function test_validator_cannot_unlock_a_category_where_they_are_assigned_as_a_judge(): void
    {
        Role::findOrCreate('validator', 'web');
        Role::findOrCreate('judge', 'web');
        $validator = User::factory()->create();
        $validator->assignRole(['validator', 'judge']);
        $contest = Contest::factory()->for(ContestCategory::factory()->create(['type' => 'group']), 'category')->create(['status' => 'locked']);
        $judge = Judge::factory()->create(['user_id' => $validator->id]);
        $contest->judges()->attach($judge->id, ['phase' => null]);

        $this->actingAs($validator)->get(route('validator.index'))
            ->assertOk()->assertDontSee(route('validator.unlock', $contest));
        $this->post(route('validator.unlock', $contest), ['reason' => 'Correction'])->assertForbidden();
        $this->assertSame('locked', $contest->fresh()->status);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'changed_contest_status_from_locked_to_ongoing']);
    }

    public function test_validator_filters_exclusive_result_stages_and_tracks_opened_confirmed_print_view(): void
    {
        Role::findOrCreate('validator', 'web');
        Role::findOrCreate('registrar', 'web');
        $validator = User::factory()->create();
        $validator->assignRole('validator');
        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');
        $awaiting = Contest::factory()->for(ContestCategory::factory()->create(['type' => 'group', 'name' => 'AWAITING EVENT']), 'category')->create(['status' => 'ongoing']);
        $locked = Contest::factory()->for(ContestCategory::factory()->create(['type' => 'group', 'name' => 'LOCKED EVENT']), 'category')->create([
            'status' => 'locked', 'validator_confirmed_at' => now(), 'validator_confirmed_by' => $validator->id,
        ]);
        $unconfirmed = Contest::factory()->for(ContestCategory::factory()->create(['type' => 'group', 'name' => 'UNCONFIRMED EVENT']), 'category')->create(['status' => 'locked']);

        $this->actingAs($registrar)->get(route('validator.results', $locked))->assertForbidden();
        $this->assertNull($locked->fresh()->confirmed_results_printed_at);
        $this->actingAs($validator)->get(route('validator.results', $awaiting))->assertNotFound();
        $this->get(route('validator.index', ['result_status' => 'awaiting']))
            ->assertOk()->assertSee('AWAITING EVENT')->assertDontSee('LOCKED EVENT')->assertDontSee('UNCONFIRMED EVENT');
        $this->get(route('validator.index', ['result_status' => 'locked']))
            ->assertSee('LOCKED EVENT')->assertSee('UNCONFIRMED EVENT')->assertDontSee('AWAITING EVENT');
        $this->get(route('validator.results', $locked))->assertOk();
        $this->assertNotNull($locked->fresh()->confirmed_results_printed_at);
        $this->get(route('validator.index', ['result_status' => 'print_opened']))
            ->assertSee('LOCKED EVENT')->assertSee('Confirmed results print view opened')->assertDontSee('UNCONFIRMED EVENT')->assertDontSee('AWAITING EVENT');
        $this->get(route('validator.index', ['result_status' => 'locked']))
            ->assertSee('UNCONFIRMED EVENT')->assertDontSee('LOCKED EVENT');

        app(ContestStatusService::class)->change($locked->fresh(), 'unlock', $validator->id, '127.0.0.1');
        $this->assertNull($locked->fresh()->confirmed_results_printed_at);
        $this->assertNull($locked->fresh()->validator_confirmed_at);
        $this->get(route('validator.results', $locked))->assertNotFound();
        $this->get(route('validator.index', ['result_status' => 'awaiting']))->assertSee('LOCKED EVENT');
    }

    public function test_validator_prints_selected_categories_without_bypassing_confirmation_or_conflict_checks(): void
    {
        foreach (['validator', 'judge', 'registrar'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        $validator = User::factory()->create();
        $validator->assignRole(['validator', 'judge']);
        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');
        $category = ContestCategory::factory()->create(['type' => 'individual', 'name' => 'Batch News']);
        $otherCategory = ContestCategory::factory()->create(['type' => 'individual', 'name' => 'Batch Editorial']);
        $groupCategory = ContestCategory::factory()->create(['type' => 'group', 'name' => 'Batch Group']);
        $restricted = ContestCategory::factory()->create(['type' => 'individual', 'name' => 'Restricted Event']);
        $confirmed = Contest::factory()->for($category, 'category')->create([
            'level' => 'Elementary', 'language' => 'English', 'status' => 'locked',
            'validator_confirmed_at' => now(), 'validator_confirmed_by' => $validator->id,
        ]);
        $confirmedOtherLevel = Contest::factory()->for($category, 'category')->create([
            'level' => 'Secondary', 'language' => 'Filipino', 'status' => 'published',
            'validator_confirmed_at' => now(), 'validator_confirmed_by' => $validator->id,
        ]);
        $pending = Contest::factory()->for($otherCategory, 'category')->create(['status' => 'ongoing']);
        $group = Contest::factory()->for($groupCategory, 'category')->create([
            'status' => 'locked', 'validator_confirmed_at' => now(), 'validator_confirmed_by' => $validator->id,
        ]);
        $restrictedContest = Contest::factory()->for($restricted, 'category')->create([
            'status' => 'locked', 'validator_confirmed_at' => now(), 'validator_confirmed_by' => $validator->id,
        ]);
        $judge = Judge::factory()->create(['user_id' => $validator->id]);
        $restrictedContest->judges()->attach($judge->id, ['phase' => 1]);
        foreach ([[$confirmed, 'First Learner'], [$confirmedOtherLevel, 'Other Level Learner'], [$group, 'Group Entry'], [$pending, 'Pending Learner']] as [$contest, $name]) {
            $entry = Contestant::factory()->for($contest)->create(['full_name' => $name]);
            FinalResult::create(['contest_id' => $contest->id, 'contestant_id' => $entry->id, 'final_rank' => 1]);
            if ($contest->is($confirmed)) {
                ContestPhaseVerification::create(['contest_id' => $contest->id, 'phase' => 1, 'verified_by' => $validator->id, 'verified_at' => now()]);
                PhaseResult::create(['contest_id' => $contest->id, 'contestant_id' => $entry->id, 'phase' => 1, 'total_score' => 81.23, 'rank' => 1]);
                PhaseResult::create(['contest_id' => $contest->id, 'contestant_id' => $entry->id, 'phase' => 2, 'total_score' => 97.31, 'rank' => 1]);
            }
        }
        $resultsUrl = route('validator.categories.results', ['category_ids' => [$category->id, $groupCategory->id, $otherCategory->id]]);
        $comparisonUrl = route('validator.categories.phase-comparison', ['category_ids' => [$category->id, $otherCategory->id]]);
        $this->actingAs($registrar)->get($resultsUrl)->assertForbidden();
        $this->actingAs($validator)->get(route('validator.index'))->assertSee('Print selected confirmed results')->assertSee('Print selected phase comparisons');
        $this->get(route('validator.categories.results', ['category_ids' => [$category->id, $restricted->id]]))->assertForbidden();
        $this->assertNull($confirmed->fresh()->confirmed_results_printed_at);
        $this->get($resultsUrl)->assertOk()->assertSee('First Learner')->assertSee('Other Level Learner')
            ->assertSee('Group Entry')->assertDontSee('Pending Learner')->assertSee('No confirmed results available for Batch Editorial');
        $this->assertNotNull($confirmed->fresh()->confirmed_results_printed_at);
        $this->assertNotNull($confirmedOtherLevel->fresh()->confirmed_results_printed_at);
        $this->assertNotNull($group->fresh()->confirmed_results_printed_at);
        $this->assertNull($pending->fresh()->confirmed_results_printed_at);
        $this->get($comparisonUrl)->assertOk()->assertSee('First Learner')->assertSee('81.23')
            ->assertSee('Not verified; results are not included.')->assertDontSee('97.31');
        $this->get(route('validator.categories.phase-comparison', ['category_ids' => [$restricted->id]]))->assertForbidden();
        $this->get(route('validator.categories.phase-comparison', ['category_ids' => [$groupCategory->id]]))->assertStatus(422);
        $this->get(route('validator.categories.results'))->assertSessionHasErrors('category_ids');
    }

    public function test_validator_can_print_last_saved_ranking_before_lock_without_confirming_it(): void
    {
        Role::findOrCreate('validator', 'web');
        Role::findOrCreate('registrar', 'web');
        $validator = User::factory()->create();
        $validator->assignRole('validator');
        $contest = Contest::factory()
            ->for(ContestCategory::factory()->create(['type' => 'individual']), 'category')
            ->create(['status' => 'ongoing']);
        $first = Contestant::factory()->for($contest)->create(['full_name' => 'First Learner']);
        $tied = Contestant::factory()->for($contest)->create(['full_name' => 'Tied Learner']);
        FinalResult::create([
            'contest_id' => $contest->id, 'contestant_id' => $first->id,
            'rank_sum' => 3, 'final_rank' => 1,
        ]);
        FinalResult::create([
            'contest_id' => $contest->id, 'contestant_id' => $tied->id,
            'rank_sum' => 6, 'final_rank' => null, 'needs_committee_decision' => true,
        ]);

        $url = route('validator.ranking.print', $contest);
        $this->actingAs($validator)->get(route('validator.index'))
            ->assertOk()->assertSee($url)->assertSee('Print preliminary final ranking');
        $this->get($url)->assertOk()
            ->assertSee('Preliminary Final Ranking')
            ->assertSee('last saved ranking and may be outdated')
            ->assertSeeInOrder(['First Learner', 'Awaiting tie-breaker', 'Tied Learner'])
            ->assertDontSee('Confirmed Final Results')
            ->assertDontSee('Validated by:')
            ->assertDontSee("Validator's signature");
        $this->assertNull($contest->fresh()->confirmed_results_printed_at);
        $this->assertNull($contest->fresh()->validator_confirmed_at);
        $this->assertDatabaseCount('final_results', 2);
        $this->assertDatabaseHas('final_results', ['contestant_id' => $tied->id, 'needs_committee_decision' => true]);

        $empty = Contest::factory()->for(ContestCategory::factory()->create(['type' => 'group']), 'category')
            ->create(['status' => 'draft']);
        $this->get(route('validator.ranking.print', $empty))
            ->assertOk()->assertSee('No saved results.')->assertSee('Ask an administrator to recompute');

        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');
        $this->actingAs($registrar)->get($url)->assertForbidden();

        $judge = Judge::factory()->create(['user_id' => $validator->id]);
        $contest->judges()->attach($judge, ['phase' => 1]);
        $this->actingAs($validator)->get(route('validator.index'))->assertDontSee($url);
        $this->get($url)->assertForbidden();

        $contest->judges()->detach($judge);
        $contest->update(['status' => 'locked']);
        $this->get($url)->assertNotFound();
        $this->assertNull($contest->fresh()->confirmed_results_printed_at);
    }

    public function test_validator_filters_contests_by_level_medium_and_blind_code(): void
    {
        Role::findOrCreate('validator', 'web');
        $validator = User::factory()->create();
        $validator->assignRole('validator');
        $matching = Contest::factory()->for(
            ContestCategory::factory()->create(['name' => 'Matched Category']),
            'category'
        )->create(['level' => 'Elementary', 'language' => 'English']);
        $other = Contest::factory()->for(
            ContestCategory::factory()->create(['name' => 'Unmatched Category']),
            'category'
        )->create(['level' => 'Secondary', 'language' => 'English']);
        $contestant = Contestant::factory()->for($matching)->create();
        PhaseCode::create([
            'contest_id' => $matching->id,
            'contestant_id' => $contestant->id,
            'phase' => 1,
            'suffix' => 1,
            'code' => 'FILTER-082',
        ]);
        Contestant::factory()->for($other)->create(['pen_name' => 'FILTER-082']);

        $this->actingAs($validator)
            ->get(route('validator.index', ['level' => 'Elementary', 'medium' => 'English', 'code' => '082']))
            ->assertOk()
            ->assertSee('Matched Category')
            ->assertDontSee('Unmatched Category');
        $this->get(route('validator.index', ['code' => 'not-present']))
            ->assertOk()
            ->assertDontSee('Matched Category')
            ->assertDontSee('Unmatched Category');
    }

    public function test_validator_can_print_two_code_only_stickers_per_entry_across_a4_sheets(): void
    {
        Role::findOrCreate('validator', 'web');
        $validator = User::factory()->create();
        $validator->assignRole('validator');
        $category = ContestCategory::factory()->create(['type' => 'individual', 'name' => 'Sticker Contest']);
        $contest = Contest::factory()->for($category, 'category')->create();
        $division = Division::factory()->create();

        for ($number = 1; $number <= 16; $number++) {
            $entry = Contestant::factory()->for($contest)->for($division)->create([
                'full_name' => 'PRIVATE LEARNER '.$number,
                'school' => 'PRIVATE SCHOOL',
                'coach' => 'PRIVATE COACH',
            ]);
            PhaseCode::factory()->create([
                'contest_id' => $contest->id,
                'contestant_id' => $entry->id,
                'phase' => 1,
                'suffix' => $number,
                'code' => 'P1-STICKER-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT),
            ]);
        }

        $noEntry = Contestant::factory()->for($contest)->for($division)->create(['full_name' => 'NO ENTRY']);
        PhaseCode::factory()->create([
            'contest_id' => $contest->id,
            'contestant_id' => $noEntry->id,
            'phase' => 1,
            'suffix' => 17,
            'code' => 'P1-NO-ENTRY',
        ]);

        $this->actingAs($validator)
            ->get(route('validator.index'))
            ->assertOk()
            ->assertSee('Print blind-code stickers');

        $this->get(route('validator.blind-code-stickers', ['contest_id' => $contest->id, 'phase' => 1]))
            ->assertOk()
            ->assertSee('P1-STICKER-0001')
            ->assertDontSee('P1-NO-ENTRY')
            ->assertDontSee('PRIVATE LEARNER')
            ->assertDontSee('PRIVATE SCHOOL')
            ->assertDontSee('PRIVATE COACH')
            ->assertViewHas('sheets', function ($sheets): bool {
                $this->assertSame([30, 2], $sheets->map->count()->all());
                $labels = $sheets->flatten()->all();
                $this->assertSame(array_fill(0, 16, 2), array_values(array_count_values($labels)));
                $this->assertSame('P1-STICKER-0001', $labels[0]);
                $this->assertSame($labels[0], $labels[1]);
                $this->assertSame('P1-STICKER-0016', $labels[30]);
                $this->assertSame($labels[30], $labels[31]);

                return true;
            });
    }

    public function test_sticker_printing_obeys_phase_and_role_restrictions_for_each_contest_type(): void
    {
        Role::findOrCreate('validator', 'web');
        Role::findOrCreate('registrar', 'web');
        $validator = User::factory()->create();
        $validator->assignRole('validator');
        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');
        $individual = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'individual']),
            'category'
        )->create();
        $group = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'group']),
            'category'
        )->create();
        $paper = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'school_paper']),
            'category'
        )->create();
        $entry = Contestant::factory()->for($individual)->create();
        PhaseCode::factory()->create([
            'contest_id' => $individual->id,
            'contestant_id' => $entry->id,
            'phase' => 2,
            'code' => 'P2-READY',
        ]);
        $groupEntry = Contestant::factory()->for($group)->create();
        PhaseCode::factory()->create([
            'contest_id' => $group->id,
            'contestant_id' => $groupEntry->id,
            'phase' => 1,
            'code' => 'P1-GROUP',
        ]);

        $this->actingAs($registrar)
            ->get(route('validator.blind-code-stickers', ['contest_id' => $group->id, 'phase' => 1]))
            ->assertForbidden();
        $this->actingAs($validator)
            ->get(route('validator.blind-code-stickers', ['contest_id' => $individual->id, 'phase' => 2]))
            ->assertNotFound();
        $this->get(route('validator.blind-code-stickers', ['contest_id' => $group->id, 'phase' => 2]))
            ->assertNotFound();

        ContestPhaseVerification::create([
            'contest_id' => $individual->id,
            'phase' => 1,
            'verified_by' => $validator->id,
            'verified_at' => now(),
        ]);
        $this->get(route('validator.blind-code-stickers', ['contest_id' => $individual->id, 'phase' => 2]))
            ->assertOk()
            ->assertSee('P2-READY');
        $this->get(route('validator.blind-code-stickers', ['contest_id' => $group->id, 'phase' => 1]))
            ->assertOk()
            ->assertSee('P1-GROUP');
        $this->get(route('validator.blind-code-stickers', ['contest_id' => $paper->id, 'phase' => 1]))
            ->assertOk()
            ->assertSee('No blind codes are available')
            ->assertDontSee('onclick="window.print()"', false);
    }

    public function test_group_blind_code_printouts_are_sorted_by_division_without_identifying_entries(): void
    {
        Role::findOrCreate('validator', 'web');
        $validator = User::factory()->create();
        $validator->assignRole('validator');
        $contest = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'group', 'name' => 'Broadcast Contest']),
            'category'
        )->create();
        $alpha = Division::factory()->create(['name' => 'Alpha Division']);
        $zeta = Division::factory()->create(['name' => 'Zeta Division']);

        foreach ([[$zeta, 1], [$alpha, 2]] as [$division, $suffix]) {
            $entry = Contestant::factory()->for($contest)->for($division)->create([
                'full_name' => 'PRIVATE TEAM '.$suffix,
                'school' => 'PRIVATE SCHOOL',
            ]);
            PhaseCode::factory()->create([
                'contest_id' => $contest->id,
                'contestant_id' => $entry->id,
                'phase' => 1,
                'suffix' => $suffix,
                'code' => sprintf('P1-GROUP-%04d', $suffix),
            ]);
        }

        $noEntry = Contestant::factory()->for($contest)->for($alpha)->create(['full_name' => 'NO ENTRY']);
        PhaseCode::factory()->create([
            'contest_id' => $contest->id,
            'contestant_id' => $noEntry->id,
            'phase' => 1,
            'suffix' => 3,
            'code' => 'P1-NO-ENTRY',
        ]);

        $this->actingAs($validator)->get(route('validator.index'))
            ->assertOk()
            ->assertSee(route('validator.blind-codes'))
            ->assertSee('Print blind codes');

        foreach (['validator.blind-codes', 'validator.blind-code-stickers'] as $route) {
            $this->get(route($route, ['contest_id' => $contest->id, 'phase' => 1]))
                ->assertOk()
                ->assertSeeInOrder(['P1-GROUP-0002', 'P1-GROUP-0001'])
                ->assertDontSee('P1-NO-ENTRY')
                ->assertDontSee('Alpha Division')
                ->assertDontSee('Zeta Division')
                ->assertDontSee('PRIVATE TEAM')
                ->assertDontSee('PRIVATE SCHOOL');
            $this->get(route($route, ['contest_id' => $contest->id, 'phase' => 2]))
                ->assertNotFound();
        }

        $this->get(route('validator.blind-codes', ['contest_id' => $contest->id, 'phase' => 1]))
            ->assertOk()
            ->assertSee('class="blind-code-cards"', false)
            ->assertSee('border: 1px dashed #555', false);

        $this->get(route('validator.blind-code-stickers', ['contest_id' => $contest->id, 'phase' => 1]))
            ->assertViewHas('sheets', fn ($sheets): bool => $sheets->flatten()->all() === [
                'P1-GROUP-0002', 'P1-GROUP-0002', 'P1-GROUP-0001', 'P1-GROUP-0001',
            ]);
        $this->get(route('validator.phase-two-codes', $contest))->assertNotFound();

        $paper = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'school_paper']),
            'category'
        )->create();
        $this->get(route('validator.blind-codes', ['contest_id' => $paper->id, 'phase' => 1]))
            ->assertOk()
            ->assertSee('No blind codes are available');
    }

    public function test_registrar_can_register_but_cannot_open_validator(): void
    {
        Role::findOrCreate('registrar', 'web');
        Role::findOrCreate('validator', 'web');

        $category = ContestCategory::factory()->create([
            'name' => 'News Writing',
            'type' => 'individual',
        ]);
        $contest = Contest::factory()->for($category, 'category')->create([
            'status' => 'ongoing',
        ]);
        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');

        $this->actingAs($registrar)
            ->get(route('admin.registrations.index'))
            ->assertOk();

        $this->actingAs($registrar)
            ->get(route('validator.index'))
            ->assertForbidden();
    }

    public function test_validator_confirmation_locks_individual_contest_and_prints_phase_two_codes(): void
    {
        Role::findOrCreate('validator', 'web');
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
        $division = Division::factory()->create(['code' => 'ADN']);
        $contestant = Contestant::factory()->for($division)->for($contest)->create([
            'pen_name' => 'ADN-001-E',
        ]);

        $judgeUser = User::factory()->create();
        $judgeUser->assignRole('judge');
        $judge = Judge::create([
            'user_id' => $judgeUser->id,
            'name' => 'Test Judge',
        ]);

        foreach ([1, 2, 3] as $phase) {
            $contest->judges()->attach($judge->id, ['phase' => $phase]);
            $sheet = JudgeScoreSheet::create([
                'contest_id' => $contest->id,
                'judge_id' => $judge->id,
                'phase' => $phase,
                'status' => 'submitted',
                'submitted_at' => now(),
            ]);
            if ($phase === 1) {
                foreach (['First Encoder', 'Second Encoder'] as $name) {
                    $encoder = User::factory()->create(['name' => $name]);
                    AuditLog::create([
                        'user_id' => $encoder->id,
                        'action' => 'saved_score_draft',
                        'model' => JudgeScoreSheet::class,
                        'model_id' => (string) $sheet->id,
                        'ip' => '127.0.0.1',
                    ]);
                }
            }
            Score::create([
                'contest_id' => $contest->id,
                'contestant_id' => $contestant->id,
                'judge_id' => $judge->id,
                'phase' => $phase,
                'criterion_id' => $criterion->id,
                'raw_score' => 90 - $phase,
            ]);
            PhaseCode::create([
                'contest_id' => $contest->id,
                'contestant_id' => $contestant->id,
                'phase' => $phase,
                'suffix' => 1,
                'code' => "ADN-001-P{$phase}",
            ]);
        }

        $validator = User::factory()->create(['name' => 'Validator Ada']);
        $validator->assignRole('validator');

        $this->actingAs($validator)
            ->get(route('validator.index'))
            ->assertOk()
            ->assertSee('Print Blind Codes by Contest')
            ->assertSee('Verify Results After Phase 1')
            ->assertDontSee('Verify Results After Phase 2')
            ->assertDontSee('Verify Results After Phase 3');

        $this->get(route('validator.phase.results', [$contest, 1]))->assertNotFound();
        $this->get(route('validator.results', $contest))->assertNotFound();

        $this->actingAs($validator)
            ->get(route('validator.blind-codes', ['contest_id' => $contest->id, 'phase' => 2]))
            ->assertOk()
            ->assertSee('ADN-001-P2');

        $this->get(route('validator.blind-codes', ['contest_id' => $contest->id, 'phase' => 3]))
            ->assertOk()
            ->assertSee('ADN-001-P3');

        $this->actingAs($judgeUser)
            ->get(route('judge.score-sheets.edit', ['contest' => $contest, 'phase' => 2]))
            ->assertOk();

        $this->actingAs($validator)
            ->post(route('validator.phase.verify', [$contest, 3]))
            ->assertSessionHasErrors('phase');

        $this->get(route('validator.phase.preview', [$contest, 1]))
            ->assertOk()
            ->assertSee('ADN-001-P1')
            ->assertSee('89.00')
            ->assertSee('First Encoder, Second Encoder')
            ->assertSee('data-code-row="ADN-001-P1"', false)
            ->assertSee('Preliminary preview only');

        $this->assertDatabaseMissing('phase_results', [
            'contest_id' => $contest->id,
            'contestant_id' => $contestant->id,
            'phase' => 1,
        ]);
        $this->assertDatabaseMissing('contest_phase_verifications', [
            'contest_id' => $contest->id,
            'phase' => 1,
        ]);

        $this->post(route('validator.phase.verify', [$contest, 1]))
            ->assertSessionHas('status', 'Phase 1 results verified.');

        $this->get(route('validator.index'))
            ->assertOk()
            ->assertSee('Phase 1 verified by Validator Ada')
            ->assertSee('Print Phase 1 results');

        Score::query()->where('contest_id', $contest->id)->where('phase', 1)->update(['raw_score' => 80]);
        $this->get(route('validator.phase.results', [$contest, 1]))
            ->assertOk()
            ->assertSee('Validated Phase 1 Results')
            ->assertSee('Validator Ada')
            ->assertSee('First Encoder, Second Encoder')
            ->assertSee('ADN-001-P1')
            ->assertSee('89.00')
            ->assertDontSee($contestant->full_name)
            ->assertDontSee('80.00');
        Score::query()->where('contest_id', $contest->id)->where('phase', 1)->update(['raw_score' => 89]);

        $this->actingAs($judgeUser)
            ->get(route('judge.score-sheets.edit', ['contest' => $contest, 'phase' => 2]))
            ->assertOk();

        $secondValidator = User::factory()->create(['name' => 'Validator Bea']);
        $secondValidator->assignRole('validator');
        $this->actingAs($secondValidator)
            ->post(route('validator.phase.verify', [$contest, 2]))
            ->assertSessionHas('status', 'Phase 2 results verified.');

        $this->get(route('validator.index'))
            ->assertSee('Phase 1 verified by Validator Ada')
            ->assertSee('Phase 2 verified by Validator Bea');
        $this->get(route('validator.phase.results', [$contest, 2]))
            ->assertOk()
            ->assertSee('Validator Bea')
            ->assertSee('ADN-001-P2')
            ->assertSee('88.00');

        $this->actingAs($judgeUser)
            ->get(route('judge.score-sheets.edit', ['contest' => $contest, 'phase' => 3]))
            ->assertOk();

        $this->actingAs($validator)
            ->post(route('validator.confirm', $contest))
            ->assertSessionHasErrors('contest');

        $this->actingAs($validator)
            ->post(route('validator.phase.verify', [$contest, 3]))
            ->assertSessionHas('status', 'Phase 3 results verified.');

        $this->assertDatabaseHas('contest_phase_verifications', [
            'contest_id' => $contest->id,
            'phase' => 1,
        ]);
        $this->assertDatabaseHas('contest_phase_verifications', [
            'contest_id' => $contest->id,
            'phase' => 2,
        ]);
        $this->assertDatabaseHas('contest_phase_verifications', [
            'contest_id' => $contest->id,
            'phase' => 3,
        ]);
        $this->assertDatabaseHas('phase_results', [
            'contest_id' => $contest->id,
            'contestant_id' => $contestant->id,
            'phase' => 1,
        ]);
        $this->assertDatabaseHas('phase_results', [
            'contest_id' => $contest->id,
            'contestant_id' => $contestant->id,
            'phase' => 2,
        ]);
        $this->assertDatabaseHas('phase_results', [
            'contest_id' => $contest->id,
            'contestant_id' => $contestant->id,
            'phase' => 3,
        ]);

        $this->actingAs($validator)
            ->post(route('validator.phase.verify', [$contest, 1]))
            ->assertSessionHasErrors('phase');

        $this->actingAs($validator)
            ->post(route('validator.confirm', $contest))
            ->assertSessionHas('status');

        $contest->refresh();
        $this->assertSame('locked', $contest->status);
        $this->assertNotNull($contest->validator_confirmed_at);
        $this->assertSame($validator->id, $contest->validator_confirmed_by);

        $this->get(route('validator.index'))
            ->assertOk()
            ->assertSee('Confirmed by Validator Ada')
            ->assertSee('Print confirmed results');
        $this->get(route('validator.results', $contest))
            ->assertOk()
            ->assertSee('Confirmed Final Results')
            ->assertSee('Validator Ada')
            ->assertSee($contestant->full_name)
            ->assertSee('ADN-001-E')
            ->assertSee('Phase 2 Blind Code')
            ->assertSee('Phase 3 Blind Code')
            ->assertSee('ADN-001-P2')
            ->assertSee('ADN-001-P3');
        $contest->update(['status' => 'ongoing']);
        $this->get(route('validator.results', $contest))->assertNotFound();

        $this->actingAs($validator)
            ->get(route('validator.phase-two-codes', $contest))
            ->assertOk()
            ->assertSee('ADN-001-P2');
    }

    public function test_mobile_journalism_can_be_confirmed_after_phase_one_only(): void
    {
        Role::findOrCreate('validator', 'web');
        Role::findOrCreate('judge', 'web');
        $validator = User::factory()->create(['name' => 'Mobile Validator']);
        $validator->assignRole('validator');
        $judgeUser = User::factory()->create();
        $judgeUser->assignRole('judge');
        $judge = Judge::create(['user_id' => $judgeUser->id, 'name' => 'Mobile Judge']);
        $contest = Contest::factory()
            ->for(ContestCategory::factory()->create([
                'name' => 'Mobile Journalism',
                'type' => 'individual',
            ]), 'category')
            ->create(['status' => 'ongoing']);
        $criterion = Criterion::create([
            'contest_id' => $contest->id,
            'group_name' => 'General',
            'name' => 'Content',
            'weight_percent' => 100,
            'max_points' => 100,
            'sort' => 1,
        ]);
        $contestant = Contestant::factory()->for($contest)->create();
        $contest->judges()->attach($judge->id, ['phase' => 1]);
        JudgeScoreSheet::create([
            'contest_id' => $contest->id,
            'judge_id' => $judge->id,
            'phase' => 1,
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);
        Score::create([
            'contest_id' => $contest->id,
            'contestant_id' => $contestant->id,
            'judge_id' => $judge->id,
            'phase' => 1,
            'criterion_id' => $criterion->id,
            'raw_score' => 90,
        ]);

        $this->actingAs($validator)
            ->post(route('validator.phase.verify', [$contest, 2]))
            ->assertSessionHasErrors('phase');
        $this->post(route('validator.phase.verify', [$contest, 1]))
            ->assertSessionHas('status', 'Phase 1 results verified.');
        $this->post(route('validator.confirm', $contest))
            ->assertSessionHas('status', 'Validator confirmed the results and locked the contest.');

        $this->assertDatabaseHas('contests', ['id' => $contest->id, 'status' => 'locked']);
        $this->assertDatabaseHas('final_results', [
            'contest_id' => $contest->id,
            'contestant_id' => $contestant->id,
            'rank_sum' => 1,
            'final_rank' => 1,
        ]);
    }

    public function test_confirmation_keeps_recomputed_results_when_committee_tie_break_is_required(): void
    {
        Role::findOrCreate('validator', 'web');
        $validator = User::factory()->create();
        $validator->assignRole('validator');
        $category = ContestCategory::factory()->create(['type' => 'individual']);
        $contest = Contest::factory()->for($category, 'category')->create(['status' => 'ongoing']);
        $criterion = Criterion::create([
            'contest_id' => $contest->id, 'group_name' => 'General', 'name' => 'Content',
            'weight_percent' => 100, 'max_points' => 100, 'sort' => 1,
        ]);
        $judge = Judge::factory()->create();
        $contestants = Contestant::factory()->count(2)->for($contest)->create();
        foreach ([1, 2, 3] as $phase) {
            $contest->judges()->attach($judge->id, ['phase' => $phase]);
            JudgeScoreSheet::create([
                'contest_id' => $contest->id, 'judge_id' => $judge->id, 'phase' => $phase, 'status' => 'submitted',
            ]);
            ContestPhaseVerification::create([
                'contest_id' => $contest->id, 'phase' => $phase,
                'verified_by' => $validator->id, 'verified_at' => now(),
            ]);
            foreach ($contestants as $contestant) {
                Score::create([
                    'contest_id' => $contest->id, 'contestant_id' => $contestant->id,
                    'judge_id' => $judge->id, 'phase' => $phase, 'criterion_id' => $criterion->id, 'raw_score' => 90,
                ]);
            }
        }

        $this->actingAs($validator)->post(route('validator.confirm', $contest))->assertSessionHasErrors('contest');
        foreach ($contestants as $contestant) {
            $this->assertDatabaseHas('final_results', [
                'contest_id' => $contest->id, 'contestant_id' => $contestant->id, 'needs_committee_decision' => true,
            ]);
        }
        $this->assertSame('ongoing', $contest->fresh()->status);
        $this->get(route('validator.index'))->assertSee('Resolve rank-sum ties');
        $this->get(route('validator.ties', $contest))->assertOk()->assertSee('Decision made by')->assertSee('Judge')->assertSee('Validator');
        $url = route('validator.ties.resolve', [$contest, 3]);
        $this->post($url, [
            'decision_source' => 'judge', 'note' => 'Judge Ada decision',
            'ranks' => [$contestants[0]->id => 1, $contestants[1]->id => 1],
        ])->assertSessionHasErrors('ranks');
        $this->post($url, [
            'decision_source' => 'judge', 'note' => 'Judge Ada decision',
            'ranks' => [$contestants[0]->id => 2, $contestants[1]->id => 1],
        ])->assertSessionHas('status', 'Tie decision saved.');
        $this->assertDatabaseHas('rank_sum_tie_decisions', ['contest_id' => $contest->id, 'decision_source' => 'judge']);
        $this->assertDatabaseHas('final_results', ['contestant_id' => $contestants[0]->id, 'final_rank' => 2, 'needs_committee_decision' => false]);

        Score::query()->where('contest_id', $contest->id)->where('phase', 1)->update(['raw_score' => 91]);
        app(ContestTabulationService::class)->recompute($contest);
        $this->assertDatabaseMissing('rank_sum_tie_decisions', ['contest_id' => $contest->id]);
        $this->assertDatabaseHas('final_results', ['contestant_id' => $contestants[0]->id, 'final_rank' => null, 'needs_committee_decision' => true]);
        $this->post($url, [
            'decision_source' => 'validator', 'note' => 'Validator decision',
            'ranks' => [$contestants[0]->id => 2, $contestants[1]->id => 1],
        ])->assertSessionHas('status', 'Tie decision saved.');
        $this->post(route('validator.confirm', $contest))->assertSessionHas('status');
        $this->assertSame('locked', $contest->fresh()->status);
        $this->assertDatabaseHas('final_results', ['contestant_id' => $contestants[0]->id, 'final_rank' => 2, 'needs_committee_decision' => false]);
    }

    public function test_group_rank_sum_ties_can_only_use_their_own_available_ranks(): void
    {
        Role::findOrCreate('validator', 'web');
        $validator = User::factory()->create();
        $validator->assignRole('validator');
        $contest = Contest::factory()->for(ContestCategory::factory()->create(['type' => 'group']), 'category')->create(['status' => 'ongoing']);
        $criterion = Criterion::create([
            'contest_id' => $contest->id, 'group_name' => 'General', 'name' => 'Content', 'weight_percent' => 100, 'max_points' => 100, 'sort' => 1,
        ]);
        $judge = Judge::factory()->create();
        $contest->judges()->attach($judge->id, ['phase' => null]);
        JudgeScoreSheet::create(['contest_id' => $contest->id, 'judge_id' => $judge->id, 'phase' => null, 'status' => 'submitted']);
        $entries = Contestant::factory()->count(3)->for($contest)->create();
        foreach ([100, 90, 90] as $index => $score) {
            Score::create([
                'contest_id' => $contest->id, 'contestant_id' => $entries[$index]->id,
                'judge_id' => $judge->id, 'phase' => null, 'criterion_id' => $criterion->id, 'raw_score' => $score,
            ]);
        }
        $this->actingAs($validator)->post(route('validator.confirm', $contest))->assertSessionHasErrors('contest');
        $this->get(route('validator.ties', $contest))->assertOk()->assertSee('available ranks 2–3');
        $url = route('validator.ties.resolve', [$contest, 2]);
        $this->post($url, ['decision_source' => 'validator', 'note' => 'Decision', 'ranks' => [
            $entries[1]->id => 1, $entries[2]->id => 2,
        ]])->assertSessionHasErrors('ranks');
        $this->post($url, ['decision_source' => 'validator', 'note' => 'Decision', 'ranks' => [
            $entries[1]->id => 3, $entries[2]->id => 2,
        ]])->assertSessionHas('status');
        $this->get(route('validator.ties', $contest))->assertSee('Reopen decision');
        $this->delete(route('validator.ties.reopen', [$contest, 2]))->assertSessionHas('status', 'Tie decision reopened.');
        $this->assertDatabaseHas('final_results', ['contestant_id' => $entries[1]->id, 'final_rank' => null, 'needs_committee_decision' => true]);
        $this->post($url, ['decision_source' => 'validator', 'note' => 'Corrected decision', 'ranks' => [
            $entries[1]->id => 3, $entries[2]->id => 2,
        ]])->assertSessionHas('status');
        $this->post(route('validator.confirm', $contest))->assertSessionHas('status');
        $this->assertDatabaseHas('final_results', ['contestant_id' => $entries[0]->id, 'final_rank' => 1]);
        $this->assertDatabaseHas('final_results', ['contestant_id' => $entries[1]->id, 'final_rank' => 3]);
        $this->post($url, ['decision_source' => 'validator', 'note' => 'Decision', 'ranks' => [
            $entries[1]->id => 3, $entries[2]->id => 2,
        ]])->assertSessionHasErrors('contest');
    }

    public function test_group_tie_decision_requires_unique_top_three_and_shares_rank_four(): void
    {
        Role::findOrCreate('validator', 'web');
        $validator = User::factory()->create();
        $validator->assignRole('validator');
        $contest = Contest::factory()->for(ContestCategory::factory()->create(['type' => 'group']), 'category')
            ->create(['status' => 'ongoing']);
        $criterion = Criterion::create([
            'contest_id' => $contest->id, 'group_name' => 'General', 'name' => 'Content',
            'weight_percent' => 100, 'max_points' => 100, 'sort' => 1,
        ]);
        $judge = Judge::factory()->create();
        $contest->judges()->attach($judge);
        JudgeScoreSheet::create(['contest_id' => $contest->id, 'judge_id' => $judge->id, 'status' => 'submitted']);
        $entries = Contestant::factory()->count(6)->for($contest)->create();
        foreach ([100, 90, 90, 90, 90, 80] as $index => $score) {
            Score::create([
                'contest_id' => $contest->id, 'contestant_id' => $entries[$index]->id,
                'judge_id' => $judge->id, 'criterion_id' => $criterion->id, 'raw_score' => $score,
            ]);
        }

        $this->actingAs($validator)->post(route('validator.confirm', $contest))->assertSessionHasErrors('contest');
        $this->get(route('validator.ties', $contest))->assertSee('Ranks 1 to 3 must be unique');
        $url = route('validator.ties.resolve', [$contest, 2]);
        foreach ([[2, 2, 4, 4], [2, 3, 3, 4], [2, 3, 4, 5], [3, 3, 3, 3]] as $ranks) {
            $this->post($url, ['decision_source' => 'validator', 'note' => 'Review', 'ranks' => [
                $entries[1]->id => $ranks[0], $entries[2]->id => $ranks[1],
                $entries[3]->id => $ranks[2], $entries[4]->id => $ranks[3],
            ]])->assertSessionHasErrors('ranks');
        }
        $this->post($url, ['decision_source' => 'validator', 'note' => 'Retain the tie', 'ranks' => [
            $entries[1]->id => 2, $entries[2]->id => 3, $entries[3]->id => 4, $entries[4]->id => 4,
        ]])->assertSessionHas('status', 'Tie decision saved.');
        $this->post(route('validator.confirm', $contest))->assertSessionHasNoErrors();
        $this->assertSame('locked', $contest->fresh()->status);
        foreach ([1, 2, 3, 4, 4, 6] as $index => $rank) {
            $this->assertDatabaseHas('final_results', [
                'contest_id' => $contest->id, 'contestant_id' => $entries[$index]->id,
                'final_rank' => $rank, 'needs_committee_decision' => false,
            ]);
        }
        $this->assertDatabaseHas('overall_points', [
            'contest_id' => $contest->id, 'division_id' => $entries[1]->division_id,
            'rank' => 2, 'points_awarded' => 7,
        ]);
        $this->assertDatabaseHas('overall_points', [
            'contest_id' => $contest->id, 'division_id' => $entries[2]->division_id,
            'rank' => 3, 'points_awarded' => 5,
        ]);
    }

    public function test_group_ties_below_third_are_retained_without_a_decision(): void
    {
        Role::findOrCreate('validator', 'web');
        $validator = User::factory()->create();
        $validator->assignRole('validator');
        $contest = Contest::factory()->for(ContestCategory::factory()->create(['type' => 'group']), 'category')
            ->create(['status' => 'ongoing']);
        $criterion = Criterion::create([
            'contest_id' => $contest->id, 'group_name' => 'General', 'name' => 'Content',
            'weight_percent' => 100, 'max_points' => 100, 'sort' => 1,
        ]);
        $judge = Judge::factory()->create();
        $contest->judges()->attach($judge);
        JudgeScoreSheet::create(['contest_id' => $contest->id, 'judge_id' => $judge->id, 'status' => 'submitted']);
        $entries = Contestant::factory()->count(6)->for($contest)->create();
        foreach ([100, 90, 80, 70, 70, 60] as $index => $score) {
            Score::create([
                'contest_id' => $contest->id, 'contestant_id' => $entries[$index]->id,
                'judge_id' => $judge->id, 'criterion_id' => $criterion->id, 'raw_score' => $score,
            ]);
        }
        DB::table('rank_sum_tie_decisions')->insert([
            'contest_id' => $contest->id, 'rank_sum' => 4, 'fingerprint' => str_repeat('a', 64),
            'ranks' => json_encode([$entries[3]->id => 4, $entries[4]->id => 5], JSON_THROW_ON_ERROR),
            'decision_source' => 'validator', 'note' => 'Old decision', 'user_id' => $validator->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($validator)->get(route('validator.group.preview', $contest))
            ->assertOk()->assertDontSee('Awaiting tie-breaker');
        $this->assertDatabaseHas('rank_sum_tie_decisions', ['contest_id' => $contest->id]);
        $this->post(route('validator.confirm', $contest))->assertSessionHasNoErrors();
        $this->assertSame('locked', $contest->fresh()->status);
        foreach ([1, 2, 3, 4, 4, 6] as $index => $rank) {
            $this->assertDatabaseHas('final_results', [
                'contest_id' => $contest->id, 'contestant_id' => $entries[$index]->id,
                'final_rank' => $rank, 'needs_committee_decision' => false,
            ]);
        }
        $this->assertDatabaseMissing('rank_sum_tie_decisions', ['contest_id' => $contest->id]);
    }

    public function test_tie_spanning_third_place_resolves_as_three_four_four(): void
    {
        Role::findOrCreate('validator', 'web');
        $validator = User::factory()->create();
        $validator->assignRole('validator');
        $contest = Contest::factory()->for(ContestCategory::factory()->create(['type' => 'group']), 'category')
            ->create(['status' => 'ongoing']);
        $criterion = Criterion::create([
            'contest_id' => $contest->id, 'group_name' => 'General', 'name' => 'Content',
            'weight_percent' => 100, 'max_points' => 100, 'sort' => 1,
        ]);
        $judge = Judge::factory()->create();
        $contest->judges()->attach($judge);
        JudgeScoreSheet::create(['contest_id' => $contest->id, 'judge_id' => $judge->id, 'status' => 'submitted']);
        $entries = Contestant::factory()->count(5)->for($contest)->create();
        foreach ([100, 95, 90, 90, 90] as $index => $score) {
            Score::create([
                'contest_id' => $contest->id, 'contestant_id' => $entries[$index]->id,
                'judge_id' => $judge->id, 'criterion_id' => $criterion->id, 'raw_score' => $score,
            ]);
        }
        $this->actingAs($validator)->post(route('validator.confirm', $contest))->assertSessionHasErrors('contest');
        $url = route('validator.ties.resolve', [$contest, 3]);
        $this->post($url, ['decision_source' => 'judge', 'note' => 'Judge decision', 'ranks' => [
            $entries[2]->id => 3, $entries[3]->id => 4, $entries[4]->id => 5,
        ]])->assertSessionHasErrors('ranks');
        $this->post($url, ['decision_source' => 'judge', 'note' => 'Judge decision', 'ranks' => [
            $entries[2]->id => 3, $entries[3]->id => 4, $entries[4]->id => 4,
        ]])->assertSessionHas('status');
        $this->post(route('validator.confirm', $contest))->assertSessionHasNoErrors();
        foreach ([1, 2, 3, 4, 4] as $index => $rank) {
            $this->assertDatabaseHas('final_results', [
                'contest_id' => $contest->id, 'contestant_id' => $entries[$index]->id,
                'final_rank' => $rank, 'needs_committee_decision' => false,
            ]);
        }
    }

    public function test_incompatible_saved_top_three_decision_requires_review(): void
    {
        Role::findOrCreate('validator', 'web');
        $validator = User::factory()->create();
        $validator->assignRole('validator');
        [$contest, $entries] = $this->rankedGroupFixture();
        app(ContestTabulationService::class)->recompute($contest);
        $this->actingAs($validator)->post(route('validator.ties.resolve', [$contest, 5]), [
            'decision_source' => 'validator', 'note' => 'Original decision',
            'ranks' => [$entries[1]->id => 2, $entries[2]->id => 3],
        ])->assertSessionHas('status');
        DB::table('rank_sum_tie_decisions')->where('contest_id', $contest->id)
            ->update(['ranks' => json_encode([$entries[1]->id => 2, $entries[2]->id => 2], JSON_THROW_ON_ERROR)]);

        $this->post(route('validator.confirm', $contest))->assertSessionHasErrors('contest');
        $this->assertSame('ongoing', $contest->fresh()->status);
        $this->assertDatabaseMissing('rank_sum_tie_decisions', ['contest_id' => $contest->id]);
        $this->assertDatabaseHas('final_results', [
            'contestant_id' => $entries[1]->id, 'final_rank' => null, 'needs_committee_decision' => true,
        ]);
    }

    public function test_validator_can_confirm_existing_distinct_ranks_and_publish_to_presenter(): void
    {
        Role::findOrCreate('validator', 'web');
        Role::findOrCreate('presenter', 'web');
        Role::findOrCreate('registrar', 'web');
        $validator = User::factory()->create();
        $validator->assignRole('validator');
        [$contest, $entries] = $this->rankedGroupFixture();

        $this->actingAs($validator)->post(route('validator.publish', $contest), ['confirmed' => 1])
            ->assertSessionHasErrors('contest');
        $this->post(route('validator.confirm', $contest))->assertSessionHasNoErrors();
        $this->assertSame('locked', $contest->fresh()->status);
        $this->assertDatabaseHas('final_results', [
            'contestant_id' => $entries[1]->id, 'rank_sum' => 5, 'final_rank' => 2, 'needs_committee_decision' => false,
        ]);
        $this->assertDatabaseHas('final_results', [
            'contestant_id' => $entries[2]->id, 'rank_sum' => 5, 'final_rank' => 3, 'needs_committee_decision' => false,
        ]);
        $this->assertDatabaseHas('rank_sum_tie_decisions', [
            'contest_id' => $contest->id, 'rank_sum' => 5, 'decision_source' => 'validator', 'user_id' => $validator->id,
        ]);
        $this->get(route('validator.index'))->assertOk()
            ->assertSee('Print confirmed results')->assertSee('Publish to winners presenter');
        $this->get(route('validator.results', $contest))->assertOk()->assertSee('Confirmed Final Results');

        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');
        $this->actingAs($registrar)->post(route('validator.publish', $contest), ['confirmed' => 1])->assertForbidden();
        $this->actingAs($validator)->post(route('validator.publish', $contest), [])->assertSessionHasErrors('confirmed');
        $this->post(route('validator.publish', $contest), ['confirmed' => 1])->assertSessionHasNoErrors();
        $this->assertSame('published', $contest->fresh()->status);
        $this->assertFalse($contest->fresh()->public_results_open);
        $presenter = User::factory()->create();
        $presenter->assignRole('presenter');
        $this->actingAs($presenter)->get(route('public.results.presentation'))->assertOk()->assertSee($entries[1]->full_name);
        $this->actingAs($registrar)->get(route('public.results.show', $contest))->assertNotFound();

        $this->actingAs($validator)->post(route('validator.unlock', $contest), ['reason' => 'Review scores'])->assertSessionHasNoErrors();
        $this->post(route('validator.unlock', $contest), ['reason' => 'Review scores'])->assertSessionHasNoErrors();
        Score::query()->where('contest_id', $contest->id)->where('contestant_id', $entries[1]->id)
            ->where('raw_score', 90)->update(['raw_score' => 91]);
        $this->post(route('validator.confirm', $contest))->assertSessionHasErrors('contest');
        $this->assertSame('ongoing', $contest->fresh()->status);
        $this->assertDatabaseHas('final_results', [
            'contestant_id' => $entries[1]->id, 'final_rank' => null, 'needs_committee_decision' => true,
        ]);
    }

    public function test_validator_does_not_retain_duplicate_or_out_of_range_ranks(): void
    {
        Role::findOrCreate('validator', 'web');
        $validator = User::factory()->create();
        $validator->assignRole('validator');
        [$contest, $entries] = $this->rankedGroupFixture();
        $entries[2]->finalResult->update(['final_rank' => 2]);

        $this->actingAs($validator)->post(route('validator.confirm', $contest))->assertSessionHasErrors('contest');
        $this->assertSame('ongoing', $contest->fresh()->status);
        $this->assertDatabaseHas('final_results', [
            'contestant_id' => $entries[1]->id, 'final_rank' => null, 'needs_committee_decision' => true,
        ]);
        $this->assertDatabaseMissing('rank_sum_tie_decisions', ['contest_id' => $contest->id]);
    }

    public function test_validator_cannot_verify_a_category_where_they_are_assigned_to_encode(): void
    {
        Role::findOrCreate('validator', 'web');
        Role::findOrCreate('judge', 'web');

        $category = ContestCategory::factory()->create(['type' => 'individual']);
        $targetContest = Contest::factory()->for($category, 'category')->create([
            'level' => 'Elementary',
            'language' => 'English',
            'status' => 'ongoing',
        ]);
        $assignedContest = Contest::factory()->for($category, 'category')->create([
            'level' => 'Secondary',
            'language' => 'Filipino',
            'status' => 'ongoing',
        ]);
        $validator = User::factory()->create();
        $validator->assignRole(['validator', 'judge']);
        $judge = Judge::create([
            'user_id' => $validator->id,
            'name' => 'Validator Judge',
        ]);
        $assignedContest->judges()->attach($judge->id, ['phase' => 1]);

        $this->actingAs($validator)->get(route('validator.index'))
            ->assertOk()->assertDontSee(route('validator.phase.compare', $targetContest));
        $this->actingAs($validator)
            ->post(route('validator.phase.verify', [$targetContest, 1]))
            ->assertSessionHasErrors([
                'phase' => 'You cannot verify results for a category where you are assigned as a judge or entered scores.',
            ]);
        $this->get(route('validator.phase.preview', [$targetContest, 1]))
            ->assertForbidden();
        $this->get(route('validator.phase.compare', $targetContest))
            ->assertForbidden();
        $this->get(route('validator.phase.compare.print', $targetContest))
            ->assertForbidden();
        $this->get(route('validator.phase.results', [$targetContest, 1]))
            ->assertForbidden();
        $this->get(route('validator.ties', $targetContest))
            ->assertForbidden();
        $this->post(route('validator.ties.resolve', [$targetContest, 3]), [])
            ->assertForbidden();
        $this->get(route('validator.results', $targetContest))
            ->assertForbidden();

        $this->assertDatabaseMissing('contest_phase_verifications', [
            'contest_id' => $targetContest->id,
            'phase' => 1,
        ]);
    }

    public function test_confirmed_individual_results_show_each_contestants_phase_codes_and_missing_codes(): void
    {
        Role::findOrCreate('validator', 'web');
        $validator = User::factory()->create();
        $validator->assignRole('validator');
        $contest = Contest::factory()
            ->for(ContestCategory::factory()->create(['type' => 'individual']), 'category')
            ->create([
                'status' => 'locked',
                'validator_confirmed_at' => now(),
                'validator_confirmed_by' => $validator->id,
            ]);
        foreach ([
            ['rank' => 1, 'name' => 'FIRST LEARNER', 'pen' => 'BLIND-ONE', 'phase' => 2, 'code' => 'PHASE-TWO-ONE'],
            ['rank' => 2, 'name' => 'SECOND LEARNER', 'pen' => 'BLIND-TWO', 'phase' => 3, 'code' => 'PHASE-THREE-TWO'],
        ] as $entry) {
            $contestant = Contestant::factory()->for($contest)->create(['full_name' => $entry['name'], 'pen_name' => $entry['pen']]);
            FinalResult::create([
                'contest_id' => $contest->id, 'contestant_id' => $contestant->id,
                'rank_sum' => $entry['rank'], 'final_rank' => $entry['rank'],
            ]);
            PhaseCode::create([
                'contest_id' => $contest->id, 'contestant_id' => $contestant->id,
                'phase' => $entry['phase'], 'suffix' => $entry['rank'], 'code' => $entry['code'],
            ]);
        }

        $this->actingAs($validator)->get(route('validator.results', $contest))
            ->assertOk()
            ->assertSeeInOrder([
                'Phase 2 Blind Code', 'Phase 3 Blind Code',
                'BLIND-ONE', 'PHASE-TWO-ONE', '—', 'FIRST LEARNER',
                'BLIND-TWO', '—', 'PHASE-THREE-TWO', 'SECOND LEARNER',
            ]);
    }

    public function test_mobile_journalism_confirmed_results_show_only_phase_one_codes(): void
    {
        Role::findOrCreate('validator', 'web');
        $validator = User::factory()->create();
        $validator->assignRole('validator');
        $contest = Contest::factory()
            ->for(ContestCategory::factory()->create([
                'name' => 'Mobile Journalism',
                'type' => 'individual',
            ]), 'category')
            ->create([
                'status' => 'locked',
                'validator_confirmed_at' => now(),
                'validator_confirmed_by' => $validator->id,
            ]);
        $contestant = Contestant::factory()->for($contest)->create([
            'full_name' => 'MOBILE JOURNALIST',
            'pen_name' => 'MOBILE-P1',
        ]);
        FinalResult::create([
            'contest_id' => $contest->id,
            'contestant_id' => $contestant->id,
            'rank_sum' => 1,
            'final_rank' => 1,
        ]);
        foreach ([1 => 'MOBILE-P1', 2 => 'MOBILE-P2', 3 => 'MOBILE-P3'] as $phase => $code) {
            PhaseCode::create([
                'contest_id' => $contest->id,
                'contestant_id' => $contestant->id,
                'phase' => $phase,
                'suffix' => $phase,
                'code' => $code,
            ]);
        }

        $this->actingAs($validator)->get(route('validator.results', $contest))
            ->assertOk()
            ->assertSee('MOBILE-P1')
            ->assertDontSee('Phase 2 Blind Code')
            ->assertDontSee('Phase 3 Blind Code')
            ->assertDontSee('MOBILE-P2')
            ->assertDontSee('MOBILE-P3');
    }

    public function test_confirmed_group_results_can_be_printed_only_by_authorized_roles(): void
    {
        Role::findOrCreate('validator', 'web');
        Role::findOrCreate('registrar', 'web');
        $validator = User::factory()->create(['name' => 'Group Validator']);
        $validator->assignRole('validator');
        $contest = Contest::factory()
            ->for(ContestCategory::factory()->create(['type' => 'group']), 'category')
            ->create([
                'status' => 'locked',
                'validator_confirmed_at' => now(),
                'validator_confirmed_by' => $validator->id,
            ]);
        $contestant = Contestant::factory()->for($contest)->create(['full_name' => 'Broadcast Team']);
        FinalResult::create([
            'contest_id' => $contest->id,
            'contestant_id' => $contestant->id,
            'rank_sum' => 3,
            'final_rank' => 1,
        ]);

        $this->actingAs($validator)->get(route('validator.results', $contest))
            ->assertOk()
            ->assertSee('Group Validator')
            ->assertSee('Broadcast Team')
            ->assertDontSee('Phase 2 Blind Code')
            ->assertDontSee('Phase 3 Blind Code');
        $this->get(route('validator.phase.results', [$contest, 1]))->assertNotFound();

        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');
        $this->actingAs($registrar)->get(route('validator.results', $contest))->assertForbidden();
    }

    public function test_retracting_phase_validation_requires_reason_and_reopens_only_that_phases_scores(): void
    {
        Role::findOrCreate('validator', 'web');
        Role::findOrCreate('judge', 'web');
        Role::findOrCreate('super_admin', 'web');

        $category = ContestCategory::factory()->create(['type' => 'individual']);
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
        $contestant = Contestant::factory()->for($contest)->create();
        $judgeUser = User::factory()->create();
        $judgeUser->assignRole('judge');
        $judge = Judge::create([
            'user_id' => $judgeUser->id,
            'name' => 'Test Judge',
        ]);
        $contest->judges()->attach($judge->id, ['phase' => 1]);
        $sheet = JudgeScoreSheet::create([
            'contest_id' => $contest->id,
            'judge_id' => $judge->id,
            'phase' => 1,
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);
        Score::create([
            'contest_id' => $contest->id,
            'contestant_id' => $contestant->id,
            'judge_id' => $judge->id,
            'phase' => 1,
            'criterion_id' => $criterion->id,
            'raw_score' => 50,
        ]);

        foreach ([1, 2, 3] as $phase) {
            ContestPhaseVerification::create([
                'contest_id' => $contest->id,
                'phase' => $phase,
                'verified_by' => User::factory()->create()->id,
                'verified_at' => now(),
            ]);
            PhaseResult::create([
                'contest_id' => $contest->id,
                'contestant_id' => $contestant->id,
                'phase' => $phase,
                'total_score' => 50,
                'rank' => 1,
            ]);
        }

        $validator = User::factory()->create();
        $validator->assignRole('validator');

        $this->actingAs($validator)
            ->get(route('validator.index'))
            ->assertOk()
            ->assertSee('Retract Phase 1 validation')
            ->assertSee('Validated: 1/1 (100%)')
            ->assertSee('name="reason" required', false);

        $this->actingAs($validator)
            ->post(route('validator.phase.retract', [$contest, 1]))
            ->assertSessionHasErrors('reason');

        $this->post(route('validator.phase.retract', [$contest, 1]), [
            'reason' => 'Score was entered incorrectly.',
        ])->assertSessionHas('status', 'Phase 1 validation retracted. Score entry is reopened for this phase.');

        $this->assertDatabaseMissing('contest_phase_verifications', [
            'contest_id' => $contest->id,
            'phase' => 1,
        ]);
        $this->get(route('validator.phase.results', [$contest, 1]))->assertNotFound();
        $this->get(route('validator.phase.results', [$contest, 2]))->assertOk();
        $this->get(route('validator.index'))
            ->assertSee('Scored: 0/1 (0%)')
            ->assertSee('Validated: 0/1 (0%)');
        $this->assertDatabaseHas('contest_phase_verifications', [
            'contest_id' => $contest->id,
            'phase' => 2,
        ]);
        $this->assertDatabaseHas('contest_phase_verifications', [
            'contest_id' => $contest->id,
            'phase' => 3,
        ]);
        $this->assertDatabaseMissing('phase_results', [
            'contest_id' => $contest->id,
            'phase' => 1,
        ]);
        $this->assertDatabaseHas('phase_results', [
            'contest_id' => $contest->id,
            'phase' => 2,
        ]);
        $this->assertDatabaseHas('judge_score_sheets', [
            'id' => $sheet->id,
            'status' => 'draft',
            'submitted_at' => null,
        ]);
        $audit = AuditLog::query()->where('action', 'retracted_contest_phase')->firstOrFail();
        $this->assertSame('Score was entered incorrectly.', $audit->new['reason']);
        $this->assertSame(1, $audit->new['reopened_score_sheets']);
        $this->assertSame(1, $audit->new['cleared_phase_results']);

        $this->actingAs($validator)
            ->post(route('validator.confirm', $contest))
            ->assertSessionHasErrors('contest');

        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        $this->actingAs($admin)
            ->post(route('admin.scores.update', $contest), [
                'judge_id' => $judge->id,
                'phase' => 1,
                'action' => 'draft',
                'scores' => [
                    $contestant->id => [$criterion->id => 75],
                ],
            ])
            ->assertSessionHas('status', 'Admin score entry saved.');

        $this->assertDatabaseHas('scores', [
            'contest_id' => $contest->id,
            'contestant_id' => $contestant->id,
            'judge_id' => $judge->id,
            'phase' => 1,
            'criterion_id' => $criterion->id,
            'raw_score' => 75,
        ]);
    }

    public function test_separate_event_dashboards_exclude_school_paper(): void
    {
        Role::findOrCreate('tabulator', 'web');

        $individualCategory = ContestCategory::factory()->create([
            'name' => 'News Writing',
            'type' => 'individual',
        ]);
        $groupCategory = ContestCategory::factory()->create([
            'name' => 'Radio Script Writing & Broadcasting',
            'type' => 'group',
        ]);
        $schoolCategory = ContestCategory::factory()->create([
            'name' => 'News',
            'type' => 'school_paper',
        ]);

        $individualContest = Contest::factory()->for($individualCategory, 'category')->create();
        $groupContest = Contest::factory()->for($groupCategory, 'category')->create();
        $schoolContest = Contest::factory()->for($schoolCategory, 'category')->create();

        $individualDivision = Division::factory()->create(['code' => 'ADN', 'name' => 'Agusan del Norte']);
        $groupDivision = Division::factory()->create(['code' => 'ADS', 'name' => 'Agusan del Sur']);
        $schoolDivision = Division::factory()->create(['code' => 'BAY', 'name' => 'Bayugan City']);
        foreach ([
            [$individualContest, $individualDivision, 2],
            [$groupContest, $groupDivision, 1],
            [$schoolContest, $schoolDivision, 1],
        ] as [$contest, $division, $rank]) {
            $contestant = Contestant::factory()->for($division)->for($contest)->create();
            FinalResult::create([
                'contest_id' => $contest->id,
                'contestant_id' => $contestant->id,
                'rank_sum' => $rank,
                'final_rank' => $rank,
                'is_disqualified' => false,
            ]);
        }

        $tabulator = User::factory()->create();
        $tabulator->assignRole('tabulator');

        $this->actingAs($tabulator)
            ->get(route('dashboards.individual'))
            ->assertOk()
            ->assertSee('Individual Events Dashboard')
            ->assertSee('News Writing')
            ->assertDontSee('Radio Script')
            ->assertSee('Top 5 Performing Divisions')
            ->assertViewHas(
                'topFivePerformingDivisions',
                fn (array $standings): bool => array_column($standings, 'division_code') === ['ADN']
            );

        $this->actingAs($tabulator)
            ->get(route('dashboards.group'))
            ->assertOk()
            ->assertSee('Group Events Dashboard')
            ->assertSee('Radio Script')
            ->assertDontSee('News Writing')
            ->assertViewHas(
                'topFivePerformingDivisions',
                fn (array $standings): bool => array_column($standings, 'division_code') === ['ADS']
            );

        $this->actingAs($tabulator)
            ->get(route('dashboards.combined'))
            ->assertOk()
            ->assertSee('Combined Individual & Group Overall Standings')
            ->assertDontSee('School Paper · 1 Phase')
            ->assertViewHas(
                'topFivePerformingDivisions',
                fn (array $standings): bool => array_column($standings, 'division_code') === ['ADS', 'ADN']
            );

        $this->get(route('dashboards.standings.print', 'individual'))
            ->assertOk()->assertSee('Individual Events Standings')->assertSee('Agusan del Norte')
            ->assertDontSee('Agusan del Sur')->assertDontSee('Bayugan City');
        $this->get(route('dashboards.standings.print', 'group'))
            ->assertOk()->assertSee('Group Events Standings')->assertSee('Agusan del Sur')
            ->assertDontSee('Agusan del Norte')->assertDontSee('Bayugan City');
        $this->get(route('dashboards.standings.print', 'combined'))
            ->assertOk()->assertSee('Combined Individual &amp; Group Standings', false)
            ->assertSee('Agusan del Norte')->assertSee('Agusan del Sur')->assertDontSee('Bayugan City');
    }

    private function rankedGroupFixture(): array
    {
        $contest = Contest::factory()->for(ContestCategory::factory()->create(['type' => 'group']), 'category')
            ->create(['status' => 'ongoing']);
        $criterion = Criterion::create([
            'contest_id' => $contest->id, 'group_name' => 'General', 'name' => 'Content',
            'weight_percent' => 100, 'max_points' => 100, 'sort' => 1,
        ]);
        $entries = Contestant::factory()->count(3)->for($contest)->create();
        foreach ([[100, 90, 80], [100, 80, 90]] as $scores) {
            $judge = Judge::factory()->create();
            $contest->judges()->attach($judge);
            JudgeScoreSheet::create([
                'contest_id' => $contest->id, 'judge_id' => $judge->id, 'status' => 'submitted',
            ]);
            foreach ($entries as $index => $entry) {
                Score::create([
                    'contest_id' => $contest->id, 'contestant_id' => $entry->id,
                    'judge_id' => $judge->id, 'criterion_id' => $criterion->id, 'raw_score' => $scores[$index],
                ]);
            }
        }
        foreach ($entries as $index => $entry) {
            FinalResult::create([
                'contest_id' => $contest->id, 'contestant_id' => $entry->id,
                'rank_sum' => $index === 0 ? 2 : 5, 'final_rank' => $index + 1,
                'needs_committee_decision' => false,
            ]);
        }

        return [$contest, $entries];
    }
}
