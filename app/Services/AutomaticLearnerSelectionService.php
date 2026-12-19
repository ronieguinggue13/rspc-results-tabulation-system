<?php

namespace App\Services;

use App\Models\Contest;
use App\Models\Contestant;
use App\Models\FinalResult;
use App\Models\TeamMember;
use Illuminate\Database\Eloquent\Collection;

class AutomaticLearnerSelectionService
{
    public function __construct(private readonly BroadcastSpecialAwardsDashboardService $broadcastAwards) {}

    public function forContests(Collection $contests): array
    {
        $automatic = ['contestants' => [], 'team_members' => []];
        $qualifiers = [];

        foreach ($contests as $contest) {
            foreach ($contest->finalResults as $result) {
                if ($result->final_rank != 1) {
                    continue;
                }

                if ($contest->category->type === 'individual') {
                    if ($result->contestant->is_excluded_from_national_qualifiers) {
                        continue;
                    }
                    $automatic['contestants'][$contest->id][$result->contestant_id] = true;
                    $this->recordQualifier($qualifiers, $contest, $result->contestant, $result->contestant, $result, 'Individual contest rank 1');
                } elseif (in_array($contest->category->name, ['Collaborative Desktop Publishing', 'Online Publishing'], true)) {
                    foreach ($result->contestant->teamMembers as $member) {
                        if ($member->is_excluded_from_national_qualifiers) {
                            continue;
                        }
                        $automatic['team_members'][$contest->id][$member->id] = true;
                        $this->recordQualifier($qualifiers, $contest, $result->contestant, $member, $result, 'Team rank 1');
                    }
                }
            }
        }

        foreach ($this->broadcastAwards->dashboard()['contestAwards'] as $contestAward) {
            /** @var Contest $contest */
            $contest = $contestAward['contest'];
            $selectedTitles = match ($contest->category->name) {
                'Radio Script Writing & Broadcasting' => [
                    'Top 5 Anchors and News Presenters' => 5,
                    'Best Technical Director / Best in Technical Application' => 1,
                    'Best Infomercial' => 1,
                ],
                'TV Script Writing & Broadcasting' => [
                    'Top 5 Anchors and Reporters' => 5,
                    'Best Technical Application' => 1,
                    'Best Developmental Communication' => 1,
                ],
                default => [],
            };
            $awards = collect($contestAward['awards'])->keyBy('title');

            foreach ($selectedTitles as $title => $limit) {
                $award = $awards->get($title);
                if (! $award || ! $award['configured']) {
                    continue;
                }

                foreach (array_filter($award['entries'], fn (array $entry): bool => $entry['award_rank'] <= $limit) as $entry) {
                    if ($entry['team_member_id'] !== null) {
                        $member = $contest->contestants->firstWhere('id', $entry['contestant_id'])
                            ?->teamMembers->firstWhere('id', $entry['team_member_id']);
                        $contestant = $contest->contestants->firstWhere('id', $entry['contestant_id']);
                        if ($member && $contestant && ! $member->is_excluded_from_national_qualifiers) {
                            $automatic['team_members'][$contest->id][$entry['team_member_id']] = true;
                            $this->recordQualifier($qualifiers, $contest, $contestant, $member, $contestant->finalResult, $title);
                        }

                        continue;
                    }

                    $team = $contest->contestants->firstWhere('id', $entry['contestant_id']);
                    foreach ($team?->teamMembers ?? [] as $member) {
                        if ($member->is_excluded_from_national_qualifiers) {
                            continue;
                        }
                        $automatic['team_members'][$contest->id][$member->id] = true;
                        if ($team) {
                            $this->recordQualifier($qualifiers, $contest, $team, $member, $team->finalResult, $title);
                        }
                    }
                }
            }
        }

        return [
            ...$automatic,
            'qualifiers' => array_values($qualifiers),
        ];
    }

    public function forContest(Contest $contest): array
    {
        $contest->loadMissing([
            'category',
            'finalResults' => fn ($query) => $query
                ->where('is_disqualified', false)
                ->where('final_rank', '>', 0)
                ->whereHas('contestant', fn ($query) => $query->where('full_name', '!=', 'NO ENTRY'))
                ->with('contestant.teamMembers'),
        ]);

        return $this->forContests(new Collection([$contest]));
    }

    private function recordQualifier(
        array &$qualifiers,
        Contest $contest,
        Contestant $contestant,
        Contestant|TeamMember $learner,
        ?FinalResult $result,
        string $reason
    ): void {
        $type = $learner instanceof TeamMember ? 'member' : 'contestant';
        $key = $contest->id.'|'.$type.'|'.$learner->id;
        $qualifiers[$key] ??= [
            'contest' => $contest,
            'contestant' => $contestant,
            'learner' => $learner,
            'rank' => $result?->final_rank,
            'reasons' => [],
        ];
        if (! in_array($reason, $qualifiers[$key]['reasons'], true)) {
            $qualifiers[$key]['reasons'][] = $reason;
        }
    }
}
