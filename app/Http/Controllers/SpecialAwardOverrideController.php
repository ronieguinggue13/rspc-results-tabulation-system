<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Contest;
use App\Models\SpecialAwardRankOverride;
use App\Models\TeamMember;
use App\Services\BroadcastSpecialAwardsDashboardService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SpecialAwardOverrideController extends Controller
{
    public function rank(Request $request, Contest $contest, BroadcastSpecialAwardsDashboardService $dashboard): RedirectResponse
    {
        $validated = $request->validate([
            'award_title' => ['required', 'string', 'max:255'],
            'candidate' => ['required', 'string', 'regex:/^[tm]:[1-9][0-9]*$/'],
            'rank' => ['present', 'nullable', 'integer', 'min:1', 'max:100000'],
        ]);
        DB::transaction(function () use ($request, $contest, $dashboard, $validated): void {
            $contest = Contest::query()->lockForUpdate()->findOrFail($contest->id);
            $award = collect($dashboard->awardsForContest($contest))->firstWhere('title', $validated['award_title']);
            if (! $award) {
                throw ValidationException::withMessages(['award_title' => 'This award is not available for the contest.']);
            }
            [$type, $id] = explode(':', $validated['candidate'], 2);
            if (($award['scope'] === 'Team') !== ($type === 't')) {
                throw ValidationException::withMessages(['candidate' => 'Choose a candidate matching the award type.']);
            }
            $member = $type === 'm' ? TeamMember::query()->with('contestant.finalResult')->findOrFail((int) $id) : null;
            $entry = $member?->contestant ?? $contest->contestants()->with('finalResult')->findOrFail((int) $id);
            abort_unless($entry->contest_id === $contest->id && $entry->full_name !== 'NO ENTRY' && ! $entry->finalResult?->is_disqualified, 422, 'Only eligible entries in this contest may be selected.');
            $query = $contest->specialAwardRankOverrides()->where('award_title', $validated['award_title'])->where('candidate_key', $validated['candidate']);
            $existing = $query->first();
            $old = $existing?->rank;
            $rank = isset($validated['rank']) ? (int) $validated['rank'] : null;
            if ($rank === null) {
                $query->delete();
            } else {
                $contest->specialAwardRankOverrides()->updateOrCreate(
                    ['award_title' => $validated['award_title'], 'candidate_key' => $validated['candidate']],
                    ['contestant_id' => $entry->id, 'team_member_id' => $member?->id, 'rank' => $rank]
                );
            }
            AuditLog::create([
                'user_id' => $request->user()->id, 'action' => 'updated_special_award_rank',
                'model' => SpecialAwardRankOverride::class, 'model_id' => (string) $entry->id,
                'old' => ['rank' => $old], 'new' => ['rank' => $rank, 'contest_id' => $contest->id, 'award_title' => $validated['award_title'], 'candidate' => $validated['candidate']],
                'ip' => (string) $request->ip(),
            ]);
        });

        return back()->with('status', 'Announced award rank saved. Other ranks are unchanged; republish existing snapshots to update them.');
    }

    public function role(Request $request, Contest $contest): RedirectResponse
    {
        $validated = $request->validate(['team_member_id' => ['required', 'integer'], 'role' => ['required', 'string', 'max:255']]);
        DB::transaction(function () use ($request, $contest, $validated): void {
            $member = TeamMember::query()->with('contestant.finalResult')->lockForUpdate()->findOrFail($validated['team_member_id']);
            abort_unless($member->contestant->contest_id === $contest->id && $member->contestant->full_name !== 'NO ENTRY'
                && ! $member->contestant->finalResult?->is_disqualified, 422, 'Only eligible members in this contest may be selected.');
            $old = $member->role;
            $member->update(['role' => trim($validated['role'])]);
            AuditLog::create([
                'user_id' => $request->user()->id, 'action' => 'updated_special_award_role',
                'model' => TeamMember::class, 'model_id' => (string) $member->id,
                'old' => ['role' => $old], 'new' => ['role' => $member->role], 'ip' => (string) $request->ip(),
            ]);
        });

        return back()->with('status', 'Team roster role updated; award eligibility and automatic qualification may change.');
    }
}
