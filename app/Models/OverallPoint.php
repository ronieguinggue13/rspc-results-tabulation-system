<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OverallPoint extends Model
{
    use HasFactory;

    protected $fillable = [
        'division_id',
        'contest_id',
        'rank',
        'points_awarded',
    ];

    protected function casts(): array
    {
        return [
            'points_awarded' => 'decimal:2',
        ];
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    public function contest(): BelongsTo
    {
        return $this->belongsTo(Contest::class);
    }
}
