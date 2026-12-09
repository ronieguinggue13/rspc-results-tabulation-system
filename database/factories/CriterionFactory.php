<?php

namespace Database\Factories;

use App\Models\ContestCategory;
use App\Models\Criterion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Criterion>
 */
class CriterionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'contest_id' => null,
            'category_id' => ContestCategory::factory(),
            'group_name' => 'General',
            'name' => fake()->unique()->words(2, true),
            'weight_percent' => 100,
            'max_points' => 100,
            'sort' => 1,
        ];
    }
}
