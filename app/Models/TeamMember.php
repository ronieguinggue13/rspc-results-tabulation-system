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
        'learner_contestant_id',
        'name',
        'gender',
        'school',
        'role',
        'absence_reason',
        'absent_at',
        'absent_by',
    ];

    protected function casts(): array
    {
        return [
            'absent_at' => 'datetime',
        ];
    }

    public function contestant(): BelongsTo
    {
        return $this->belongsTo(Contestant::class);
    }

    public function learnerContestant(): BelongsTo
    {
        return $this->belongsTo(LearnerContestant::class);
    }

    public function absentBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'absent_by');
    }
}
