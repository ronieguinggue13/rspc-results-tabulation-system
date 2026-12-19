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
        'is_national_qualifier',
        'is_excluded_from_national_qualifiers',
        'is_in_enhancement_cliniquing',
    ];

    protected function casts(): array
    {
        return [
            'absent_at' => 'datetime',
            'is_national_qualifier' => 'boolean',
            'is_excluded_from_national_qualifiers' => 'boolean',
            'is_in_enhancement_cliniquing' => 'boolean',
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
