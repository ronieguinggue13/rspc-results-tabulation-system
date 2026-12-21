<?php

namespace App\Services\Reports;

use App\Models\AcademyTwg;
use App\Models\CoachSchool;
use App\Models\Contest;
use App\Models\Contestant;
use App\Models\Division;
use App\Models\SchoolOfficeOption;
use App\Models\RoleTaskOption;
use App\Services\PlacementPointsService;
use App\Services\Tabulation\OverallStandingsService;
use App\Support\CoachList;
use App\Support\RoleTaskList;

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
            ->whereHas('contestant', fn ($query) => $query->where('full_name', '!=', 'NO ENTRY'))
            ->orderBy('final_rank')
            ->limit($limit)
            ->get();

        return [
            'contest' => $contest,
            'results' => $results,
        ];
    }

    public function officialReportResults(Contest $contest): array
    {
        $results = $contest->finalResults()
            ->with(['contestant.division', 'contestant.teamMembers', 'contestant.announcedRankOverride', 'contestant.phaseCodes'])
            ->where('is_disqualified', false)
            ->where('final_rank', '>', 0)
            ->whereHas('contestant', fn ($query) => $query->where('full_name', '!=', 'NO ENTRY'))
            ->get()
            ->sortBy([
                fn ($a, $b): int => ($a->contestant->announcedRankOverride?->rank ?? $a->final_rank)
                    <=> ($b->contestant->announcedRankOverride?->rank ?? $b->final_rank),
                fn ($a, $b): int => $a->id <=> $b->id,
            ])->values();

        return [
            'contest' => $contest,
            'results' => $results->filter(fn ($result): bool => ($result->contestant->announcedRankOverride?->rank ?? $result->final_rank) <= 5)->values(),
            'allResults' => $results,
        ];
    }

    public function standings(bool $publicOnly = false): array
    {
        $contestResults = [];

        foreach (Contest::query()->with(['category'])->where('status', 'published')
            ->when($publicOnly, fn ($query) => $query->where('public_results_open', true))->get() as $contest) {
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
                    ->whereHas('contestant', fn ($query) => $query->where('full_name', '!=', 'NO ENTRY'))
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

    public function schoolReport(): array
    {
        $contestants = Contestant::query()
            ->with(['contest.category', 'finalResult', 'teamMembers'])
            ->where('full_name', '!=', 'NO ENTRY')
            ->orderBy('school')
            ->orderBy('full_name')
            ->get();
        $schools = [];
        $performance = [];
        $placementPoints = $this->placementPoints->getPointsMap();

        foreach ($contestants as $contestant) {
            $schoolName = trim($contestant->school);
            $schoolOccurrences = [];
            if ($contestant->contest->category->type === 'group' && $contestant->teamMembers->isNotEmpty()) {
                foreach ($contestant->teamMembers as $member) {
                    $memberSchool = trim((string) ($member->school ?: $schoolName));
                    $memberSchoolKey = strtolower($memberSchool);
                    $schoolOccurrences[$memberSchoolKey] ??= [
                        'school' => $memberSchool,
                        'entry_count' => 0,
                    ];
                    $schoolOccurrences[$memberSchoolKey]['entry_count']++;
                }
            } else {
                $schoolOccurrences[strtolower($schoolName)] = [
                    'school' => $schoolName,
                    'entry_count' => 1,
                ];
            }
            $paperName = trim((string) $contestant->school_paper_name);
            $level = $contestant->contest->level;

            foreach ($schoolOccurrences as $schoolKey => $occurrence) {
                $occurrenceSchool = $occurrence['school'];
                $schools[$schoolKey] ??= [
                    'school' => $occurrenceSchool,
                    'entry_count' => 0,
                    'school_papers' => [],
                ];
                $schools[$schoolKey]['entry_count'] += $occurrence['entry_count'];
                if ($paperName !== '') {
                    $schools[$schoolKey]['school_papers'][strtolower($paperName)] = $paperName;
                }

                $performanceKey = $schoolKey.'|'.$level;
                $performance[$performanceKey] ??= [
                    'school' => $occurrenceSchool,
                    'level' => $level,
                    'entry_count' => 0,
                    'first_places' => 0,
                    'second_places' => 0,
                    'third_places' => 0,
                    'placement_points' => 0.0,
                ];
                $performance[$performanceKey]['entry_count'] += $occurrence['entry_count'];
            }

            $result = $contestant->finalResult;
            if (
                $result === null
                || $contestant->contest->status !== 'published'
                || $result->is_disqualified
                || $contestant->contest->category->type === 'school_paper'
                || ! in_array((int) $result->final_rank, [1, 2, 3], true)
            ) {
                continue;
            }

            $rank = (int) $result->final_rank;
            $rankKey = match ($rank) {
                1 => 'first_places',
                2 => 'second_places',
                3 => 'third_places',
            };
            foreach ($schoolOccurrences as $schoolKey => $occurrence) {
                $performanceKey = $schoolKey.'|'.$level;
                $performance[$performanceKey][$rankKey]++;
                $performance[$performanceKey]['placement_points'] += (float) ($placementPoints[$rank] ?? 0);
            }
        }

        foreach ($schools as &$school) {
            $school['school_papers'] = array_values($school['school_papers']);
            sort($school['school_papers'], SORT_NATURAL | SORT_FLAG_CASE);
        }
        unset($school);

        foreach ($performance as &$levelPerformance) {
            $levelPerformance['placement_points'] = round($levelPerformance['placement_points'], 2);
        }
        unset($levelPerformance);

        $schools = array_values($schools);
        $performance = array_values($performance);
        usort($schools, static fn (array $first, array $second): int => strcasecmp($first['school'], $second['school']));
        usort($performance, static fn (array $first, array $second): int => strcmp($first['level'], $second['level'])
            ?: strcasecmp($first['school'], $second['school']));

        return [
            'schools' => $schools,
            'performance' => $performance,
        ];
    }

    public function editableMasterlists(?int $roleCategoryId = null): array
    {
        $contestants = Contestant::query()
            ->with(['contest.category', 'division', 'learnerContestant', 'teamMembers.learnerContestant'])
            ->orderBy('school')
            ->orderBy('full_name')
            ->get(['id', 'contest_id', 'division_id', 'learner_contestant_id', 'school', 'school_paper_name', 'full_name', 'coach']);
        $schools = [];
        $schoolPapers = [];
        $learners = [];
        $coaches = [];
        $roles = [];
        $roleAssignments = ['single' => [], 'multiple' => []];
        $teams = [];
        $coachSchools = CoachSchool::query()->get()->keyBy('normalized_name');

        $addPerson = static function (array &$list, string $name, string $school): void {
            $name = trim($name);
            if ($name === '') {
                return;
            }

            $key = mb_strtolower($name);
            $list[$key] ??= [
                'name' => $name,
                'entry_count' => 0,
                'schools' => [],
                'school_counts' => [],
            ];
            $list[$key]['entry_count']++;

            $school = trim($school);
            if ($school !== '') {
                $list[$key]['schools'][strtolower($school)] = $school;
                $schoolKey = strtolower($school);
                $list[$key]['school_counts'][$schoolKey] = ($list[$key]['school_counts'][$schoolKey] ?? 0) + 1;
            }
        };

        foreach ($contestants as $contestant) {
            if ($contestant->full_name === 'NO ENTRY') {
                continue;
            }

            $schoolName = trim($contestant->school);
            $schoolOccurrences = [];
            $event = implode(' / ', array_filter([
                $contestant->contest->category->name,
                $contestant->contest->level,
                $contestant->contest->language,
            ]));
            $reference = [
                'contest_id' => $contestant->contest_id,
                'contestant_id' => $contestant->id,
                'name' => $contestant->full_name,
                'event' => $event,
                'open' => ! in_array($contestant->contest->status, ['locked', 'published'], true),
            ];
            if ($contestant->contest->category->type === 'group') {
                $teams[] = $reference;
            }

            if ($contestant->contest->category->type === 'group' && $contestant->teamMembers->isNotEmpty()) {
                foreach ($contestant->teamMembers as $member) {
                    $memberSchool = trim((string) ($member->school ?: $schoolName));
                    $schoolKey = strtolower($memberSchool);
                    $schoolOccurrences[$schoolKey] = $memberSchool;
                    $schools[$schoolKey] ??= [
                        'name' => $memberSchool,
                        'entry_count' => 0,
                    ];
                    $schools[$schoolKey]['entry_count']++;
                    $schools[$schoolKey]['breakdown'][] = ['name' => $member->name, 'type' => 'Group member', 'event' => $event, 'registration' => $reference];
                    $addPerson($learners, $member->name, $memberSchool);
                    if (trim($member->name) !== '') {
                        $learners[mb_strtolower(trim($member->name))]['records'][] = $reference + [
                            'member_id' => $member->id,
                            'lrn' => $member->learnerContestant?->lrn,
                            'academy_number' => $member->learnerContestant?->academy_number,
                        ];
                    }
                    if ($roleCategoryId === null || (int) $contestant->contest->category_id === $roleCategoryId) {
                        $memberRoles = RoleTaskList::parse($member->role);
                        foreach ($memberRoles as $roleName) {
                            $addPerson($roles, $roleName, $memberSchool);
                        }
                        if ($memberRoles !== []) {
                            $roleAssignments[count($memberRoles) === 1 ? 'single' : 'multiple'][] = [
                                'name' => $member->name,
                                'school' => $memberSchool,
                                'event' => $event,
                                'roles' => $memberRoles,
                            ];
                        }
                    }
                }
            } elseif ($contestant->contest->category->type === 'group') {
                $schoolKey = strtolower($schoolName);
                $schoolOccurrences[$schoolKey] = $schoolName;
                $schools[$schoolKey] ??= [
                    'name' => $schoolName,
                    'entry_count' => 0,
                ];
                $schools[$schoolKey]['entry_count']++;
                $schools[$schoolKey]['breakdown'][] = ['name' => $contestant->full_name, 'type' => 'Group entry', 'event' => $event, 'registration' => $reference];
            } else {
                $schoolKey = strtolower($schoolName);
                $schoolOccurrences[$schoolKey] = $schoolName;
                $schools[$schoolKey] ??= [
                    'name' => $schoolName,
                    'entry_count' => 0,
                ];
                $schools[$schoolKey]['entry_count']++;
                $schools[$schoolKey]['breakdown'][] = [
                    'name' => $contestant->full_name,
                    'type' => $contestant->contest->category->type === 'school_paper' ? 'School paper entry' : 'Individual entry',
                    'event' => $event,
                    'registration' => $reference,
                ];
                $addPerson($learners, $contestant->full_name, $schoolName);
                if ($contestant->contest->category->type === 'individual' && trim($contestant->full_name) !== '') {
                    $learners[mb_strtolower(trim($contestant->full_name))]['records'][] = $reference + [
                        'member_id' => null,
                        'lrn' => $contestant->learnerContestant?->lrn,
                        'academy_number' => $contestant->learnerContestant?->academy_number,
                    ];
                }
            }

            foreach ($schoolOccurrences as $schoolKey => $associatedSchool) {
                $schools[$schoolKey]['divisions'][$contestant->division->id] = $contestant->division->name;
            }

            foreach (CoachList::parse($contestant->coach) as $coachName) {
                $profile = $coachSchools->get(CoachSchool::key($coachName));
                $addPerson($coaches, $coachName, (string) $profile?->school);
                $coaches[CoachSchool::key($coachName)]['records'][$contestant->id] = $reference;
                $coaches[CoachSchool::key($coachName)]['school'] = $profile?->school;
            }

            $paperName = trim((string) $contestant->school_paper_name);
            if ($paperName !== '') {
                foreach ($schoolOccurrences as $schoolKey => $associatedSchool) {
                    $paperKey = $schoolKey.'|'.strtolower($paperName);
                    $schoolPapers[$paperKey] ??= [
                        'school' => $associatedSchool,
                        'name' => $paperName,
                        'entry_count' => 0,
                    ];
                    $schoolPapers[$paperKey]['entry_count']++;
                }
            }
        }

        foreach (SchoolOfficeOption::query()->orderBy('name')->pluck('name') as $name) {
            $name = trim($name);
            $schools[strtolower($name)] ??= ['name' => $name, 'entry_count' => 0, 'divisions' => []];
        }
        foreach ($coachSchools as $profile) {
            $key = CoachSchool::key($profile->name);
            $coaches[$key] ??= [
                'name' => $profile->name,
                'entry_count' => 0,
                'schools' => $profile->school ? [strtolower($profile->school) => $profile->school] : [],
                'school_counts' => $profile->school ? [strtolower($profile->school) => 0] : [],
                'school' => $profile->school,
            ];
        }
        foreach (RoleTaskOption::query()->orderBy('name')->get() as $option) {
            $roles[$option->normalized_name] ??= [
                'name' => $option->name,
                'entry_count' => 0,
                'schools' => [],
                'school_counts' => [],
            ];
        }
        foreach ($coachSchools as $profile) {
            $name = trim((string) $profile->school);
            if ($name !== '') {
                $schools[strtolower($name)] ??= ['name' => $name, 'entry_count' => 0, 'divisions' => []];
            }
        }

        foreach (AcademyTwg::query()->with('division')->whereNotNull('school_office')->get() as $twg) {
            $name = trim($twg->school_office);
            if ($name === '') {
                continue;
            }
            $key = strtolower($name);
            $schools[$key] ??= ['name' => $name, 'entry_count' => 0, 'divisions' => []];
            $schools[$key]['entry_count']++;
            $schools[$key]['breakdown'][] = ['name' => $twg->name, 'type' => 'Academy TWG', 'event' => $twg->designation];
            if ($twg->division) {
                $schools[$key]['divisions'][$twg->division->id] = $twg->division->name;
            }
        }

        $sortPeople = static function (array $people): array {
            foreach ($people as &$person) {
                $person['school_breakdown'] = [];
                foreach ($person['schools'] as $key => $school) {
                    $person['school_breakdown'][] = ['name' => $school, 'entry_count' => $person['school_counts'][$key]];
                }
                usort($person['school_breakdown'], static fn (array $first, array $second): int => strcasecmp($first['name'], $second['name']));
                unset($person['school_counts']);
                $person['schools'] = array_values($person['schools']);
                sort($person['schools'], SORT_NATURAL | SORT_FLAG_CASE);
            }
            unset($person);
            $people = array_values($people);
            usort($people, static fn (array $first, array $second): int => strcasecmp($first['name'], $second['name']));

            return $people;
        };
        $learners = $sortPeople($learners);
        $coaches = $sortPeople($coaches);
        $roles = $sortPeople($roles);

        foreach ($schools as &$school) {
            $school['divisions'] = array_values($school['divisions'] ?? []);
            $school['breakdown'] ??= [];
            sort($school['divisions'], SORT_NATURAL | SORT_FLAG_CASE);
        }
        unset($school);
        $schools = array_values($schools);
        $schoolPapers = array_values($schoolPapers);
        usort($schools, static fn (array $first, array $second): int => strcasecmp($first['name'], $second['name']));
        usort($schoolPapers, static fn (array $first, array $second): int => strcasecmp($first['school'], $second['school'])
            ?: strcasecmp($first['name'], $second['name']));

        return [
            'schools' => $schools,
            'school_papers' => $schoolPapers,
            'learners' => $learners,
            'coaches' => $coaches,
            'roles' => $roles,
            'role_assignments' => $roleAssignments,
            'teams' => $teams,
        ];
    }
}
