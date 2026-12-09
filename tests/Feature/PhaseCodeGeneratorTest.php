<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Contestant;
use App\Models\ContestCategory;
use App\Models\Division;
use App\Services\Tabulation\PhaseCodeGenerator;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            static fn ($phaseCode): bool => preg_match(
                '/^P[1-3]-E\d{4,}-\d{4}$/D',
                $phaseCode->code
            ) === 1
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

    public function test_contests_with_more_than_sixty_entries_are_rejected(): void
    {
        $contest = $this->contest('school_paper');
        $this->addContestants($contest, 61);

        $this->expectException(DomainException::class);

        app(PhaseCodeGenerator::class)->generateForContest($contest);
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
}
