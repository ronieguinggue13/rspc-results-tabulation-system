<?php

namespace App\Http\Controllers;

use App\Http\Requests\ChangeContestStatusRequest;
use App\Http\Requests\UpdateTabulationTieRequest;
use App\Jobs\RecomputeContestTabulation;
use App\Models\Contest;
use App\Models\ContestCategory;
use App\Models\FinalResult;
use App\Models\JudgeScoreSheet;
use App\Services\ContestStatusService;
use App\Services\ScoreSheetEncoderService;
use App\Services\Tabulation\ContestTabulationService;
use App\Services\Tabulation\PhaseResultsComparisonService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

    public function show(Contest $contest, ScoreSheetEncoderService $encoders, PhaseResultsComparisonService $comparison): View
    {
        $criteria = $contest->criteria()->orderBy('sort')->get();

        if ($criteria->isEmpty()) {
            $criteria = $contest->category->criteria()->orderBy('sort')->get();
        }

        $contestants = $contest->contestants()
            ->with(['division', 'phaseCodes'])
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
            foreach ([1, 2, 3] as $phase) {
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

    public function recompute(Contest $contest): RedirectResponse
    {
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

    public function updateTie(
        UpdateTabulationTieRequest $request,
        Contest $contest
    ): RedirectResponse {
        $validated = $request->validated();

        DB::transaction(function () use ($contest, $validated): void {
            $rankValues = array_values($validated['ranks']);
            sort($rankValues);

            if ($rankValues !== array_values(array_unique($rankValues))
                || $rankValues !== range(1, count($rankValues))) {
                throw ValidationException::withMessages([
                    'ranks' => 'Final ranks must be a complete set of unique positive ranks.',
                ]);
            }

            foreach ($validated['ranks'] as $contestantId => $rank) {
                $result = FinalResult::query()
                    ->where('contest_id', $contest->id)
                    ->where('contestant_id', $contestantId)
                    ->first();

                if (! $result || ! $result->needs_committee_decision) {
                    continue;
                }

                $result->update([
                    'final_rank' => (int) $rank,
                    'tiebreak_note' => $validated['tiebreak_note'],
                    'needs_committee_decision' => false,
                ]);
            }
        });

        return back()->with('status', 'Committee tie-break decision saved.');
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
}
