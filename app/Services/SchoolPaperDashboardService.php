<?php

namespace App\Services;

use App\Models\Contest;
use App\Models\Division;
use App\Models\FinalResult;
use App\Services\Tabulation\SchoolPaperStandingService;

class SchoolPaperDashboardService
{
    public function __construct(private readonly SchoolPaperStandingService $standingService) {}

    public function get(): array
    {
        $contests = Contest::query()
            ->with(['category'])
            ->whereHas('category', fn ($query) => $query->where('type', 'school_paper'))
            ->withCount('contestants')
            ->orderBy('level')
            ->orderBy('language')
            ->orderBy('category_id')
            ->get();

        $results = FinalResult::query()
            ->with(['contest.category', 'contestant.division'])
            ->whereHas('contest.category', fn ($query) => $query->where('type', 'school_paper'))
            ->whereNotNull('final_rank')
            ->get()
            ->map(static fn (FinalResult $result): array => [
                'division_id' => $result->contestant->division_id,
                'division_code' => $result->contestant->division->code,
                'division_name' => $result->contestant->division->name,
                'level' => $result->contest->level,
                'language' => $result->contest->language,
                'rank' => $result->final_rank,
                'is_disqualified' => $result->is_disqualified,
            ])
            ->all();

        $standings = $this->standingService->calculate($results);

        return [
            'contests' => $contests,
            'summary' => [
                'contest_count' => $contests->count(),
                'ongoing_count' => $contests->where('status', 'ongoing')->count(),
                'locked_count' => $contests->where('status', 'locked')->count(),
                'published_count' => $contests->where('status', 'published')->count(),
                'division_count' => Division::query()->count(),
            ],
            'standings' => $standings,
        ];
    }
}
