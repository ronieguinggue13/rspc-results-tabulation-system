<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AcademyActivityExclusion extends Model
{
    protected $fillable = ['activity_id', 'participant_key', 'participant_name'];
}
