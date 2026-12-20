<?php

namespace App\Http\Controllers;

use App\Models\AcademyLearnerFlag;
use App\Models\AuditLog;
use App\Models\Contestant;
use App\Models\TeamMember;
use App\Services\AcademyAttendanceService;
use App\Services\AutomaticLearnerSelectionService;
use App\Services\CliniquingLearnersService;
use App\Support\CoachList;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class AcademyLearnerFlagController extends Controller
{
    public function update(Request $request, CliniquingLearnersService $cliniquing, AutomaticLearnerSelectionService $automatic, AcademyAttendanceService $attendance): RedirectResponse|Response
    {
        $validated = $request->validate([
            'participant_key' => ['required', 'string', 'max:255'],
            'is_nspc_placer' => ['required', 'boolean'],
            'is_multi_year_nspc_placer' => ['sometimes', 'required', 'boolean'],
            'is_academy_alumnus' => ['required', 'boolean'],
        ]);
        $included = $attendance->rows($cliniquing->learners($automatic), collect())->contains(
            fn (array $row): bool => $row['participant_key'] === $validated['participant_key']
                && in_array($row['participant_type'], ['learner', 'coach'], true)
        );
        abort_unless($included, 404);

        return $this->saveFlags($request, $validated['participant_key'], $validated);
    }

    public function updateCard(Request $request, AcademyAttendanceService $attendance): RedirectResponse|Response
    {
        $validated = $request->validate([
            'contestant_id' => ['required', 'integer', 'exists:contestants,id'],
            'participant_type' => ['required', 'in:learner,coach'],
            'team_member_id' => ['nullable', 'integer'],
            'coach_name' => ['nullable', 'string', 'max:255'],
            'is_nspc_placer' => ['required', 'boolean'],
            'is_multi_year_nspc_placer' => ['required', 'boolean'],
            'is_academy_alumnus' => ['required', 'boolean'],
        ]);
        $entry = Contestant::query()->with('contest.category')->findOrFail($validated['contestant_id']);
        abort_if($entry->full_name === 'NO ENTRY', 404);
        if ($validated['participant_type'] === 'coach') {
            abort_unless(isset($validated['coach_name']) && in_array($validated['coach_name'], CoachList::parse($entry->coach), true), 404);
            $key = $attendance->coachKey($entry->division_id, $entry->school, $validated['coach_name']);
        } elseif ($entry->contest->category->type === 'group') {
            $member = TeamMember::query()->where('contestant_id', $entry->id)->findOrFail($validated['team_member_id'] ?? null);
            $key = AcademyAttendanceService::learnerKey($member);
        } else {
            abort_unless($entry->contest->category->type === 'individual' && empty($validated['team_member_id']), 404);
            $key = AcademyAttendanceService::learnerKey($entry);
        }

        return $this->saveFlags($request, $key, $validated);
    }

    private function saveFlags(Request $request, string $key, array $validated): RedirectResponse|Response
    {
        DB::transaction(function () use ($validated, $request, $key): void {
            $flag = AcademyLearnerFlag::query()->firstOrNew(['participant_key' => $key]);
            $fields = ['is_nspc_placer', 'is_multi_year_nspc_placer', 'is_academy_alumnus'];
            $old = $flag->exists ? $flag->only($fields) : null;
            $flag->fill(collect($validated)->only($fields)->all())->save();
            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'updated_academy_learner_flags',
                'model' => AcademyLearnerFlag::class,
                'model_id' => $flag->id,
                'old' => $old,
                'new' => $flag->only($fields),
                'ip' => (string) $request->ip(),
            ]);
        });

        return $request->header('X-Batch-Checkbox-Save') === '1'
            ? response()->noContent()
            : back()->with('status', 'Participant history saved.');
    }
}
