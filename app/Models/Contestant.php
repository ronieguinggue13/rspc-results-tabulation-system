<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Contestant extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::created(fn (Contestant $entry) => CoachSchool::ensureForEntry($entry));
        static::updated(function (Contestant $entry): void {
            if ($entry->wasChanged('coach') || ($entry->wasChanged('full_name') && $entry->getOriginal('full_name') === 'NO ENTRY')) {
                CoachSchool::ensureForEntry($entry);
            }
        });
    }

    protected $fillable = [
        'registration_id',
        'school_paper_id',
        'learner_contestant_id',
        'conference_name',
        'absence_reason',
        'absent_at',
        'absent_by',
        'division_id',
        'contest_id',
        'full_name',
        'pen_name',
        'gender',
        'school',
        'coach',
        'school_paper_name',
        'school_head',
        'station_name',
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

    public function schoolPaperOrStation(ContestCategory $category): ?string
    {
        return $category->usesStationName() ? $this->station_name : $this->school_paper_name;
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    public function contest(): BelongsTo
    {
        return $this->belongsTo(Contest::class);
    }

    public function schoolPaper(): BelongsTo
    {
        return $this->belongsTo(SchoolPaper::class);
    }

    public function learnerContestant(): BelongsTo
    {
        return $this->belongsTo(LearnerContestant::class);
    }

    public function absentBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'absent_by');
    }

    public function teamMembers(): HasMany
    {
        return $this->hasMany(TeamMember::class);
    }

    public function coachIdentities(): HasMany
    {
        return $this->hasMany(CoachEntryIdentity::class);
    }

    public function scores(): HasMany
    {
        return $this->hasMany(Score::class);
    }

    public function phaseResults(): HasMany
    {
        return $this->hasMany(PhaseResult::class);
    }

    public function phaseCodes(): HasMany
    {
        return $this->hasMany(PhaseCode::class);
    }

    public function learnerEventHistories(): HasMany
    {
        return $this->hasMany(LearnerEventHistory::class);
    }

    public function timeRecord(): HasOne
    {
        return $this->hasOne(TimeRecord::class);
    }

    public function finalResult(): HasOne
    {
        return $this->hasOne(FinalResult::class);
    }

    public function announcedRankOverride(): HasOne
    {
        return $this->hasOne(AnnouncedRankOverride::class);
    }

    public function schoolPaperOffenses(): HasMany
    {
        return $this->hasMany(SchoolPaperOffense::class);
    }
}
