<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Contestant;
use App\Models\ContestCategory;
use App\Models\Criterion;
use App\Models\Division;
use App\Models\FinalResult;
use App\Models\Judge;
use App\Models\JudgeScoreSheet;
use App\Models\PhaseCode;
use App\Models\Score;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RoleAndValidatorDashboardTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_validator_dashboard_filters_contests_by_major_group(): void
    {
        Role::findOrCreate('validator', 'web');
        $validator = User::factory()->create();
        $validator->assignRole('validator');

        $individualCategory = ContestCategory::factory()->create([
            'name' => 'Individual Category',
            'type' => 'individual',
        ]);
        $individualContest = Contest::factory()->for($individualCategory, 'category')->create();
        $secondIndividualCategory = ContestCategory::factory()->create([
            'name' => 'Second Individual Category',
            'type' => 'individual',
        ]);
        Contest::factory()->for($secondIndividualCategory, 'category')->create();
        $groupCategory = ContestCategory::factory()->create([
            'name' => 'Group Category',
            'type' => 'group',
        ]);
        Contest::factory()->for($groupCategory, 'category')->create();

        $this->actingAs($validator)
            ->get(route('validator.index', ['group' => 'individual']))
            ->assertOk()
            ->assertSee('Individual Category')
            ->assertDontSee('Group Category')
            ->assertSee('validator-group-filter')
            ->assertSee('validator-contest-filter');

        $this->actingAs($validator)
            ->get(route('validator.index', [
                'group' => 'individual',
                'contest_id' => $individualContest->id,
            ]))
            ->assertOk()
            ->assertViewHas('contests', fn ($contests): bool => $contests->count() === 1
                && $contests->first()->id === $individualContest->id);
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
            JudgeScoreSheet::create([
                'contest_id' => $contest->id,
                'judge_id' => $judge->id,
                'phase' => $phase,
                'status' => 'submitted',
                'submitted_at' => now(),
            ]);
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

        $validator = User::factory()->create();
        $validator->assignRole('validator');

        $this->actingAs($validator)
            ->get(route('validator.index'))
            ->assertOk()
            ->assertSee('Print Blind Codes by Contest')
            ->assertSee('Verify Phase 1 Results');

        $this->actingAs($validator)
            ->get(route('validator.blind-codes', ['contest_id' => $contest->id, 'phase' => 2]))
            ->assertNotFound();

        $this->actingAs($judgeUser)
            ->get(route('judge.score-sheets.edit', ['contest' => $contest, 'phase' => 2]))
            ->assertForbidden();

        $this->actingAs($validator)
            ->post(route('validator.phase.verify', [$contest, 2]))
            ->assertSessionHasErrors('phase');

        $this->actingAs($validator)
            ->post(route('validator.phase.verify', [$contest, 1]))
            ->assertSessionHas('status', 'Phase 1 results verified.');

        $this->actingAs($judgeUser)
            ->get(route('judge.score-sheets.edit', ['contest' => $contest, 'phase' => 2]))
            ->assertOk();

        $this->actingAs($validator)
            ->get(route('validator.blind-codes', ['contest_id' => $contest->id, 'phase' => 2]))
            ->assertOk()
            ->assertSee('ADN-001-P2');

        $this->actingAs($validator)
            ->post(route('validator.phase.verify', [$contest, 2]))
            ->assertSessionHas('status', 'Phase 2 results verified.');

        $this->actingAs($judgeUser)
            ->get(route('judge.score-sheets.edit', ['contest' => $contest, 'phase' => 3]))
            ->assertOk();

        $this->actingAs($validator)
            ->post(route('validator.phase.verify', [$contest, 3]))
            ->assertSessionHas('status', 'Phase 3 results verified.');

        $this->actingAs($validator)
            ->post(route('validator.confirm', $contest))
            ->assertSessionHas('status');

        $contest->refresh();
        $this->assertSame('locked', $contest->status);
        $this->assertNotNull($contest->validator_confirmed_at);
        $this->assertSame($validator->id, $contest->validator_confirmed_by);

        $this->actingAs($validator)
            ->get(route('validator.phase-two-codes', $contest))
            ->assertOk()
            ->assertSee('ADN-001-P2');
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
    }
}
