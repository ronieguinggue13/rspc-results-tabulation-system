<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeamMember extends Model
{
    use HasFactory;

    protected $fillable = [
        'contestant_id',
        'name',
        'gender',
        'school',
        'coach',
        'role',
    ];

    public function contestant(): BelongsTo
    {
        return $this->belongsTo(Contestant::class);
    }
}
