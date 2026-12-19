<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SpecialAwardRankOverride extends Model
{
    protected $fillable = ['contest_id', 'contestant_id', 'team_member_id', 'award_title', 'candidate_key', 'rank'];

    protected function casts(): array
    {
        return ['rank' => 'integer'];
    }
}
