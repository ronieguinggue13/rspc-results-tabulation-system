<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Contestant;
use App\Models\ContestCategory;
use App\Models\Criterion;
use App\Models\Division;
use App\Models\Judge;
use App\Models\PhaseCode;
use App\Models\Score;
use App\Services\Tabulation\PhaseCodeGenerator;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PhaseCodeGeneratorTest extends TestCase
{
    use RefreshDatabase;

    public function test_individual_contestants_get_stable_distinct_codes_for_all_three_phases(): void
    {
        $contest = $this->contest('individual');
        $this->addContestants($contest, 3);
        $generator = app(PhaseCodeGenerator::class);

        $codes = $generator->generateForContest($contest);

        $this->assertCount(9, $codes);

        foreach ($codes->groupBy('phase') as $phaseCodes) {
            $suffixes = $phaseCodes->pluck('suffix');
            $this->assertCount($suffixes->count(), $suffixes->unique());
            $this->assertTrue($suffixes->every(
                static fn (int $suffix): bool => $suffix >= 1 && $suffix <= 60
            ));
        }

        $this->assertTrue($codes->every(
            static function ($phaseCode): bool {
                $registrationId = (string) $phaseCode->contestant->registration_id;
                $letterCode = str_contains($registrationId, '-')
                    ? substr($registrationId, 0, (int) strpos($registrationId, '-'))
                    : 'RSPC';

                return $phaseCode->code === sprintf(
                    'P%d-%s-%04d',
                    $phaseCode->phase,
                    strtoupper($letterCode),
                    $phaseCode->suffix
                );
            }
        ));

        $originalCodes = $codes->mapWithKeys(
            static fn ($phaseCode): array => [
                $phaseCode->contestant_id.'-'.$phaseCode->phase => $phaseCode->code,
            ]
        )->all();
        $this->assertSame(
            $originalCodes,
            $generator->generateForContest($contest)->mapWithKeys(
                static fn ($phaseCode): array => [
                    $phaseCode->contestant_id.'-'.$phaseCode->phase => $phaseCode->code,
                ]
            )->all()
        );

        $this->addContestants($contest, 1);
        $this->assertCount(12, $generator->generateForContest($contest));
    }

    public function test_non_phased_contests_receive_one_phase_one_code_per_entry(): void
    {
        $contest = $this->contest('group');
        $this->addContestants($contest, 2);

        $codes = app(PhaseCodeGenerator::class)->generateForContest($contest);

        $this->assertCount(2, $codes);
        $this->assertSame([1], $codes->pluck('phase')->unique()->all());
    }

    public function test_reassigning_a_phase_gives_every_contestant_a_fresh_unique_code(): void
    {
        $contest = $this->contest('individual');
        $this->addContestants($contest, 4);
        $generator = app(PhaseCodeGenerator::class);
        $initialCodes = $generator->generateForContest($contest);
        $oldCodes = $initialCodes
            ->where('phase', 2)
            ->mapWithKeys(static fn (PhaseCode $code): array => [$code->contestant_id => $code->code]);

        $newCodes = $generator->regeneratePhaseForContest($contest, 2);

        $this->assertCount(4, $newCodes);
        $this->assertCount(4, $newCodes->pluck('suffix')->unique());
        foreach ($newCodes as $code) {
            $this->assertNotSame($oldCodes[$code->contestant_id], $code->code);
        }
        $this->assertSame(
            $initialCodes->where('phase', 1)->pluck('code')->sort()->values()->all(),
            PhaseCode::query()->where('contest_id', $contest->id)->where('phase', 1)->pluck('code')->sort()->values()->all()
        );
        $this->assertSame(
            $initialCodes->where('phase', 3)->pluck('code')->sort()->values()->all(),
            PhaseCode::query()->where('contest_id', $contest->id)->where('phase', 3)->pluck('code')->sort()->values()->all()
        );
    }

    public function test_group_reassignment_keeps_displayed_codes_in_sync_even_when_codes_are_permuted(): void
    {
        $contest = $this->contest('group');
        $this->addContestants($contest, 60);
        $generator = app(PhaseCodeGenerator::class);
        $old = $generator->generateForContest($contest)->keyBy('contestant_id');
        foreach ($old as $code) {
            $code->contestant->update(['pen_name' => $code->code]);
        }

        $new = $generator->regeneratePhaseForContest($contest, 1)->keyBy('contestant_id');
        $penNames = $contest->contestants()->pluck('pen_name', 'id');
        $this->assertCount(60, $new->pluck('code')->unique());
        foreach ($new as $contestantId => $code) {
            $this->assertNotSame($old[$contestantId]->code, $code->code);
            $this->assertSame($code->code, $penNames[$contestantId]);
        }
    }

    public function test_group_phase_codes_cannot_be_reassigned_after_scores_exist(): void
    {
        foreach ([null, 1] as $scorePhase) {
            $contest = $this->contest('group');
            $this->addContestants($contest, 1);
            $contestant = $contest->contestants()->firstOrFail();
            $generator = app(PhaseCodeGenerator::class);
            $oldCode = $generator->generateForContest($contest)->first()->code;
            $criterion = Criterion::create([
                'contest_id' => $contest->id, 'name' => 'Content', 'group_name' => 'General',
                'max_points' => 100, 'weight_percent' => 100, 'sort' => 1,
            ]);
            $judge = Judge::factory()->create();
            Score::create([
                'contest_id' => $contest->id, 'contestant_id' => $contestant->id,
                'judge_id' => $judge->id, 'criterion_id' => $criterion->id, 'raw_score' => 80,
                'phase' => $scorePhase,
            ]);

            try {
                $generator->regeneratePhaseForContest($contest, 1);
                $this->fail('Scored group codes must not be reassigned.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('phase', $exception->errors());
            }
            $this->assertSame($oldCode, $contestant->phaseCodes()->where('phase', 1)->value('code'));
        }
    }

    public function test_phase_code_factory_creates_a_well_formed_code(): void
    {
        $phaseCode = PhaseCode::factory()->create();

        $this->assertSame(
            sprintf(
                'P1-%s-%04d',
                strtoupper(substr((string) $phaseCode->contestant->registration_id, 0, (int) strpos((string) $phaseCode->contestant->registration_id, '-'))),
                $phaseCode->suffix
            ),
            $phaseCode->code
        );
    }

    public function test_contests_with_more_than_sixty_entries_are_rejected(): void
    {
        $contest = $this->contest('school_paper');
        $this->addSchoolPaperEntries($contest, 61);

        $this->expectException(DomainException::class);

        app(PhaseCodeGenerator::class)->generateForContest($contest);
    }

    public function test_school_paper_contests_can_use_the_full_suffix_range(): void
    {
        $contest = $this->contest('school_paper');
        $this->addSchoolPaperEntries($contest, 60);

        $codes = app(PhaseCodeGenerator::class)->generateForContest($contest);

        $this->assertCount(60, $codes);
        $this->assertSame(range(1, 60), $codes->pluck('suffix')->sort()->values()->all());
    }

    private function contest(string $type): Contest
    {
        $category = ContestCategory::factory()->create(['type' => $type]);

        return Contest::factory()->create(['category_id' => $category->id]);
    }

    private function addContestants(Contest $contest, int $count): void
    {
        $division = Division::factory()->create();

        for ($index = 0; $index < $count; $index++) {
            Contestant::factory()->create([
                'contest_id' => $contest->id,
                'division_id' => $division->id,
            ]);
        }
    }

    private function addSchoolPaperEntries(Contest $contest, int $count): void
    {
        $divisions = Division::factory()->count(12)->create();

        for ($index = 0; $index < $count; $index++) {
            Contestant::factory()->create([
                'contest_id' => $contest->id,
                'division_id' => $divisions[$index % 12]->id,
            ]);
        }
    }
}
