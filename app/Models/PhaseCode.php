<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PhaseCode extends Model
{
    use HasFactory;

    protected $fillable = [
        'contest_id',
        'contestant_id',
        'phase',
        'suffix',
        'code',
    ];

    protected function casts(): array
    {
        return [
            'phase' => 'integer',
            'suffix' => 'integer',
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
