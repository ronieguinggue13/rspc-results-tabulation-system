<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JudgeScoreComponent extends Model
{
    protected $fillable = [
        'judge_score_sheet_id',
        'contestant_id',
        'criterion_id',
        'position',
        'raw_score',
    ];

    protected function casts(): array
    {
        return ['raw_score' => 'decimal:2'];
    }
}
