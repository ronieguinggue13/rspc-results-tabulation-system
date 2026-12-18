<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreJudgeScoreSheetRequest;
use App\Models\Contest;
use App\Models\Judge;
use App\Services\JudgeScoreSheetService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class JudgeScoreSheetController extends Controller
{
    public function index(): View
    {
        $judge = Judge::query()->where('user_id', Auth::id())->firstOrFail();

        $assignments = $judge->contests()
            ->with(['category', 'contestants'])
            ->withPivot('phase')
            ->orderBy('contests.id')
            ->get()
            ->filter(fn (Contest $contest): bool => ! ($contest->exclude_phase_three
                && $contest->category->type === 'individual'
                && (int) $contest->pivot->phase === 3))
            ->map(function (Contest $contest) use ($judge): array {
                $phase = $contest->pivot->phase === null
                    ? null
                    : (int) $contest->pivot->phase;

                $sheet = $judge->scoreSheets()
                    ->where('contest_id', $contest->id)
                    ->where('phase_key', $phase ?? 0)
                    ->first();

                return [
                    'contest' => $contest,
                    'phase' => $phase,
                    'sheet_status' => $sheet?->status ?? 'not_started',
                    'phase_available' => $phase === null || $contest->canEnterPhaseScores($phase),
                ];
            });

        return view('judge.score-sheets.index', ['assignments' => $assignments]);
    }

    public function edit(Contest $contest, ?int $phase = null): View
    {
        $judge = $this->assignedJudge($contest, $phase);
        $criteria = $contest->criteria()->orderBy('sort')->get();

        if ($criteria->isEmpty()) {
            $criteria = $contest->category->criteria()->orderBy('sort')->get();
        }

        $contestants = $contest->contestants()
            ->when(in_array($contest->category->type, ['individual', 'group'], true), fn ($query) => $query->where('full_name', '!=', 'NO ENTRY'))
            ->with([
                'division',
                'phaseCodes' => fn ($query) => $phase === null
                    ? $query
                    : $query->where('phase', $phase),
            ])
            ->orderBy('id')
            ->get();

        $scoreRows = $contest->scores()
            ->where('judge_id', $judge->id)
            ->where('phase_key', $phase ?? 0)
            ->get()
            ->keyBy(fn ($score) => $score->contestant_id.'-'.$score->criterion_id);

        $sheet = $judge->scoreSheets()
            ->where('contest_id', $contest->id)
            ->where('phase_key', $phase ?? 0)
            ->first();
        $componentRows = $sheet?->components()->get()
            ->keyBy(fn ($component): string => $component->contestant_id.'-'.$component->criterion_id.'-'.$component->position)
            ?? collect();

        return view('judge.score-sheets.edit', [
            'contest' => $contest,
            'phase' => $phase,
            'criteria' => $criteria,
            'contestants' => $contestants,
            'scoreRows' => $scoreRows,
            'sheet' => $sheet,
            'componentRows' => $componentRows,
        ]);
    }

    public function update(
        StoreJudgeScoreSheetRequest $request,
        JudgeScoreSheetService $service,
        Contest $contest,
        ?int $phase = null
    ): RedirectResponse {
        $judge = $this->assignedJudge($contest, $phase);

        try {
            $service->save(
                $contest,
                $judge,
                $phase,
                $request->validated(),
                (string) $request->ip()
            );
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors())->withInput();
        }

        $message = $request->validated('action') === 'submit'
            ? 'Score sheet submitted and locked.'
            : 'Score sheet draft saved.';

        return redirect()
            ->route('judge.score-sheets.index')
            ->with('status', $message);
    }

    private function assignedJudge(Contest $contest, ?int $phase): Judge
    {
        $judge = Judge::query()->where('user_id', Auth::id())->firstOrFail();

        $assignment = $contest->judges()
            ->where('judges.id', $judge->id);

        if ($phase === null) {
            $assignment->whereNull('contest_judge.phase');
        } else {
            $assignment->where('contest_judge.phase', $phase);
        }

        if (! $assignment->exists()) {
            abort(403, 'This contest and phase are not assigned to you.');
        }

        if ($contest->status === 'locked' || $contest->status === 'published') {
            abort(403, 'This contest is locked.');
        }

        if ($phase !== null && ! $contest->canEnterPhaseScores($phase)) {
            abort(403, 'This phase is verified or not available for scoring.');
        }

        return $judge;
    }
}
