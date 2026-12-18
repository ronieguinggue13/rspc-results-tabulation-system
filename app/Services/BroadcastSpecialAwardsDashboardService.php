<?php

namespace App\Services;

use App\Models\Contest;
use App\Models\Contestant;
use App\Models\Criterion;
use App\Models\TeamMember;
use App\Support\RoleTaskList;
use App\Support\ScoreComponents;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BroadcastSpecialAwardsDashboardService
{
    private const BROADCAST_LIMIT = 12;

    private const AWARDS = [
        'Radio Script Writing & Broadcasting' => [
            [
                'title' => 'Best Anchor',
                'scope' => 'Individual member',
                'source' => 'criterion',
                'criterion' => 'Anchor',
                'roles' => ['anchor'],
            ],
            [
                'title' => 'Best News Presenter',
                'scope' => 'Individual member',
                'source' => 'criterion',
                'criterion' => 'News Presenter',
                'roles' => ['news presenter', 'presenter'],
            ],
            [
                'title' => 'Best Technical Director / Best in Technical Application',
                'scope' => 'Individual member',
                'source' => 'criterion',
                'criterion' => 'Technical Application',
                'roles' => ['technical', 'tech director', 'technician', 'audio operator', 'sound operator'],
            ],
            [
                'title' => 'Best Script / Best in Scriptwriting',
                'scope' => 'Team',
                'source' => 'criterion',
                'criterion' => 'Script',
            ],
            [
                'title' => 'Best Infomercial',
                'scope' => 'Team',
                'source' => 'criterion',
                'criterion' => 'Infomercial',
            ],
            [
                'title' => 'Best Overall Production',
                'scope' => 'Team',
                'source' => 'group_subtotal',
                'criterion_group' => 'Overall Production',
            ],
        ],
        'TV Script Writing & Broadcasting' => [
            [
                'title' => 'Best Anchor',
                'scope' => 'Individual member',
                'source' => 'criterion',
                'criterion' => 'Anchor',
                'roles' => ['anchor'],
            ],
            [
                'title' => 'Best Reporter',
                'scope' => 'Individual member',
                'source' => 'criterion',
                'criterion' => 'Reporter',
                'roles' => ['reporter'],
            ],
            [
                'title' => 'Best Director',
                'scope' => 'Individual member',
                'source' => 'final_rank',
                'roles' => ['director'],
            ],
            [
                'title' => 'Best Technical Application',
                'scope' => 'Individual member',
                'source' => 'criterion',
                'criterion' => 'Technical Application',
                'roles' => ['technical', 'tech director', 'technician', 'audio operator', 'sound operator'],
            ],
            [
                'title' => 'Best Developmental Communication',
                'scope' => 'Team',
                'source' => 'criterion',
                'criterion' => 'Infomercial/DevCom',
            ],
            [
                'title' => 'Best News Script',
                'scope' => 'Team',
                'source' => 'criterion',
                'criterion' => 'Script',
            ],
            [
                'title' => 'Best Overall Production',
                'scope' => 'Team',
                'source' => 'group_subtotal',
                'criterion_group' => 'Overall Newscast',
            ],
        ],
        'Collaborative Desktop Publishing' => [
            ['title' => 'Best News Page (front page)', 'scope' => 'Team', 'source' => 'criterion', 'criterion' => 'News Page'],
            ['title' => 'Best Editorial / Opinion Page', 'scope' => 'Team', 'source' => 'criterion', 'criterion' => 'Editorial / Opinion Page'],
            ['title' => 'Best Feature Page', 'scope' => 'Team', 'source' => 'criterion', 'criterion' => 'Feature Page'],
            ['title' => 'Best Sports Page', 'scope' => 'Team', 'source' => 'criterion', 'criterion' => 'Sports Page'],
            ['title' => 'Best Layout and Page Design', 'scope' => 'Team', 'source' => 'criterion', 'criterion' => 'Layout and Page Design'],
        ],
        'Online Publishing' => [
            ['title' => 'Best News Page', 'scope' => 'Team', 'source' => 'criterion', 'criterion' => 'News Page'],
            ['title' => 'Best Feature Page', 'scope' => 'Team', 'source' => 'criterion', 'criterion' => 'Feature Page'],
            ['title' => 'Best Editorial / Opinion Page', 'scope' => 'Team', 'source' => 'criterion', 'criterion' => 'Editorial / Opinion Page'],
            ['title' => 'Best Sports Page', 'scope' => 'Team', 'source' => 'criterion', 'criterion' => 'Sports Page'],
            ['title' => 'Best Webpage / Frontpage Design & Layout', 'scope' => 'Team', 'source' => 'criterion', 'criterion' => 'Webpage / Frontpage Design & Layout'],
            ['title' => 'Best Photos / Multimedia', 'scope' => 'Team', 'source' => 'criterion', 'criterion' => 'Photos / Multimedia'],
        ],
    ];

    public function dashboard(): array
    {
        return $this->forCategories(['Radio Script Writing & Broadcasting', 'TV Script Writing & Broadcasting']);
    }

    public function publishing(): array
    {
        return $this->forCategories(['Collaborative Desktop Publishing', 'Online Publishing']);
    }

    private function forCategories(array $names): array
    {
        $contests = Contest::query()
            ->whereHas('category', fn ($query) => $query->whereIn('name', $names))
            ->with([
                'category.criteria',
                'criteria',
                'contestants.division',
                'contestants.phaseCodes',
                'contestants.teamMembers',
                'contestants.finalResult',
                'specialAwardPublications',
            ])
            ->orderBy('category_id')
            ->orderBy('level')
            ->orderBy('language')
            ->get();

        return [
            'contestAwards' => $contests->map(fn (Contest $contest): array => $this->contestAwards($contest))->all(),
        ];
    }

    public function awardsForContest(Contest $contest): array
    {
        $contest->loadMissing(['category.criteria', 'criteria', 'contestants.division', 'contestants.phaseCodes', 'contestants.teamMembers', 'contestants.finalResult']);

        return $this->contestAwards($contest)['awards'];
    }

    private function contestAwards(Contest $contest): array
    {
        $criteria = $contest->criteria->isNotEmpty()
            ? $contest->criteria
            : $contest->category->criteria;
        [$scores, $individualScores] = $this->submittedScores($contest);
        $definitions = self::AWARDS[$contest->category->name] ?? [];
        $awards = [];

        foreach ($definitions as $definition) {
            $awards[] = $this->award($contest, $criteria, $scores, $individualScores, $definition);
        }

        $combinedRoles = match ($contest->category->name) {
            'Radio Script Writing & Broadcasting' => ['Best Anchor' => 'Anchor', 'Best News Presenter' => 'News Presenter'],
            'TV Script Writing & Broadcasting' => ['Best Anchor' => 'Anchor', 'Best Reporter' => 'Reporter'],
            default => [],
        };
        if ($combinedRoles !== []) {
            $awards[] = $this->combinedIndividualAward($awards, $criteria, $combinedRoles);
        }

        return [
            'contest' => $contest,
            'awards' => $awards,
        ];
    }

    private function combinedIndividualAward(array $awards, Collection $criteria, array $roles): array
    {
        $entries = [];
        $missingCriteria = [];

        foreach ($roles as $awardTitle => $criterionName) {
            $criterion = $this->criterionByName($criteria, $criterionName);
            if ($criterion === null || (float) $criterion->max_points <= 0) {
                $missingCriteria[] = $criterionName;

                continue;
            }

            $award = collect($awards)->firstWhere('title', $awardTitle);
            foreach ($award['entries'] as $entry) {
                $entry['metric_value'] = round((float) $entry['metric_value'] * 100 / (float) $criterion->max_points, 10);
                $entry['metric_label'] = 'Score percentage';
                $entries[] = $entry;
            }
        }

        usort($entries, fn (array $first, array $second): int => ((float) $second['metric_value'] <=> (float) $first['metric_value'])
            ?: $this->compareTeamResult($first, $second)
            ?: strcasecmp($first['name'], $second['name'])
        );
        $entries = $missingCriteria === [] ? array_slice($entries, 0, self::BROADCAST_LIMIT) : [];
        foreach ($entries as $index => &$entry) {
            $entry['award_rank'] = $index + 1;
        }
        unset($entry);

        return [
            // The stored title identifies existing publications and automatic selections.
            'title' => 'Top 5 Anchors and '.(in_array('Reporter', $roles, true) ? 'Reporters' : 'News Presenters'),
            'display_title' => 'Top 12 Anchors and '.(in_array('Reporter', $roles, true) ? 'Reporters' : 'News Presenters'),
            'scope' => 'Individual member',
            'metric_label' => 'Score percentage',
            'configured' => $missingCriteria === [],
            'criterion_name' => implode(', ', $missingCriteria) ?: null,
            'entries' => $entries,
        ];
    }

    private function award(Contest $contest, Collection $criteria, array $scores, array $individualScores, array $definition): array
    {
        $source = $definition['source'];
        $awardCriteria = match ($source) {
            'criterion' => $this->criterionByName($criteria, $definition['criterion']),
            'group_subtotal' => $criteria->filter(
                fn (Criterion $criterion): bool => strcasecmp(
                    trim((string) $criterion->group_name),
                    $definition['criterion_group']
                ) === 0
            )->values(),
            default => collect(),
        };
        $configured = $source === 'final_rank'
            || ($source === 'criterion' && $awardCriteria instanceof Criterion)
            || ($source === 'group_subtotal' && $awardCriteria->isNotEmpty());
        $entries = [];

        if ($configured) {
            foreach ($contest->contestants as $contestant) {
                if ($contestant->full_name === 'NO ENTRY' || $contestant->finalResult?->is_disqualified) {
                    continue;
                }

                if ($source === 'final_rank') {
                    $result = $contestant->finalResult;
                    if ($result === null || $result->final_rank === null) {
                        continue;
                    }

                    foreach ($contestant->teamMembers as $member) {
                        if (! RoleTaskList::matchesAny($member->role, $definition['roles'])) {
                            continue;
                        }
                        $entries[] = $this->entry($contestant, $member, null, (int) $result->final_rank, 'Final team rank');
                    }

                    continue;
                }

                $breakdown = $source === 'group_subtotal'
                    ? $this->groupSubtotal($scores, $contestant->id, $awardCriteria)
                    : null;
                $score = $source === 'criterion'
                    ? $this->scoreFor($scores, $contestant->id, $awardCriteria->id)
                    : ($breakdown['subtotal'] ?? null);

                if ($score === null) {
                    continue;
                }

                if (isset($definition['roles'])) {
                    $componentLabels = $source === 'criterion'
                        ? ScoreComponents::labels($contest, $awardCriteria)
                        : [];
                    if ($componentLabels !== []) {
                        foreach ($componentLabels as $index => $label) {
                            $members = $contestant->teamMembers->filter(
                                fn (TeamMember $member): bool => RoleTaskList::contains($member->role, $label)
                            );
                            $individualScore = $individualScores[$contestant->id][$awardCriteria->id][$index + 1] ?? null;
                            if ($members->count() === 1 && $individualScore !== null) {
                                $entries[] = $this->entry($contestant, $members->first(), $individualScore, null, 'Individual average');
                            }
                        }

                        continue;
                    }

                    foreach ($contestant->teamMembers as $member) {
                        if (RoleTaskList::matchesAny($member->role, $definition['roles'])) {
                            $entries[] = $this->entry($contestant, $member, $score, null, 'Average score');
                        }
                    }
                } else {
                    $entry = $this->entry(
                        $contestant,
                        null,
                        $score,
                        null,
                        $source === 'group_subtotal' ? 'Subtotal' : 'Average score'
                    );
                    if ($breakdown !== null) {
                        $entry['breakdown'] = $breakdown['criteria'];
                    }
                    $entries[] = $entry;
                }
            }
        }

        usort($entries, function (array $first, array $second) use ($source): int {
            if ($source === 'final_rank') {
                return ($first['metric_value'] <=> $second['metric_value'])
                    ?: $this->compareTeamResult($first, $second)
                    ?: strcasecmp($first['name'], $second['name']);
            }

            return ((float) $second['metric_value'] <=> (float) $first['metric_value'])
                ?: $this->compareTeamResult($first, $second)
                ?: strcasecmp($first['name'], $second['name']);
        });

        $limit = in_array($contest->category->name, ['Radio Script Writing & Broadcasting', 'TV Script Writing & Broadcasting'], true)
            ? self::BROADCAST_LIMIT
            : 5;
        $entries = array_slice($entries, 0, $limit);
        foreach ($entries as $index => &$entry) {
            $entry['award_rank'] = $index + 1;
        }
        unset($entry);

        return [
            'title' => $definition['title'],
            'scope' => $definition['scope'],
            'metric_label' => $source === 'final_rank'
                ? 'Final team rank'
                : ($source === 'group_subtotal' ? 'Subtotal' : 'Average score'),
            'configured' => $configured,
            'criterion_name' => $definition['criterion'] ?? null,
            'entries' => $entries,
        ];
    }

    private function submittedScores(Contest $contest): array
    {
        $rows = DB::table('scores as scores')
            ->join('judge_score_sheets as sheets', function (JoinClause $join): void {
                $join->on('sheets.contest_id', '=', 'scores.contest_id')
                    ->on('sheets.judge_id', '=', 'scores.judge_id')
                    ->on('sheets.phase_key', '=', 'scores.phase_key')
                    ->whereNull('sheets.phase')
                    ->where('sheets.status', 'submitted');
            })
            ->join('contest_judge as assignments', function (JoinClause $join): void {
                $join->on('assignments.contest_id', '=', 'sheets.contest_id')
                    ->on('assignments.judge_id', '=', 'sheets.judge_id')
                    ->on('assignments.phase_key', '=', 'sheets.phase_key');
            })
            ->where('scores.contest_id', $contest->id)
            ->whereNull('scores.phase')
            ->select('scores.contestant_id', 'scores.criterion_id')
            ->selectRaw('AVG(scores.raw_score) as average_score, COUNT(*) as judge_count')
            ->groupBy('scores.contestant_id', 'scores.criterion_id')
            ->get();

        $scores = [];
        $judgeCounts = [];
        foreach ($rows as $row) {
            $scores[$row->contestant_id][$row->criterion_id] = (float) $row->average_score;
            $judgeCounts[$row->contestant_id][$row->criterion_id] = (int) $row->judge_count;
        }

        $components = DB::table('judge_score_components as components')
            ->join('judge_score_sheets as sheets', 'sheets.id', '=', 'components.judge_score_sheet_id')
            ->join('contest_judge as assignments', function (JoinClause $join): void {
                $join->on('assignments.contest_id', '=', 'sheets.contest_id')
                    ->on('assignments.judge_id', '=', 'sheets.judge_id')
                    ->on('assignments.phase_key', '=', 'sheets.phase_key');
            })
            ->join('scores as scores', function (JoinClause $join): void {
                $join->on('scores.contest_id', '=', 'sheets.contest_id')
                    ->on('scores.judge_id', '=', 'sheets.judge_id')
                    ->on('scores.phase_key', '=', 'sheets.phase_key')
                    ->on('scores.contestant_id', '=', 'components.contestant_id')
                    ->on('scores.criterion_id', '=', 'components.criterion_id');
            })
            ->where('sheets.contest_id', $contest->id)
            ->whereNull('sheets.phase')
            ->where('sheets.status', 'submitted')
            ->whereNotNull('components.raw_score')
            ->select('components.contestant_id', 'components.criterion_id', 'components.position')
            ->selectRaw('AVG(components.raw_score) as average_score, COUNT(*) as judge_count')
            ->groupBy('components.contestant_id', 'components.criterion_id', 'components.position')
            ->get();

        $individualScores = [];
        foreach ($components as $component) {
            if ((int) $component->judge_count === ($judgeCounts[$component->contestant_id][$component->criterion_id] ?? 0)) {
                $individualScores[$component->contestant_id][$component->criterion_id][$component->position] = (float) $component->average_score;
            }
        }

        return [$scores, $individualScores];
    }

    private function criterionByName(Collection $criteria, string $name): ?Criterion
    {
        return $criteria->first(
            fn (Criterion $criterion): bool => strcasecmp(trim($criterion->name), $name) === 0
        );
    }

    private function scoreFor(array $scores, int $contestantId, int $criterionId): ?float
    {
        return $scores[$contestantId][$criterionId] ?? null;
    }

    private function groupSubtotal(array $scores, int $contestantId, Collection $criteria): ?array
    {
        $subtotal = 0.0;
        $breakdown = [];
        foreach ($criteria as $criterion) {
            $average = $this->scoreFor($scores, $contestantId, $criterion->id);
            if ($average === null) {
                return null;
            }

            $subtotal += $average;
            $breakdown[] = ['criterion' => $criterion->name, 'average' => $average];
        }

        return ['subtotal' => round($subtotal, 2), 'criteria' => $breakdown];
    }

    private function entry(
        Contestant $contestant,
        ?TeamMember $member,
        ?float $score,
        ?int $teamRank,
        string $metricLabel
    ): array {
        $result = $contestant->finalResult;
        $teamSchools = $contestant->teamMembers
            ->map(fn (TeamMember $teamMember): string => trim((string) ($teamMember->school ?: $contestant->school)))
            ->filter(fn (string $school): bool => $school !== '')
            ->unique(fn (string $school): string => mb_strtolower($school))
            ->values()
            ->all();

        return [
            'contestant_id' => $contestant->id,
            'team_member_id' => $member?->id,
            'blind_code' => $contestant->phaseCodes->firstWhere('phase', 1)?->code ?? $contestant->pen_name,
            'name' => $member?->name ?? $contestant->full_name,
            'team_name' => $contestant->full_name,
            'role' => $member?->role,
            'school' => $member?->school ?: $contestant->school,
            'team_schools' => $teamSchools,
            'division' => $contestant->division?->code ?? '—',
            'metric_label' => $metricLabel,
            'metric_value' => $teamRank ?? $score,
            'team_rank' => $teamRank ?? $result?->final_rank,
            'rank_sum' => $result?->rank_sum,
        ];
    }

    private function compareTeamResult(array $first, array $second): int
    {
        $firstRank = $first['team_rank'] ?? PHP_INT_MAX;
        $secondRank = $second['team_rank'] ?? PHP_INT_MAX;

        return ($firstRank <=> $secondRank)
            ?: (($first['rank_sum'] ?? PHP_INT_MAX) <=> ($second['rank_sum'] ?? PHP_INT_MAX));
    }
}
