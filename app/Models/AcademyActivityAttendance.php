<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AcademyActivityAttendance extends Model
{
    protected $fillable = ['activity_id', 'participant_key', 'date', 'present'];

    protected function casts(): array
    {
        return ['date' => 'date', 'present' => 'boolean'];
    }
}
