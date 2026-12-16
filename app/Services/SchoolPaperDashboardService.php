<?php

namespace App\Services;

use App\Models\Contest;
use App\Models\Division;
use App\Models\FinalResult;
use App\Models\SchoolPaper;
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
            ->with(['contest.category', 'contestant.division', 'contestant.schoolPaper'])
            ->whereHas('contest.category', fn ($query) => $query->where('type', 'school_paper'))
            ->whereNotNull('final_rank')
            ->orderBy('id')
            ->get()
            ->map(static function (FinalResult $result): array {
                $name = trim((string) ($result->contestant->schoolPaper?->name ?? $result->contestant->school_paper_name));

                return [
                    'division_id' => $result->contestant->division_id,
                    'division_code' => $result->contestant->division->code,
                    'division_name' => $result->contestant->division->name,
                    'level' => $result->contest->level,
                    'language' => $result->contest->language,
                    'rank' => $result->final_rank,
                    'is_disqualified' => $result->is_disqualified,
                    'is_placeholder' => $result->contestant->full_name === 'NO ENTRY',
                    'paper_id' => $name === '' ? null : SchoolPaper::nameKey($name),
                    'paper_name' => $name === '' ? null : $name,
                    'has_shared_paper' => $result->contestant->schoolPaper !== null,
                ];
            })
            ->all();

        $standings = $this->standingService->calculate($results);
        $paperResults = array_values(array_filter($results, fn (array $result): bool => ! $result['is_placeholder'] && $result['paper_id'] !== null));
        $paperNames = [];
        foreach ($paperResults as $result) {
            if (! isset($paperNames[$result['paper_id']]) || $result['has_shared_paper']) {
                $paperNames[$result['paper_id']] = $result['paper_name'];
            }
        }
        foreach ($paperResults as &$result) {
            $result['paper_name'] = $paperNames[$result['paper_id']];
        }
        unset($result);
        $unidentifiedPapers = count(array_filter(
            $results,
            fn (array $result): bool => ! $result['is_placeholder'] && ! $result['is_disqualified']
                && (int) $result['rank'] >= 1 && (int) $result['rank'] <= 5 && $result['paper_id'] === null
        ));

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
            'paperStandings' => $this->standingService->calculatePapers($paperResults),
            'unidentifiedPapers' => $unidentifiedPapers,
        ];
    }
}
