<?php

namespace Database\Factories;

use App\Models\Contestant;
use App\Models\Criterion;
use App\Models\Judge;
use App\Models\Score;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Score>
 */
class ScoreFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'contestant_id' => fn () => Contestant::factory()->create()->id,
            'contest_id' => fn (array $attributes) => Contestant::query()
                ->findOrFail($attributes['contestant_id'])
                ->contest_id,
            'judge_id' => Judge::factory(),
            'phase' => null,
            'criterion_id' => fn (array $attributes) => Criterion::factory()->create([
                'contest_id' => $attributes['contest_id'],
                'category_id' => null,
            ])->id,
            'raw_score' => fake()->randomFloat(2, 0, 100),
        ];
    }
}
