<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JudgeScoreSheet extends Model
{
    use HasFactory;

    protected $fillable = [
        'contest_id',
        'judge_id',
        'phase',
        'status',
        'submitted_at',
    ];

    protected function casts(): array
    {
        return [
            'phase' => 'integer',
            'submitted_at' => 'datetime',
        ];
    }

    public function contest(): BelongsTo
    {
        return $this->belongsTo(Contest::class);
    }

    public function judge(): BelongsTo
    {
        return $this->belongsTo(Judge::class);
    }

    public function components(): HasMany
    {
        return $this->hasMany(JudgeScoreComponent::class);
    }
}
