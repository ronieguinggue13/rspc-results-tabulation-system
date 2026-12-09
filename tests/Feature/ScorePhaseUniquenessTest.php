<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Contestant;
use App\Models\ContestCategory;
use App\Models\Criterion;
use App\Models\Division;
use App\Models\Judge;
use App\Models\Score;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScorePhaseUniquenessTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_judges_non_phased_score_is_unique_per_criterion(): void
    {
        $division = Division::create([
            'code' => 'ADN',
            'name' => 'Agusan del Norte',
        ]);
        $category = ContestCategory::create([
            'name' => 'News Writing',
            'type' => 'individual',
            'has_levels' => true,
            'level_allowed' => 'both',
            'is_active' => true,
        ]);
        $contest = Contest::create([
            'category_id' => $category->id,
            'level' => 'Elementary',
            'language' => 'English',
            'status' => 'draft',
        ]);
        $contestant = Contestant::create([
            'division_id' => $division->id,
            'contest_id' => $contest->id,
            'full_name' => 'Test Contestant',
            'pen_name' => 'TEST-001',
            'school' => 'Test School',
            'coach' => 'Test Coach',
        ]);
        $judge = Judge::create([
            'user_id' => User::factory()->create()->id,
            'name' => 'Test Judge',
        ]);
        $criterion = Criterion::create([
            'category_id' => $category->id,
            'group_name' => 'General',
            'name' => 'Content',
            'weight_percent' => 100,
            'max_points' => 100,
        ]);
        $score = [
            'contest_id' => $contest->id,
            'contestant_id' => $contestant->id,
            'judge_id' => $judge->id,
            'phase' => null,
            'criterion_id' => $criterion->id,
            'raw_score' => 90,
        ];

        Score::create($score);

        $this->expectException(QueryException::class);
        Score::create($score);
    }
}
