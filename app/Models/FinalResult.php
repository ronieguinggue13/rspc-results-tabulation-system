<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinalResult extends Model
{
    use HasFactory;

    protected $fillable = [
        'contest_id',
        'contestant_id',
        'rank_sum',
        'final_rank',
        'needs_committee_decision',
        'tiebreak_note',
        'is_disqualified',
        'dq_reason',
    ];

    protected function casts(): array
    {
        return [
            'is_disqualified' => 'boolean',
            'needs_committee_decision' => 'boolean',
            'rank_sum' => 'float',
        ];
    }

    public function contest(): BelongsTo
    {
        return $this->belongsTo(Contest::class);
    }

    public function contestant(): BelongsTo
    {
        return $this->belongsTo(Contestant::class);
    }
}
