<?php

namespace App\Services;

use App\Models\Contest;
use App\Models\TeamMember;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

class CliniquingLearnersService
{
    public function learners(AutomaticLearnerSelectionService $automaticSelections): Collection
    {
        $contests = $this->rankedContests();
        $automatic = $automaticSelections->forContests($contests);
        $learners = collect();

        foreach ($contests as $contest) {
            foreach ($contest->finalResults as $result) {
                $entry = $result->contestant;
                if ($contest->category->type === 'individual'
                    && ! $entry->is_excluded_from_national_qualifiers
                    && ($entry->is_in_enhancement_cliniquing || isset($automatic['contestants'][$contest->id][$entry->id]))) {
                    $learners->put('contestant-'.$entry->id, [
                        'contest' => $contest, 'result' => $result, 'entry' => $entry, 'learner' => $entry,
                        'is_national_qualifier' => $entry->is_national_qualifier || isset($automatic['contestants'][$contest->id][$entry->id]),
                    ]);
                } elseif ($contest->category->type === 'group') {
                    foreach ($entry->teamMembers as $member) {
                        if ($member->is_excluded_from_national_qualifiers) {
                            continue;
                        }
                        $isAutomatic = isset($automatic['team_members'][$contest->id][$member->id]);
                        if (! $member->is_in_enhancement_cliniquing && ! $isAutomatic) {
                            continue;
                        }
                        $learners->put('member-'.$member->id, [
                            'contest' => $contest, 'result' => $result, 'entry' => $entry, 'learner' => $member,
                            'is_national_qualifier' => $member->is_national_qualifier || $isAutomatic,
                        ]);
                    }
                }
            }
        }

        foreach ($automatic['qualifiers'] as $qualifier) {
            $learner = $qualifier['learner'];
            $key = ($learner instanceof TeamMember ? 'member-' : 'contestant-').$learner->id;
            if ($learners->has($key)) {
                continue;
            }
            $entry = $qualifier['contestant'];
            $entry->loadMissing(['division', 'finalResult', 'coachIdentities']);
            $learner->loadMissing('learnerContestant');
            $learners->put($key, [
                'contest' => $qualifier['contest'], 'result' => $entry->finalResult, 'entry' => $entry,
                'learner' => $learner, 'is_national_qualifier' => true,
            ]);
        }

        return $learners->values();
    }

    public function rankedContests(): EloquentCollection
    {
        return Contest::query()
            ->with([
                'category',
                'finalResults' => fn ($query) => $query
                    ->where('is_disqualified', false)
                    ->where('final_rank', '>', 0)
                    ->whereHas('contestant', fn ($query) => $query->where('full_name', '!=', 'NO ENTRY'))
                    ->orderBy('final_rank')->orderBy('id'),
                'finalResults.contestant.division',
                'finalResults.contestant.learnerContestant',
                'finalResults.contestant.coachIdentities',
                'finalResults.contestant.announcedRankOverride',
                'finalResults.contestant.teamMembers.learnerContestant',
            ])
            ->orderBy('category_id')->orderBy('level')->orderBy('language')->orderBy('id')
            ->get();
    }
}
