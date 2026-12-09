<?php

namespace Database\Factories;

use App\Models\Contestant;
use App\Models\FinalResult;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FinalResult>
 */
class FinalResultFactory extends Factory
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
            'rank_sum' => null,
            'final_rank' => null,
            'tiebreak_note' => null,
            'is_disqualified' => false,
            'dq_reason' => null,
        ];
    }
}
