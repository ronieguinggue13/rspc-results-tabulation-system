<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\AcademyLearnerFlag;
use App\Models\Contest;
use App\Models\Contestant;
use App\Models\TeamMember;
use App\Services\AutomaticLearnerSelectionService;
use App\Services\CliniquingLearnersService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class AcademyCliniquingController extends Controller
{
    public function index(Request $request, CliniquingLearnersService $cliniquing, AutomaticLearnerSelectionService $automatic): View
    {
        $validated = $request->validate(['contest_id' => ['nullable', 'integer', 'exists:contests,id']]);
        $contests = $cliniquing->rankedContests()
            ->filter(fn (Contest $contest): bool => in_array($contest->category->type, ['individual', 'group'], true));
        $contest = isset($validated['contest_id']) ? $contests->firstWhere('id', (int) $validated['contest_id']) : null;
        if (isset($validated['contest_id'])) {
            abort_unless($contest, 404);
        }

        return view('academy.cliniquing.index', [
            'contests' => $contests,
            'contest' => $contest,
            'automaticSelections' => $contest ? $automatic->forContest($contest) : null,
            'learnerFlags' => $contest ? AcademyLearnerFlag::query()->get()->keyBy('participant_key') : collect(),
        ]);
    }

    public function update(Request $request, Contest $contest, Contestant $contestant, ?TeamMember $teamMember = null): RedirectResponse|Response
    {
        abort_unless($contestant->contest_id === $contest->id, 404);
        abort_unless(
            ($contest->category->type === 'individual' && $teamMember === null)
            || ($contest->category->type === 'group' && $teamMember !== null && $teamMember->contestant_id === $contestant->id),
            404
        );
        abort_unless($contestant->full_name !== 'NO ENTRY' && $contestant->finalResult()
            ->where('is_disqualified', false)->where('final_rank', '>', 0)->exists(), 422);
        $validated = $request->validate(['is_in_enhancement_cliniquing' => ['required', 'boolean']]);
        $learner = $teamMember ?? $contestant;
        abort_if($learner->is_excluded_from_national_qualifiers, 422, 'Restore this learner on the national qualifier list before changing their selections.');

        DB::transaction(function () use ($request, $learner, $validated): void {
            $old = $learner->only('is_in_enhancement_cliniquing');
            $learner->update($validated);
            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'updated_winner_selections',
                'model' => $learner::class,
                'model_id' => $learner->id,
                'old' => $old,
                'new' => $learner->only('is_in_enhancement_cliniquing'),
                'ip' => (string) $request->ip(),
            ]);
        });

        return $request->header('X-Batch-Checkbox-Save') === '1'
            ? response()->noContent()
            : back()->with('status', 'Cliniquing selection saved.');
    }
}
