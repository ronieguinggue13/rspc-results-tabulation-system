<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LearnerContestant extends Model
{
    use HasFactory;

    protected $fillable = [
        'lrn',
        'full_name',
    ];

    public function eventHistories(): HasMany
    {
        return $this->hasMany(LearnerEventHistory::class);
    }

    public function contestants(): HasMany
    {
        return $this->hasMany(Contestant::class);
    }

    public function teamMembers(): HasMany
    {
        return $this->hasMany(TeamMember::class);
    }
}
