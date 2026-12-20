<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AcademyLearnerFlag extends Model
{
    protected $fillable = ['participant_key', 'is_nspc_placer', 'is_academy_alumnus'];

    protected function casts(): array
    {
        return ['is_nspc_placer' => 'boolean', 'is_academy_alumnus' => 'boolean'];
    }
}
