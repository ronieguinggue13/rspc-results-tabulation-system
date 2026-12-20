<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AcademyLibraryItem extends Model
{
    protected $fillable = ['kind', 'title', 'path', 'contestant_id', 'uploaded_by', 'analysis'];

    protected function casts(): array
    {
        return ['analysis' => 'array'];
    }

    public function contestant(): BelongsTo
    {
        return $this->belongsTo(Contestant::class);
    }
}
