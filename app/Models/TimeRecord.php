<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TimeRecord extends Model
{
    use HasFactory;

    protected $fillable = [
        'contest_id',
        'contestant_id',
        'seconds_over_under',
        'deduction_points',
    ];

    protected function casts(): array
    {
        return [
            'seconds_over_under' => 'integer',
            'deduction_points' => 'decimal:2',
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
