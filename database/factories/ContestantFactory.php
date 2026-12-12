<?php

namespace Database\Factories;

use App\Models\Contest;
use App\Models\Contestant;
use App\Models\Division;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Contestant>
 */
class ContestantFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'registration_id' => fake()->unique()->bothify('CDPEE-#####'),
            'division_id' => Division::factory(),
            'contest_id' => Contest::factory(),
            'full_name' => fake()->name(),
            'pen_name' => fake()->unique()->bothify('PEN-#####'),
            'gender' => null,
            'school' => fake()->company(),
            'coach' => fake()->name(),
            'school_paper_name' => null,
            'station_name' => null,
        ];
    }
}
