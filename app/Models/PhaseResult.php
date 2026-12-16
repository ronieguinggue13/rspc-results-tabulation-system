<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PhaseResult extends Model
{
    use HasFactory;

    protected $fillable = [
        'contest_id',
        'contestant_id',
        'phase',
        'total_score',
        'rank',
    ];

    protected function casts(): array
    {
        return [
            'total_score' => 'decimal:2',
        ];
    }

    public function scopeOrderedByRank(Builder $query): void
    {
        $rank = $query->getQuery()->getGrammar()->wrap('rank');

        $query->orderByRaw("CASE WHEN {$rank} IS NULL THEN 1 ELSE 0 END")
            ->orderBy('rank')
            ->orderBy('contestant_id');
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
