<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Contest extends Model
{
    use HasFactory;

    protected $fillable = [
        'category_id',
        'level',
        'language',
        'status',
        'validator_confirmed_at',
        'validator_confirmed_by',
    ];

    protected function casts(): array
    {
        return [
            'validator_confirmed_at' => 'datetime',
        ];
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

    public function phaseResults(): HasMany
    {
        return $this->hasMany(PhaseResult::class);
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
