<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AcademyActivity extends Model
{
    protected $fillable = ['name', 'venue', 'start_date', 'end_date'];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date'];
    }

    public function exclusions(): HasMany
    {
        return $this->hasMany(AcademyActivityExclusion::class, 'activity_id');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(AcademyActivityAttendance::class, 'activity_id');
    }
}
