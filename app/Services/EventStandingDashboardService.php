<?php

namespace App\Services;

use App\Models\Contest;
use App\Services\Tabulation\OverallStandingsService;
use App\Services\Tabulation\SchoolPaperStandingService;

class EventStandingDashboardService
{
    public function __construct(
        private readonly OverallStandingsService $overallStandings,
        private readonly PlacementPointsService $placementPoints,
        private readonly SchoolPaperStandingService $topFiveStandings,
    ) {}

    public function forIndividual(): array
    {
        return $this->forType('individual');
    }

    public function forGroup(): array
    {
        return $this->forType('group');
    }

    public function forCombined(): array
    {
        return $this->forTypes(['individual', 'group']);
    }

    private function forType(string $type): array
    {
        return $this->forTypes([$type]);
    }

    private function forTypes(array $types): array
    {
        $contests = Contest::query()
            ->with(['category'])
            ->whereHas('category', fn ($query) => $query->whereIn('type', $types))
            ->withCount('contestants')
            ->orderBy('level')
            ->orderBy('language')
            ->orderBy('category_id')
            ->get();

        $contestResults = [];
        $topFiveResults = [];

        foreach ($contests as $contest) {
            foreach ($contest->finalResults()->with(['contestant.division'])->get() as $result) {
                if ($result->contestant->full_name === 'NO ENTRY') {
                    continue;
                }
                $division = $result->contestant->division;
                $contestResults[] = [
                    'division_id' => $division->id,
                    'division_code' => $division->code,
                    'division_name' => $division->name,
                    'contest_id' => $contest->id,
                    'contest_type' => $contest->category->type,
                    'rank' => $result->final_rank,
                    'is_disqualified' => $result->is_disqualified,
                ];

                if ($result->final_rank !== null) {
                    $topFiveResults[] = [
                        'division_id' => $division->id,
                        'division_code' => $division->code,
                        'division_name' => $division->name,
                        'level' => $contest->level,
                        'language' => $contest->language,
                        'rank' => $result->final_rank,
                        'is_disqualified' => $result->is_disqualified,
                    ];
                }
            }
        }

        $standings = $this->overallStandings->calculate(
            $contestResults,
            $this->placementPoints->getPointsMap()
        );
        $topFiveStandings = $this->topFiveStandings->calculate($topFiveResults);

        return [
            'contests' => $contests,
            'standings' => $standings,
            'topFiveStandings' => $topFiveStandings,
            'topFivePerformingDivisions' => $topFiveStandings['overall'],
            'summary' => [
                'contest_count' => $contests->count(),
                'individual_count' => $contests->filter(
                    fn (Contest $contest): bool => $contest->category->type === 'individual'
                )->count(),
                'group_count' => $contests->filter(
                    fn (Contest $contest): bool => $contest->category->type === 'group'
                )->count(),
                'published_count' => $contests->where('status', 'published')->count(),
                'locked_count' => $contests->where('status', 'locked')->count(),
            ],
        ];
    }
}
