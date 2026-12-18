<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class StandingPublication extends Model
{
    protected $fillable = ['dashboard_type', 'lens', 'entries', 'public_access'];

    protected function casts(): array
    {
        return ['entries' => 'array', 'public_access' => 'boolean'];
    }

    public function contests(): BelongsToMany
    {
        return $this->belongsToMany(Contest::class, 'standing_publication_contest');
    }
}
