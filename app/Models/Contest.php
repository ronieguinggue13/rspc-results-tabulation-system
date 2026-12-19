<?php

namespace App\Models;

use App\Services\EventWideJudgeAssignmentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Contest extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::created(fn (Contest $contest) => app(EventWideJudgeAssignmentService::class)->assignToNewContest($contest));
    }

    protected $fillable = [
        'category_id',
        'level',
        'language',
        'status',
        'validator_confirmed_at',
        'validator_confirmed_by',
        'confirmed_results_printed_at',
        'public_results_open',
        'exclude_phase_three',
    ];

    protected function casts(): array
    {
        return [
            'validator_confirmed_at' => 'datetime',
            'confirmed_results_printed_at' => 'datetime',
            'public_results_open' => 'boolean',
            'exclude_phase_three' => 'boolean',
        ];
    }

    public function scopeFilterLevelMediumCode(Builder $query, ?string $level, ?string $medium, ?string $code): void
    {
        $query
            ->when($level !== null && $level !== '', fn (Builder $query) => $query->where('level', $level))
            ->when($medium !== null && $medium !== '', fn (Builder $query) => $query->where('language', $medium))
            ->when($code !== null && $code !== '', fn (Builder $query) => $query->whereHas('contestants', function (Builder $contestants) use ($code): void {
                $contestants->where(function (Builder $query) use ($code): void {
                    $query->where('pen_name', 'like', '%'.$code.'%')
                        ->orWhereHas('phaseCodes', fn (Builder $codes) => $codes->where('code', 'like', '%'.$code.'%'));
                });
            }));
    }

    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validator_confirmed_by');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ContestCategory::class, 'category_id');
    }

    public function contestants(): HasMany
    {
        return $this->hasMany(Contestant::class);
    }

    public function judges(): BelongsToMany
    {
        return $this->belongsToMany(Judge::class)
            ->withPivot('phase')
            ->withTimestamps();
    }

    public function criteria(): HasMany
    {
        return $this->hasMany(Criterion::class);
    }

    public function scores(): HasMany
    {
        return $this->hasMany(Score::class);
    }

    public function specialAwardPublications(): HasMany
    {
        return $this->hasMany(SpecialAwardPublication::class);
    }

    public function specialAwardRankOverrides(): HasMany
    {
        return $this->hasMany(SpecialAwardRankOverride::class);
    }

    public function phaseResults(): HasMany
    {
        return $this->hasMany(PhaseResult::class);
    }

    public function phaseVerifications(): HasMany
    {
        return $this->hasMany(ContestPhaseVerification::class);
    }

    public function isPhaseVerified(int $phase): bool
    {
        if ($this->relationLoaded('phaseVerifications')) {
            return $this->phaseVerifications->contains('phase', $phase);
        }

        return $this->phaseVerifications()->where('phase', $phase)->exists();
    }

    public function individualPhases(): array
    {
        $phases = $this->category->individualPhases();

        return $this->exclude_phase_three ? array_values(array_diff($phases, [3])) : $phases;
    }

    public function eventLevelMediumCode(): string
    {
        $level = match ($this->level) {
            'Elementary' => 'E',
            'Secondary' => 'S',
            default => 'X',
        };
        $medium = match ($this->language) {
            'English' => 'E',
            'Filipino' => 'F',
            default => 'X',
        };

        return $this->category->eventCode().$level.$medium;
    }

    public function phaseCodePhases(): array
    {
        return $this->category->type === 'individual' ? $this->individualPhases() : $this->category->phaseCodePhases();
    }

    public function canEnterPhaseScores(int $phase): bool
    {
        return in_array($phase, $this->individualPhases(), true)
            && ! in_array($this->status, ['locked', 'published'], true)
            && ! $this->isPhaseVerified($phase);
    }

    public function canVerifyPhase(int $phase): bool
    {
        return $this->canEnterPhaseScores($phase)
            && ($phase === 1 || $this->isPhaseVerified($phase - 1));
    }

    public function canPrintPhaseCodes(int $phase): bool
    {
        return $this->category->type === 'individual'
            && in_array($phase, $this->phaseCodePhases(), true);
    }

    public function phaseCodes(): HasMany
    {
        return $this->hasMany(PhaseCode::class);
    }

    public function timeRecords(): HasMany
    {
        return $this->hasMany(TimeRecord::class);
    }

    public function finalResults(): HasMany
    {
        return $this->hasMany(FinalResult::class);
    }

    public function overallPoints(): HasMany
    {
        return $this->hasMany(OverallPoint::class);
    }

    public function registrars(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'contest_registrar', 'contest_id', 'user_id')
            ->withTimestamps();
    }
}
