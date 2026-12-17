<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SpecialAwardPublication extends Model
{
    protected $fillable = ['contest_id', 'award_title', 'award_data', 'public_access'];

    protected function casts(): array
    {
        return ['award_data' => 'array', 'public_access' => 'boolean'];
    }

    public function contest(): BelongsTo
    {
        return $this->belongsTo(Contest::class);
    }
}
