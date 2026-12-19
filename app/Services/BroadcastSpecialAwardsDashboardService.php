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
    public const BROADCAST_CATEGORIES = ['Radio Script Writing & Broadcasting', 'TV Script Writing & Broadcasting'];

    public const PUBLISHING_CATEGORIES = ['Collaborative Desktop Publishing', 'Online Publishing'];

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
                'criterion_groups' => ['Overall Production', 'Delivery'],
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
                'criterion_groups' => ['Overall Newscast', 'Broadcast Presentation'],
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

    public function dashboard(array $filters = []): array
    {
        return $this->forCategories(self::BROADCAST_CATEGORIES, $filters);
    }

    public function publishing(array $filters = []): array
    {
        return $this->forCategories(self::PUBLISHING_CATEGORIES, $filters);
    }

    private function forCategories(array $names, array $filters): array
    {
        $contests = Contest::query()
            ->whereHas('category', fn ($query) => $query->whereIn('name', $names))
            ->when($filters['contest_id'] ?? null, fn ($query, $id) => $query->where('id', $id))
            ->when($filters['level'] ?? null, fn ($query, $level) => $query->where('level', $level))
            ->when($filters['language'] ?? null, fn ($query, $language) => $query->where('language', $language))
            ->with([
                'category.criteria',
                'criteria',
                'contestants.division',
                'contestants.phaseCodes',
                'contestants.teamMembers',
                'contestants.finalResult',
                'specialAwardPublications',
                'specialAwardRankOverrides',
            ])
            ->orderBy('category_id')
            ->orderBy('level')
            ->orderBy('language')
            ->get();

        return [
            'contestAwards' => $contests->map(function (Contest $contest) use ($filters): array {
                $contestAward = $this->contestAwards($contest);
                if ($filters['division_id'] ?? null) {
                    foreach ($contestAward['awards'] as &$award) {
                        $award['has_entries'] = $award['entries'] !== [];
                        $award['entries'] = array_values(array_filter(
                            $award['entries'],
                            fn (array $entry): bool => $entry['division_id'] === (int) $filters['division_id']
                        ));
                    }
                    unset($award);
                }

                return $contestAward;
            })->all(),
        ];
    }

    public function awardsForContest(Contest $contest): array
    {
        $contest->loadMissing(['category.criteria', 'criteria', 'contestants.division', 'contestants.phaseCodes', 'contestants.teamMembers', 'contestants.finalResult', 'specialAwardRankOverrides']);

        return $this->contestAwards($contest)['awards'];
    }

    private function contestAwards(Contest $contest): array
    {
        $criteria = $contest->criteria->isNotEmpty()
            ? $contest->criteria
            : $contest->category->criteria;
        [$scores, $individualScores, $judges, $missingJudges] = $this->submittedScores($contest);
        $definitions = self::AWARDS[$contest->category->name] ?? [];
        $awards = [];

        foreach ($definitions as $definition) {
            $awards[] = $this->award($contest, $criteria, $scores, $individualScores, $judges, $missingJudges, $definition);
        }

        $combinedRoles = match ($contest->category->name) {
            'Radio Script Writing & Broadcasting' => ['Best Anchor' => 'Anchor', 'Best News Presenter' => 'News Presenter'],
            'TV Script Writing & Broadcasting' => ['Best Anchor' => 'Anchor', 'Best Reporter' => 'Reporter'],
            default => [],
        };
        if ($combinedRoles !== []) {
            $awards[] = $this->combinedIndividualAward($awards, $criteria, $combinedRoles, $judges);
        }

        $limit = $combinedRoles !== [] ? self::BROADCAST_LIMIT : 5;
        foreach ($awards as &$award) {
            $this->applyAnnouncedRanks($contest, $award);
            $award['entries'] = array_values(array_filter(
                $award['entries'],
                fn (array $entry): bool => $entry['award_rank'] <= $limit
            ));
        }
        unset($award);

        return [
            'contest' => $contest,
            'awards' => $awards,
        ];
    }

    private function applyAnnouncedRanks(Contest $contest, array &$award): void
    {
        foreach ($award['entries'] as &$entry) {
            $entry['calculated_award_rank'] = $entry['award_rank'];
        }
        unset($entry);

        foreach ($contest->specialAwardRankOverrides->where('award_title', $award['title']) as $override) {
            $contestant = $contest->contestants->firstWhere('id', $override->contestant_id);
            if (! $contestant || $contestant->full_name === 'NO ENTRY' || $contestant->finalResult?->is_disqualified) {
                continue;
            }
            $member = $override->team_member_id === null ? null : $contestant->teamMembers->firstWhere('id', $override->team_member_id);
            if (($award['scope'] === 'Team' && $override->team_member_id !== null)
                || ($award['scope'] !== 'Team' && ! $member)) {
                continue;
            }
            $index = null;
            foreach ($award['entries'] as $key => $entry) {
                if ($entry['contestant_id'] === $contestant->id && $entry['team_member_id'] === $member?->id) {
                    $index = $key;
                    break;
                }
            }
            if ($index === null) {
                $entry = $this->entry($contestant, $member, null, null, $award['metric_label']);
                $entry['calculated_award_rank'] = null;
                $award['entries'][] = $entry;
                $index = array_key_last($award['entries']);
            }
            $award['entries'][$index]['award_rank'] = $override->rank;
            $award['entries'][$index]['announced_override'] = true;
            $award['configured'] = true;
        }

        usort($award['entries'], fn (array $a, array $b): int => ($a['award_rank'] <=> $b['award_rank']) ?: strcasecmp($a['name'], $b['name']));
    }

    private function combinedIndividualAward(array $awards, Collection $criteria, array $roles, array $judges): array
    {
        $entries = [];
        $missingCriteria = [];
        $provisional = false;

        foreach ($roles as $awardTitle => $criterionName) {
            $criterion = $this->criterionByName($criteria, $criterionName);
            if ($criterion === null || (float) $criterion->max_points <= 0) {
                $missingCriteria[] = $criterionName;

                continue;
            }

            $award = collect($awards)->firstWhere('title', $awardTitle);
            $provisional = $provisional || $award['provisional'];
            foreach ($award['entries'] as $entry) {
                $entry['judge_scores'] = array_map(
                    fn (float $score): float => round($score * 100 / (float) $criterion->max_points, 10),
                    $entry['judge_scores']
                );
                $entries[] = $entry;
            }
        }

        $entries = $missingCriteria === [] ? $this->rankEntries($entries, $judges) : [];

        return [
            // The stored title identifies existing publications and automatic selections.
            'title' => 'Top 5 Anchors and '.(in_array('Reporter', $roles, true) ? 'Reporters' : 'News Presenters'),
            'display_title' => 'Top 12 Anchors and '.(in_array('Reporter', $roles, true) ? 'Reporters' : 'News Presenters'),
            'scope' => 'Individual member',
            'metric_label' => 'Rank sum',
            'configured' => $missingCriteria === [],
            'criterion_name' => implode(', ', $missingCriteria) ?: null,
            'provisional' => $provisional,
            'entries' => $entries,
        ];
    }

    private function award(Contest $contest, Collection $criteria, array $scores, array $individualScores, array $judges, bool $missingJudges, array $definition): array
    {
        $source = $definition['source'];
        $awardCriteria = match ($source) {
            'criterion' => $this->criterionByName($criteria, $definition['criterion']),
            'group_subtotal' => $criteria->filter(
                fn (Criterion $criterion): bool => in_array(
                    mb_strtolower(trim((string) $criterion->group_name)),
                    array_map('mb_strtolower', $definition['criterion_groups']),
                    true
                )
            )->values(),
            default => collect(),
        };
        $configured = $source === 'final_rank'
            || ($source === 'criterion' && $awardCriteria instanceof Criterion)
            || ($source === 'group_subtotal' && $awardCriteria->contains(
                fn (Criterion $criterion): bool => strcasecmp(trim((string) $criterion->group_name), $definition['criterion_groups'][0]) === 0
            ));
        $entries = [];
        $provisional = $missingJudges;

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

                if (isset($definition['roles'])) {
                    $componentLabels = $source === 'criterion'
                        ? ScoreComponents::labels($contest, $awardCriteria)
                        : [];
                    if ($componentLabels !== []) {
                        foreach ($componentLabels as $index => $label) {
                            $members = $contestant->teamMembers->filter(
                                fn (TeamMember $member): bool => RoleTaskList::contains($member->role, $label)
                            );
                            if ($members->count() === 1) {
                                $judgeScores = [];
                                foreach ($judges as $judgeId => $judgeName) {
                                    if (isset($scores[$judgeId][$contestant->id][$awardCriteria->id], $individualScores[$judgeId][$contestant->id][$awardCriteria->id][$index + 1])) {
                                        $judgeScores[$judgeId] = $individualScores[$judgeId][$contestant->id][$awardCriteria->id][$index + 1];
                                    }
                                }
                                if ($judges !== [] && count($judgeScores) === count($judges)) {
                                    $entry = $this->entry($contestant, $members->first(), null, null, 'Rank sum');
                                    $entry['judge_scores'] = $judgeScores;
                                    $entries[] = $entry;
                                } else {
                                    $provisional = true;
                                }
                            } elseif ($members->count() > 1) {
                                $provisional = true;
                            }
                        }

                        continue;
                    }

                    foreach ($contestant->teamMembers as $member) {
                        if (RoleTaskList::matchesAny($member->role, $definition['roles'])) {
                            $judgeScores = [];
                            foreach ($judges as $judgeId => $judgeName) {
                                if (isset($scores[$judgeId][$contestant->id][$awardCriteria->id])) {
                                    $judgeScores[$judgeId] = $scores[$judgeId][$contestant->id][$awardCriteria->id];
                                }
                            }
                            if ($judges !== [] && count($judgeScores) === count($judges)) {
                                $entry = $this->entry($contestant, $member, null, null, 'Rank sum');
                                $entry['judge_scores'] = $judgeScores;
                                $entries[] = $entry;
                            } else {
                                $provisional = true;
                            }
                        }
                    }
                } else {
                    $judgeScores = [];
                    $breakdown = [];
                    foreach ($judges as $judgeId => $judgeName) {
                        if ($source === 'group_subtotal') {
                            $subtotal = $this->groupSubtotal($scores[$judgeId][$contestant->id] ?? [], $awardCriteria);
                            if ($subtotal !== null) {
                                $judgeScores[$judgeId] = $subtotal['subtotal'];
                                $breakdown[$judgeId] = ['judge' => $judgeName, ...$subtotal];
                            }
                        } elseif (isset($scores[$judgeId][$contestant->id][$awardCriteria->id])) {
                            $judgeScores[$judgeId] = $scores[$judgeId][$contestant->id][$awardCriteria->id];
                        }
                    }
                    if ($judges !== [] && count($judgeScores) === count($judges)) {
                        $entry = $this->entry($contestant, null, null, null, 'Rank sum');
                        $entry['judge_scores'] = $judgeScores;
                        if ($source === 'group_subtotal') {
                            $entry['breakdown'] = $breakdown;
                        }
                        $entries[] = $entry;
                    } else {
                        $provisional = true;
                    }
                }
            }
        }

        if ($source === 'final_rank') {
            usort($entries, fn (array $a, array $b): int => ($a['metric_value'] <=> $b['metric_value']) ?: strcasecmp($a['name'], $b['name']));
            foreach ($entries as &$entry) {
                $entry['award_rank'] = $entry['metric_value'];
            }
            unset($entry);
            $provisional = false;
        } else {
            $entries = $this->rankEntries($entries, $judges);
        }

        return [
            'title' => $definition['title'],
            'scope' => $definition['scope'],
            'metric_label' => $source === 'final_rank'
                ? 'Final team rank'
                : 'Rank sum',
            'configured' => $configured,
            'criterion_name' => $definition['criterion'] ?? null,
            'provisional' => $provisional,
            'entries' => $entries,
        ];
    }

    private function submittedScores(Contest $contest): array
    {
        $assignments = DB::table('contest_judge as assignments')
            ->join('judges', 'judges.id', '=', 'assignments.judge_id')
            ->leftJoin('judge_score_sheets as sheets', function (JoinClause $join): void {
                $join->on('sheets.contest_id', '=', 'assignments.contest_id')
                    ->on('sheets.judge_id', '=', 'assignments.judge_id')
                    ->on('sheets.phase_key', '=', 'assignments.phase_key');
            })
            ->where('assignments.contest_id', $contest->id)
            ->where('assignments.phase_key', 0)
            ->select('judges.id', 'judges.name', 'sheets.status')
            ->get();
        $judges = $assignments->where('status', 'submitted')->pluck('name', 'id')->all();
        $missingJudges = $assignments->isEmpty() || count($judges) !== $assignments->count();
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
            ->select('scores.judge_id', 'scores.contestant_id', 'scores.criterion_id', 'scores.raw_score')
            ->get();

        $scores = [];
        foreach ($rows as $row) {
            $scores[$row->judge_id][$row->contestant_id][$row->criterion_id] = (float) $row->raw_score;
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
            ->select('sheets.judge_id', 'components.contestant_id', 'components.criterion_id', 'components.position', 'components.raw_score')
            ->get();

        $individualScores = [];
        foreach ($components as $component) {
            $individualScores[$component->judge_id][$component->contestant_id][$component->criterion_id][$component->position] = (float) $component->raw_score;
        }

        return [$scores, $individualScores, $judges, $missingJudges];
    }

    private function criterionByName(Collection $criteria, string $name): ?Criterion
    {
        return $criteria->first(
            fn (Criterion $criterion): bool => strcasecmp(trim($criterion->name), $name) === 0
        );
    }

    private function groupSubtotal(array $scores, Collection $criteria): ?array
    {
        $subtotal = 0.0;
        $breakdown = [];
        foreach ($criteria as $criterion) {
            $score = $scores[$criterion->id] ?? null;
            if ($score === null) {
                return null;
            }

            $subtotal += $score;
            $breakdown[] = ['criterion' => $criterion->name, 'score' => $score];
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
            'division_id' => $contestant->division_id,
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

    private function rankEntries(array $entries, array $judges): array
    {
        if ($entries === []) {
            return [];
        }

        foreach ($entries as &$entry) {
            $entry['metric_value'] = 0;
            $entry['judge_ranks'] = [];
        }
        unset($entry);

        foreach (array_keys($judges) as $judgeId) {
            $values = array_column($entries, 'judge_scores');
            $judgeScores = array_column($values, $judgeId);
            rsort($judgeScores, SORT_NUMERIC);
            foreach ($entries as &$entry) {
                $score = $entry['judge_scores'][$judgeId];
                $rank = 1 + count(array_filter($judgeScores, fn (float $other): bool => $other > $score));
                $entry['judge_ranks'][$judgeId] = $rank;
                $entry['metric_value'] = ($entry['metric_value'] ?? 0) + $rank;
                if (isset($entry['breakdown'][$judgeId])) {
                    $entry['breakdown'][$judgeId]['rank'] = $rank;
                }
            }
            unset($entry);
        }

        usort($entries, fn (array $a, array $b): int => ($a['metric_value'] <=> $b['metric_value']) ?: strcasecmp($a['name'], $b['name']));
        foreach ($entries as &$entry) {
            $entry['award_rank'] = 1 + count(array_filter($entries, fn (array $other): bool => $other['metric_value'] < $entry['metric_value']));
        }
        unset($entry);

        return $entries;
    }
}
