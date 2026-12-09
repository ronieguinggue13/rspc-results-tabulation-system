<?php

namespace Database\Factories;

use App\Models\Contest;
use App\Models\Division;
use App\Models\OverallPoint;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OverallPoint>
 */
class OverallPointFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'division_id' => Division::factory(),
            'contest_id' => Contest::factory(),
            'rank' => fake()->numberBetween(1, 3),
            'points_awarded' => fake()->randomFloat(2, 0, 10),
        ];
    }
}
