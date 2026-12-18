<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnnouncedRankOverride extends Model
{
    protected $fillable = ['contestant_id', 'rank'];

    protected function casts(): array
    {
        return ['rank' => 'integer'];
    }

    public function contestant(): BelongsTo
    {
        return $this->belongsTo(Contestant::class);
    }
}
