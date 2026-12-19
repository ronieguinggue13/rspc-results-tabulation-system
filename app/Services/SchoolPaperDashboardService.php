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

    public function get(array $filters = []): array
    {
        $contests = Contest::query()
            ->with(['category'])
            ->whereHas('category', fn ($query) => $query->where('type', 'school_paper'))
            ->when($filters['contest_id'] ?? null, fn ($query, $id) => $query->where('id', $id))
            ->when($filters['level'] ?? null, fn ($query, $level) => $query->where('level', $level))
            ->when($filters['language'] ?? null, fn ($query, $language) => $query->where('language', $language))
            ->withCount('contestants')
            ->orderBy('level')
            ->orderBy('language')
            ->orderBy('category_id')
            ->get();

        $results = FinalResult::query()
            ->with(['contest.category', 'contestant.division', 'contestant.schoolPaper'])
            ->whereHas('contest.category', fn ($query) => $query->where('type', 'school_paper'))
            ->whereIn('contest_id', $contests->modelKeys())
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
        $paperStandings = $this->standingService->calculatePapers($paperResults);
        if ($filters['division_id'] ?? null) {
            $divisionId = (int) $filters['division_id'];
            $divisionCode = Division::query()->findOrFail($divisionId)->code;
            foreach ($standings as &$ranking) {
                $ranking = array_values(array_filter($ranking, fn (array $row): bool => $row['division_id'] === $divisionId));
            }
            unset($ranking);
            foreach ($paperStandings as &$ranking) {
                $ranking = array_values(array_filter($ranking, fn (array $row): bool => in_array($divisionCode, $row['division_codes'], true)));
            }
            unset($ranking);
        }
        $unidentifiedPapers = count(array_filter(
            $results,
            fn (array $result): bool => ! $result['is_placeholder'] && ! $result['is_disqualified']
                && (int) $result['rank'] >= 1 && (int) $result['rank'] <= 5 && $result['paper_id'] === null
                && (! ($filters['division_id'] ?? null) || $result['division_id'] === (int) $filters['division_id'])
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
            'paperStandings' => $paperStandings,
            'unidentifiedPapers' => $unidentifiedPapers,
        ];
    }
}
