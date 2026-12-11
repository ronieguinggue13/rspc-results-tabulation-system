<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContestCategory extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'type',
        'has_levels',
        'level_allowed',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'has_levels' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function contests(): HasMany
    {
        return $this->hasMany(Contest::class, 'category_id');
    }

    public function criteria(): HasMany
    {
        return $this->hasMany(Criterion::class, 'category_id');
    }

    public function usesStationName(): bool
    {
        return $this->type === 'group'
            && in_array($this->name, [
                'Radio Script Writing & Broadcasting',
                'TV Script Writing & Broadcasting',
            ], true);
    }
}
