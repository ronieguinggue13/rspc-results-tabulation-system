<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CoachEntryIdentity extends Model
{
    protected $fillable = ['contestant_id', 'normalized_name', 'key_name', 'key_school'];
}
