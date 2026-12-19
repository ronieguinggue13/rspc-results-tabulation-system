<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScannedScoreSheet extends Model
{
    protected $fillable = ['contest_id', 'judge_id', 'phase', 'uploaded_by', 'path'];

    protected function casts(): array
    {
        return ['phase' => 'integer'];
    }

    public function judge(): BelongsTo
    {
        return $this->belongsTo(Judge::class);
    }
}
