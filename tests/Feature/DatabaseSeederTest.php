<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\ContestCategory;
use App\Models\Score;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_conference_seeders_create_a_repeatable_catalog_and_demo_dataset(): void
    {
        $this->seed();
        $this->seed();

        $this->assertDatabaseCount('divisions', 12);
        $this->assertDatabaseCount('contest_categories', 20);
        $this->assertDatabaseCount('contests', 74);
        $this->assertDatabaseCount('criteria', 65);
        $this->assertDatabaseCount('users', 8);
        $this->assertDatabaseCount('judges', 5);
        $this->assertDatabaseCount('contestants', 888);
        $this->assertDatabaseCount('contest_judge', 730);
        $this->assertDatabaseCount('phase_codes', 1752);
        $this->assertDatabaseCount('roles', 10);
        $this->assertTrue(User::where('email', 'admin@rspc.local')->firstOrFail()->hasRole('super_admin'));
        $this->assertTrue(User::where('email', 'registrar@rspc.local')->firstOrFail()->hasRole('registrar'));
        $this->assertTrue(User::where('email', 'validator@rspc.local')->firstOrFail()->hasRole('validator'));
        $this->assertSame(190, DB::table('contest_judge')->where('phase', 1)->count());
        $this->assertSame(180, DB::table('contest_judge')->where('phase', 2)->count());
        $this->assertSame(180, DB::table('contest_judge')->where('phase', 3)->count());
        $this->assertSame(180, DB::table('contest_judge')->whereNull('phase')->count());
        $this->assertSame(888, DB::table('phase_codes')->where('phase', 1)->count());
        $this->assertSame(432, DB::table('phase_codes')->where('phase', 2)->count());
        $this->assertSame(432, DB::table('phase_codes')->where('phase', 3)->count());

        $contests = Contest::withCount('contestants')->get();
        $this->assertTrue($contests->every(
            static fn (Contest $contest): bool => $contest->contestants_count === 12
        ));

        $mobileContests = Contest::whereHas('category', fn ($query) => $query->where('name', 'Mobile Journalism'))
            ->get();
        $this->assertCount(2, $mobileContests);
        $this->assertTrue($mobileContests->every(
            static fn (Contest $contest): bool => $contest->level === 'Secondary'
                && $contest->individualPhases() === [1]
        ));
        $this->assertSame(0, DB::table('contest_judge')
            ->join('contests', 'contests.id', '=', 'contest_judge.contest_id')
            ->whereIn('contests.id', $mobileContests->modelKeys())
            ->whereIn('contest_judge.phase', [2, 3])
            ->count());
        $this->assertSame(0, DB::table('phase_codes')
            ->join('contests', 'contests.id', '=', 'phase_codes.contest_id')
            ->whereIn('contests.id', $mobileContests->modelKeys())
            ->whereIn('phase_codes.phase', [2, 3])
            ->count());

        foreach (ContestCategory::with('criteria')->get() as $category) {
            $this->assertTrue(
                $category->criteria->every(
                    static fn ($criterion): bool => (float) $criterion->max_points === (float) $criterion->weight_percent
                ),
                "Each criterion in {$category->name} should use its former weight as its maximum score."
            );
        }
    }

    public function test_score_factory_builds_a_contestant_and_criterion_for_the_same_contest(): void
    {
        $score = Score::factory()->create();

        $this->assertSame($score->contest_id, $score->contestant->contest_id);
        $this->assertSame($score->contest_id, $score->criterion->contest_id);
    }
}
