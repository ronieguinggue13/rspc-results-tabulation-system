<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AcademyTwg extends Model
{
    protected $fillable = ['name', 'employee_number', 'division_id', 'school_office'];

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }
}
