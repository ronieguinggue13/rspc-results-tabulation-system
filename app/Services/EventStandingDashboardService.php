<?php

namespace App\Services;

use App\Models\Contest;
use App\Services\Tabulation\OverallStandingsService;
use App\Services\Tabulation\SchoolPaperStandingService;
use Illuminate\Support\Collection;

class EventStandingDashboardService
{
    public const LENSES = [
        'overall' => 'Overall Division Standings',
        'elementary_english' => 'Top 5 Performing Divisions — Elementary English',
        'elementary_filipino' => 'Top 5 Performing Divisions — Elementary Filipino',
        'elementary' => 'Top 5 Performing Divisions — Elementary',
        'secondary_english' => 'Top 5 Performing Divisions — Secondary English',
        'secondary_filipino' => 'Top 5 Performing Divisions — Secondary Filipino',
        'secondary' => 'Top 5 Performing Divisions — Secondary',
    ];

    public const TYPES = [
        'individual' => 'Individual Events',
        'group' => 'Group Events',
        'combined' => 'Combined Individual & Group',
    ];

    public const PHASE_LENSES = [
        'phase_1' => 'Phase 1 Division Standings',
        'phase_2' => 'Phase 2 Division Standings',
        'phase_3' => 'Phase 3 Division Standings',
    ];

    public function __construct(
        private readonly OverallStandingsService $overallStandings,
        private readonly PlacementPointsService $placementPoints,
        private readonly SchoolPaperStandingService $topFiveStandings,
    ) {}

    public function forIndividual(array $filters = []): array
    {
        return $this->forTypes(['individual'], filters: $filters);
    }

    public function individualPhaseStandings(Collection $contests, array $filters = []): array
    {
        $contests->load(['phaseVerifications', 'phaseResults.contestant.division', 'phaseResults.contestant.finalResult']);
        $results = [1 => [], 2 => [], 3 => []];
        foreach ($contests as $contest) {
            foreach ($contest->phaseResults as $result) {
                $phase = (int) $result->phase;
                if (! in_array($phase, $contest->individualPhases(), true)
                    || ! $contest->isPhaseVerified($phase)
                    || $result->contestant->full_name === 'NO ENTRY') {
                    continue;
                }
                $division = $result->contestant->division;
                $results[$phase][] = [
                    'division_id' => $division->id,
                    'division_code' => $division->code,
                    'division_name' => $division->name,
                    'contest_id' => $contest->id,
                    'contest_type' => 'individual',
                    'rank' => $result->rank,
                    'is_disqualified' => $result->rank === null || (bool) $result->contestant->finalResult?->is_disqualified,
                ];
            }
        }

        $points = $this->placementPoints->getPointsMap();
        $standings = [];
        foreach ($results as $phase => $phaseResults) {
            $ranking = $this->overallStandings->calculate($phaseResults, $points);
            if ($filters['division_id'] ?? null) {
                $divisionId = (int) $filters['division_id'];
                $ranking = array_values(array_filter($ranking, fn (array $row): bool => $row['division_id'] === $divisionId));
            }
            $standings[$phase] = $ranking;
        }

        return $standings;
    }

    public function forGroup(array $filters = []): array
    {
        return $this->forTypes(['group'], filters: $filters);
    }

    public function forCombined(array $filters = []): array
    {
        return $this->forTypes(['individual', 'group'], filters: $filters);
    }

    public function publicationData(string $type, string $lens): array
    {
        $types = $type === 'combined' ? ['individual', 'group'] : [$type];
        $parts = explode('_', $lens);
        $query = Contest::query()
            ->whereHas('category', fn ($query) => $query->whereIn('type', $types))
            ->whereIn('status', ['locked', 'published']);

        if ($lens !== 'overall') {
            $query->where('level', ucfirst($parts[0]));
            if (isset($parts[1])) {
                $query->where('language', ucfirst($parts[1]));
            }
        }

        $contestIds = $query->orderBy('id')->lockForUpdate()->pluck('id')->all();
        $data = $this->forTypes($types, $contestIds);

        return [
            'contest_ids' => $contestIds,
            'entries' => $lens === 'overall'
                ? $this->snapshotBreakdownLabels($data['standings'], $data['contests'])
                : $data['topFiveStandings'][$lens],
        ];
    }

    public function phasePublicationData(int $phase): array
    {
        $contests = Contest::query()
            ->whereHas('category', fn ($query) => $query->where('type', 'individual'))
            ->with('category')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $standings = $this->individualPhaseStandings($contests);
        $contestIds = $contests->filter(fn (Contest $contest): bool => in_array($phase, $contest->individualPhases(), true)
            && $contest->isPhaseVerified($phase)
            && $contest->phaseResults->contains(fn ($result): bool => (int) $result->phase === $phase
                && $result->contestant->full_name !== 'NO ENTRY'))
            ->modelKeys();

        return ['contest_ids' => $contestIds, 'entries' => $this->snapshotBreakdownLabels($standings[$phase], $contests)];
    }

    private function snapshotBreakdownLabels(array $standings, Collection $contests): array
    {
        $contestsById = $contests->keyBy('id');
        foreach ($standings as &$division) {
            foreach ($division['contest_breakdown'] as &$placement) {
                $contest = $contestsById[$placement['contest_id']];
                $placement['contest_label'] = "{$contest->category->name} · {$contest->level} / {$contest->language}";
            }
            unset($placement);
        }
        unset($division);

        return $standings;
    }

    private function forTypes(array $types, ?array $contestIds = null, array $filters = []): array
    {
        $contests = Contest::query()
            ->with(['category'])
            ->whereHas('category', fn ($query) => $query->whereIn('type', $types))
            ->when($contestIds !== null, fn ($query) => $query->whereIn('id', $contestIds))
            ->when($filters['contest_id'] ?? null, fn ($query, $id) => $query->where('id', $id))
            ->when($filters['level'] ?? null, fn ($query, $level) => $query->where('level', $level))
            ->when($filters['language'] ?? null, fn ($query, $language) => $query->where('language', $language))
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
        if ($filters['division_id'] ?? null) {
            $divisionId = (int) $filters['division_id'];
            $standings = array_values(array_filter($standings, fn (array $row): bool => $row['division_id'] === $divisionId));
            foreach ($topFiveStandings as &$ranking) {
                $ranking = array_values(array_filter($ranking, fn (array $row): bool => $row['division_id'] === $divisionId));
            }
            unset($ranking);
        }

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
