<?php

namespace App\Services\Reports;

use App\Models\Contest;
use App\Models\Division;
use App\Services\PlacementPointsService;
use App\Services\Tabulation\OverallStandingsService;

class ReportDataService
{
    public function __construct(
        private readonly OverallStandingsService $standingsService,
        private readonly PlacementPointsService $placementPoints
    ) {}

    public function officialResults(Contest $contest): array
    {
        $limit = $contest->category->type === 'school_paper' ? 5 : 3;

        $results = $contest->finalResults()
            ->with(['contestant.division'])
            ->where('is_disqualified', false)
            ->whereNotNull('final_rank')
            ->orderBy('final_rank')
            ->limit($limit)
            ->get();

        return [
            'contest' => $contest,
            'results' => $results,
        ];
    }

    public function standings(): array
    {
        $contestResults = [];

        foreach (Contest::query()->with(['category'])->where('status', 'published')->get() as $contest) {
            foreach ($contest->finalResults()->with(['contestant.division'])->get() as $result) {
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
            }
        }

        return $this->standingsService->calculate(
            $contestResults,
            $this->placementPoints->getPointsMap()
        );
    }

    public function divisionResults(Division $division): array
    {
        $contestants = $division->contestants()
            ->with(['contest.category', 'finalResult'])
            ->get()
            ->filter(fn ($contestant): bool => $contestant->finalResult !== null
                && $contestant->contest->category->type !== 'school_paper'
            );

        return [
            'division' => $division,
            'contestants' => $contestants,
        ];
    }

    public function certificates(): array
    {
        $winners = [];

        foreach (Contest::query()->with(['category'])->get() as $contest) {
            $limit = $contest->category->type === 'school_paper' ? 5 : 3;

            foreach (
                $contest->finalResults()
                    ->with(['contestant.division'])
                    ->where('is_disqualified', false)
                    ->whereNotNull('final_rank')
                    ->orderBy('final_rank')
                    ->limit($limit)
                    ->get() as $result
            ) {
                $winners[] = [
                    'rank' => $result->final_rank,
                    'division_code' => $result->contestant->division->code,
                    'contest_name' => $contest->category->name.' · '.$contest->level.' · '.$contest->language,
                    'contestant_name' => $result->contestant->full_name,
                    'pen_name' => $result->contestant->pen_name,
                ];
            }
        }

        return $winners;
    }
}
