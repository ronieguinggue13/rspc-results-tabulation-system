<?php

namespace Database\Factories;

use App\Models\Contestant;
use App\Models\PhaseResult;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PhaseResult>
 */
class PhaseResultFactory extends Factory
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
            'phase' => fake()->numberBetween(1, 3),
            'total_score' => fake()->randomFloat(2, 0, 100),
            'rank' => fake()->numberBetween(1, 12),
        ];
    }
}
