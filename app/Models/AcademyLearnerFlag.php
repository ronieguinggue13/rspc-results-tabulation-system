<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AcademyLearnerFlag extends Model
{
    protected $fillable = ['participant_key', 'is_nspc_placer', 'is_multi_year_nspc_placer', 'is_academy_alumnus'];

    protected function casts(): array
    {
        return ['is_nspc_placer' => 'boolean', 'is_multi_year_nspc_placer' => 'boolean', 'is_academy_alumnus' => 'boolean'];
    }

    public static function starsFor(?self $flag): int
    {
        return match (true) {
            (bool) $flag?->is_multi_year_nspc_placer => 5,
            (bool) $flag?->is_nspc_placer => 4,
            (bool) $flag?->is_academy_alumnus => 3,
            default => 2,
        };
    }
}
