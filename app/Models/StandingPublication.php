<?php

namespace App\Models;

use App\Services\EventStandingDashboardService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class StandingPublication extends Model
{
    protected $fillable = ['dashboard_type', 'lens', 'entries', 'public_access'];

    protected function casts(): array
    {
        return ['entries' => 'array', 'public_access' => 'boolean'];
    }

    public function contests(): BelongsToMany
    {
        return $this->belongsToMany(Contest::class, 'standing_publication_contest');
    }

    public function isPhaseStanding(): bool
    {
        return $this->dashboard_type === 'individual'
            && array_key_exists($this->lens, EventStandingDashboardService::PHASE_LENSES);
    }

    public function usesPoints(): bool
    {
        return $this->lens === 'overall' || $this->isPhaseStanding();
    }

    public static function revokePhaseForContest(Contest $contest, int $phase): array
    {
        $publications = static::query()
            ->where('dashboard_type', 'individual')
            ->where('lens', 'phase_'.$phase)
            ->whereHas('contests', fn ($query) => $query->where('contests.id', $contest->id))
            ->lockForUpdate()
            ->get();
        $revoked = $publications->map(fn (StandingPublication $publication): array => [
            'dashboard_type' => $publication->dashboard_type,
            'lens' => $publication->lens,
        ])->all();
        foreach ($publications as $publication) {
            $publication->delete();
        }

        return $revoked;
    }
}
