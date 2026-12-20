<?php

namespace App\Services;

use App\Models\AcademyActivity;
use App\Models\AcademyTwg;
use Illuminate\Support\Collection;

class AcademyActivityRosterService
{
    public function __construct(
        private readonly CliniquingLearnersService $cliniquing,
        private readonly AutomaticLearnerSelectionService $automatic,
        private readonly AcademyAttendanceService $attendance,
    ) {}

    public function all(): Collection
    {
        return $this->attendance->rows(
            $this->cliniquing->learners($this->automatic),
            AcademyTwg::query()->with(['division', 'categories'])->get(),
            $this->attendance->judges(),
        )->unique('participant_key')->values();
    }

    public function included(AcademyActivity $activity): Collection
    {
        $excluded = array_fill_keys($activity->exclusions()->pluck('participant_key')->all(), true);

        return $this->all()->reject(fn (array $row): bool => isset($excluded[$row['participant_key']]))->values();
    }

    public function fingerprint(Collection $rows): string
    {
        $keys = $rows->pluck('participant_key')->sort()->values()->all();

        return hash('sha256', json_encode($keys, JSON_THROW_ON_ERROR));
    }

    public function eligible(AcademyActivity $activity): Collection
    {
        $days = (int) $activity->start_date->diffInDays($activity->end_date) + 1;
        $keys = $activity->attendances()
            ->where('present', true)
            ->whereBetween('date', [$activity->start_date->toDateString(), $activity->end_date->toDateString()])
            ->selectRaw('participant_key, COUNT(*) as days_present')
            ->groupBy('participant_key')
            ->havingRaw('COUNT(*) = ?', [$days])
            ->pluck('participant_key')
            ->all();

        $eligible = array_fill_keys($keys, true);

        return $this->included($activity)->filter(fn (array $row): bool => isset($eligible[$row['participant_key']]))->values();
    }
}
