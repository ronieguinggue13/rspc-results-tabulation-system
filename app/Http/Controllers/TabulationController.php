<?php

namespace App\Http\Controllers;

use App\Http\Requests\ChangeContestStatusRequest;
use App\Jobs\RecomputeContestTabulation;
use App\Models\AuditLog;
use App\Models\Contest;
use App\Models\Contestant;
use App\Models\ContestCategory;
use App\Models\JudgeScoreSheet;
use App\Models\StandingPublication;
use App\Models\TeamMember;
use App\Services\AutomaticLearnerSelectionService;
use App\Services\ContestStatusService;
use App\Services\EventWideJudgeAssignmentService;
use App\Services\ScoreSheetEncoderService;
use App\Services\Tabulation\ContestTabulationService;
use App\Services\Tabulation\PhaseResultsComparisonService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TabulationController extends Controller
{
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'contest_type' => ['nullable', Rule::in(array_keys(ContestCategory::majorContestGroups()))],
            'level' => ['nullable', 'string', 'max:255'],
            'medium' => ['nullable', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:255'],
        ]);
        $contestType = $validated['contest_type'] ?? '';
        $level = $validated['level'] ?? '';
        $medium = $validated['medium'] ?? '';
        $code = trim($validated['code'] ?? '');
        $levels = Contest::query()->whereNotNull('level')->distinct()->orderBy('level')->pluck('level');
        $media = Contest::query()->whereNotNull('language')->distinct()->orderBy('language')->pluck('language');
        $contests = Contest::query()
            ->withCount('contestants')
            ->with(['category'])
            ->filterLevelMediumCode($level, $medium, $code)
            ->when($contestType !== '', fn ($query) => $query->whereHas(
                'category',
                fn ($category) => $category->where('type', $contestType)
            ))
            ->orderBy('level')
            ->orderBy('category_id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.tabulation.index', compact('contests', 'contestType', 'level', 'medium', 'code', 'levels', 'media'));
    }

    public function show(
        Contest $contest,
        ScoreSheetEncoderService $encoders,
        PhaseResultsComparisonService $comparison,
        AutomaticLearnerSelectionService $automaticSelections
    ): View {
        $criteria = $contest->criteria()->orderBy('sort')->get();

        if ($criteria->isEmpty()) {
            $criteria = $contest->category->criteria()->orderBy('sort')->get();
        }

        $contestants = $contest->contestants()
            ->with(['division', 'phaseCodes', 'teamMembers'])
            ->orderBy('id')
            ->get();

        $judges = $contest->judges()
            ->orderBy('judges.name')
            ->get();

        $judgeAssignments = $contest->judges()
            ->withPivot('phase')
            ->get()
            ->groupBy(fn ($judge): string => (string) $judge->pivot->phase);

        $judgeColumns = [];

        if ($contest->category->type === 'individual') {
            foreach ($contest->individualPhases() as $phase) {
                foreach ($judgeAssignments->get((string) $phase, collect()) as $judge) {
                    $judgeColumns[] = ['judge' => $judge, 'phase' => $phase];
                }
            }
        } else {
            foreach ($judges as $judge) {
                $judgeColumns[] = ['judge' => $judge, 'phase' => null];
            }
        }

        $scores = $contest->scores()
            ->with(['criterion', 'judge'])
            ->get()
            ->keyBy(fn ($score): string => $score->contestant_id.'|'.$score->judge_id.'|'.($score->phase_key ?? 0).'|'.$score->criterion_id
            );

        $phaseResults = $contest->phaseResults()
            ->get()
            ->keyBy(fn ($result): string => $result->contestant_id.'|'.$result->phase);

        $finalResults = $contest->finalResults()
            ->get()
            ->keyBy('contestant_id');

        $submittedSheets = JudgeScoreSheet::query()
            ->where('contest_id', $contest->id)
            ->where('status', 'submitted')
            ->get()
            ->count();

        $timeRecords = $contest->timeRecords()
            ->get()
            ->keyBy('contestant_id');

        return view('admin.tabulation.show', [
            'contest' => $contest,
            'criteria' => $criteria,
            'contestants' => $contestants,
            'judges' => $judges,
            'judgeAssignments' => $judgeAssignments,
            'judgeColumns' => $judgeColumns,
            'scores' => $scores,
            'phaseResults' => $phaseResults,
            'phaseComparison' => $contest->category->type === 'individual' ? $comparison->forContest($contest) : [],
            'finalResults' => $finalResults,
            'submittedSheets' => $submittedSheets,
            'timeRecords' => $timeRecords,
            'sheetEncoders' => $encoders->forContest($contest),
            'automaticSelections' => $automaticSelections->forContest($contest),
        ]);
    }

    public function printPhaseComparison(Contest $contest, PhaseResultsComparisonService $comparison, ScoreSheetEncoderService $encoders): View
    {
        abort_unless($contest->category->type === 'individual', 404);

        return view('validator.print-phase-comparison', [
            'contest' => $contest,
            'phaseComparison' => $comparison->forContest($contest, verifiedOnly: true),
            'sheetEncoders' => $encoders->forContest($contest),
        ]);
    }

    public function updateIndividualPhases(Request $request, Contest $contest, EventWideJudgeAssignmentService $assignments): RedirectResponse
    {
        $validated = $request->validate([
            'exclude_phase_three' => ['required', 'boolean'],
            'confirmed' => ['required', 'accepted'],
        ]);

        DB::transaction(function () use ($request, $contest, $validated, $assignments): void {
            if (! (bool) $validated['exclude_phase_three']) {
                DB::table('event_wide_assignment_settings')->where('id', 1)->lockForUpdate()->firstOrFail();
            }
            $contest = Contest::query()->lockForUpdate()->findOrFail($contest->id);
            if ($contest->category->individualPhases() !== [1, 2, 3]) {
                throw ValidationException::withMessages(['contest' => 'This option is available only for three-phase individual contests.']);
            }
            if (in_array($contest->status, ['locked', 'published'], true)) {
                throw ValidationException::withMessages(['contest' => 'Unlock the contest before changing its phases.']);
            }

            $exclude = (bool) $validated['exclude_phase_three'];
            if ($contest->exclude_phase_three === $exclude) {
                throw ValidationException::withMessages(['contest' => 'The contest already uses the selected phases. Refresh and try again.']);
            }

            $revokedStandings = $exclude ? StandingPublication::revokePhaseForContest($contest, 3) : [];
            $contest->update(['exclude_phase_three' => $exclude]);
            if (! $exclude) {
                $assignments->assignToNewContest($contest);
            }
            $contest->finalResults()->update([
                'rank_sum' => null,
                'final_rank' => null,
                'needs_committee_decision' => false,
                'tiebreak_note' => null,
            ]);
            $contest->overallPoints()->delete();
            DB::table('rank_sum_tie_decisions')->where('contest_id', $contest->id)->delete();

            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'changed_individual_contest_phases',
                'model' => Contest::class,
                'model_id' => (string) $contest->id,
                'old' => ['exclude_phase_three' => ! $exclude],
                'new' => ['exclude_phase_three' => $exclude, 'revoked_standings' => $revokedStandings],
                'ip' => (string) $request->ip(),
            ]);
        });

        return back()->with('status', 'Contest phases updated. Recompute the final ranking before using the results.');
    }

    public function updateWinnerSelections(Request $request, Contest $contest, Contestant $contestant, ?TeamMember $teamMember = null): RedirectResponse|Response
    {
        abort_unless($contestant->contest_id === $contest->id, 404);
        abort_unless(
            ($contest->category->type === 'individual' && $teamMember === null)
            || ($contest->category->type === 'group' && $teamMember !== null && $teamMember->contestant_id === $contestant->id),
            404
        );
        abort_unless($contestant->full_name !== 'NO ENTRY' && $contestant->finalResult()
            ->where('is_disqualified', false)
            ->where('final_rank', '>', 0)
            ->exists(), 422, 'Only ranked, eligible winners can be selected.');

        $validated = $request->validate([
            'is_national_qualifier' => ['required', 'boolean'],
            'is_in_enhancement_cliniquing' => ['sometimes', 'required', 'boolean'],
        ]);
        $learner = $teamMember ?? $contestant;
        abort_if($learner->is_excluded_from_national_qualifiers, 422, 'Restore this learner on the national qualifier list before changing their selections.');

        DB::transaction(function () use ($request, $learner, $validated): void {
            $old = $learner->only(array_keys($validated));
            $learner->update($validated);
            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'updated_winner_selections',
                'model' => $learner::class,
                'model_id' => $learner->id,
                'old' => $old,
                'new' => $learner->only(array_keys($validated)),
                'ip' => (string) $request->ip(),
            ]);
        });

        return $request->header('X-Batch-Checkbox-Save') === '1'
            ? response()->noContent()
            : back()->with('status', 'Winner selections saved.');
    }

    public function recompute(Contest $contest): RedirectResponse
    {
        if (in_array($contest->status, ['locked', 'published'], true)) {
            return back()->withErrors(['contest' => 'Unlock the contest before recomputing its results.']);
        }

        RecomputeContestTabulation::dispatch($contest->id);

        return back()->with('status', 'Contest tabulation recomputation has been queued.');
    }

    public function recomputeNow(
        Contest $contest,
        ContestTabulationService $tabulation
    ): RedirectResponse {
        try {
            $tabulation->recompute($contest);
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        return back()->with('status', 'Contest tabulation recomputed.');
    }

    public function changeStatus(
        ChangeContestStatusRequest $request,
        ContestStatusService $statusService,
        Contest $contest
    ): RedirectResponse {
        try {
            $statusService->change(
                $contest,
                $request->validated('action'),
                (int) $request->user()->id,
                (string) $request->ip()
            );
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        return back()->with('status', 'Contest status updated.');
    }

    public function changePublicResultsAccess(Request $request, Contest $contest, ContestStatusService $statusService): RedirectResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'in:open,close'],
            'confirmed' => ['required', 'accepted'],
        ]);

        try {
            $statusService->setPublicResultsAccess(
                $contest,
                $validated['action'] === 'open',
                (int) $request->user()->id,
                (string) $request->ip()
            );
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        return back()->with('status', $validated['action'] === 'open'
            ? 'Contest results are now public.'
            : 'Public access to contest results is closed.');
    }
}
