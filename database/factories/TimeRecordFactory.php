<?php

namespace Database\Factories;

use App\Models\Contestant;
use App\Models\TimeRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TimeRecord>
 */
class TimeRecordFactory extends Factory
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
            'seconds_over_under' => 0,
            'deduction_points' => 0,
        ];
    }
}
