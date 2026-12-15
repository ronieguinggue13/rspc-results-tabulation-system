<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('scores')
            ->join('criteria', 'criteria.id', '=', 'scores.criterion_id')
            ->select(
                'scores.id as score_id',
                'scores.raw_score',
                'criteria.max_points',
                'criteria.weight_percent'
            )
            ->orderBy('scores.id')
            ->chunkById(500, function ($scores): void {
                foreach ($scores as $score) {
                    $maxPoints = (float) $score->max_points;

                    if ($maxPoints <= 0) {
                        throw new \RuntimeException("Score {$score->score_id} references a criterion with no maximum points.");
                    }

                    DB::table('scores')
                        ->where('id', $score->score_id)
                        ->update([
                            'raw_score' => round(
                                ((float) $score->raw_score / $maxPoints) * (float) $score->weight_percent,
                                2
                            ),
                        ]);
                }
            }, 'scores.id', 'score_id');
    }

    public function down(): void
    {
        DB::table('scores')
            ->join('criteria', 'criteria.id', '=', 'scores.criterion_id')
            ->select(
                'scores.id as score_id',
                'scores.raw_score',
                'criteria.max_points',
                'criteria.weight_percent'
            )
            ->orderBy('scores.id')
            ->chunkById(500, function ($scores): void {
                foreach ($scores as $score) {
                    $weight = (float) $score->weight_percent;

                    if ($weight <= 0) {
                        continue;
                    }

                    DB::table('scores')
                        ->where('id', $score->score_id)
                        ->update([
                            'raw_score' => round(
                                ((float) $score->raw_score / $weight) * (float) $score->max_points,
                                2
                            ),
                        ]);
                }
            }, 'scores.id', 'score_id');
    }
};
