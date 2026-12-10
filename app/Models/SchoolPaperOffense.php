<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchoolPaperOffense extends Model
{
    use HasFactory;

    protected $fillable = [
        'contestant_id',
        'offense_count',
        'action',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'offense_count' => 'integer',
        ];
    }

    public function contestant(): BelongsTo
    {
        return $this->belongsTo(Contestant::class);
    }
}
