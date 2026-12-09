<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Criterion extends Model
{
    use HasFactory;

    protected $fillable = [
        'contest_id',
        'category_id',
        'group_name',
        'name',
        'weight_percent',
        'max_points',
        'sort',
    ];

    public function contest(): BelongsTo
    {
        return $this->belongsTo(Contest::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ContestCategory::class, 'category_id');
    }

    public function scores(): HasMany
    {
        return $this->hasMany(Score::class);
    }
}
