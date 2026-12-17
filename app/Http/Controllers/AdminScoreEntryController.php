<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAdminScoreEntryRequest;
use App\Models\Contest;
use App\Models\Judge;
use App\Models\JudgeScoreSheet;
use App\Models\Score;
use App\Services\JudgeScoreSheetService;
use App\Services\ScoreSheetEncoderService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AdminScoreEntryController extends Controller
{
    public function edit(Request $request, Contest $contest, ScoreSheetEncoderService $encoders): View|RedirectResponse
    {
        $judges = $contest->judges()->with('user')->orderBy('name')->get()->unique('id')->values();

        $phases = $contest->category->type === 'individual'
            ? collect($contest->individualPhases())->map(fn (int $phase): array => [
                'phase' => $phase,
                'available' => $contest->canEnterPhaseScores($phase),
            ])
            : [null];

        $criteria = $contest->criteria()->orderBy('sort')->get();

        if ($criteria->isEmpty()) {
            $criteria = $contest->category->criteria()->orderBy('sort')->get();
        }

        $contestants = $contest->contestants()
            ->when(in_array($contest->category->type, ['individual', 'group'], true), fn ($query) => $query->where('full_name', '!=', 'NO ENTRY'))
            ->with(['division', 'phaseCodes'])->orderBy('id')->get();
        $selectedJudgeId = old('judge_id', $request->query('judge_id'));
        $phaseInput = old('phase', $request->query('phase'));
        $phase = $contest->category->type === 'individual' && is_numeric($phaseInput)
            ? (int) $phaseInput
            : null;
        $selectedJudge = is_numeric($selectedJudgeId)
            ? $judges->firstWhere('id', (int) $selectedJudgeId)
            : null;
        $scoreRows = collect();
        $componentRows = collect();
        $scoreSheet = null;

        if ($selectedJudgeId !== null && $selectedJudgeId !== '' && $selectedJudge === null) {
            return redirect()
                ->route('admin.scores.edit', ['contest' => $contest])
                ->withErrors(['judge_id' => 'This judge is not assigned to the selected contest.']);
        }

        if ($selectedJudge !== null) {
            if ($contest->category->type === 'individual' && ! in_array($phase, $contest->individualPhases(), true)) {
                return redirect()
                    ->route('admin.scores.edit', ['contest' => $contest])
                    ->withErrors(['phase' => 'Select a valid phase for this individual contest.']);
            }

            $assignment = $contest->judges()
                ->where('judges.id', $selectedJudge->id);

            if ($phase === null) {
                $assignment->whereNull('contest_judge.phase');
            } else {
                $assignment->where('contest_judge.phase', $phase);
            }

            if (! $assignment->exists()) {
                return redirect()
                    ->route('admin.scores.edit', ['contest' => $contest])
                    ->withErrors(['judge_id' => 'This judge is not assigned to the selected contest and phase.']);
            }

            $scoreRows = Score::query()
                ->where('contest_id', $contest->id)
                ->where('judge_id', $selectedJudge->id)
                ->where('phase_key', $phase ?? 0)
                ->get()
                ->keyBy(fn (Score $score): string => $score->contestant_id.'-'.$score->criterion_id);

            $scoreSheet = JudgeScoreSheet::query()
                ->where('contest_id', $contest->id)
                ->where('judge_id', $selectedJudge->id)
                ->where('phase_key', $phase ?? 0)
                ->first();
            $componentRows = $scoreSheet?->components()->get()
                ->keyBy(fn ($component): string => $component->contestant_id.'-'.$component->criterion_id.'-'.$component->position)
                ?? collect();
        }

        $canEditScores = $selectedJudge !== null
            && ! in_array($contest->status, ['locked', 'published'], true)
            && ($phase === null || $contest->canEnterPhaseScores($phase));

        return view('admin.scores.edit', [
            'contest' => $contest,
            'judges' => $judges,
            'phases' => $phases,
            'criteria' => $criteria,
            'contestants' => $contestants,
            'selectedJudge' => $selectedJudge,
            'phase' => $phase,
            'scoreRows' => $scoreRows,
            'componentRows' => $componentRows,
            'scoreSheet' => $scoreSheet,
            'canEditScores' => $canEditScores,
            'encoders' => $selectedJudge === null ? [] : ($encoders->forContest($contest)[$selectedJudge->id.'|'.($phase ?? 0)]['encoders'] ?? []),
        ]);
    }

    public function update(
        StoreAdminScoreEntryRequest $request,
        Contest $contest,
        JudgeScoreSheetService $service
    ): RedirectResponse {
        $validated = $request->validated();
        $judge = Judge::query()->findOrFail($validated['judge_id']);
        $phase = $validated['phase'] ?? null;

        if ($contest->category->type === 'individual' && $phase === null) {
            return back()->withErrors(['phase' => 'Individual contests require a phase.'])->withInput();
        }

        if ($phase !== null && ! $contest->canEnterPhaseScores((int) $phase)) {
            return back()->withErrors([
                'phase' => 'This phase is verified, invalid, or the contest is locked.',
            ])->withInput();
        }

        $assigned = $contest->judges()
            ->where('judges.id', $judge->id);

        if ($phase === null) {
            $assigned->whereNull('contest_judge.phase');
        } else {
            $assigned->where('contest_judge.phase', $phase);
        }

        if (! $assigned->exists()) {
            return back()->withErrors([
                'judge_id' => 'This judge is not assigned to the selected contest and phase.',
            ])->withInput();
        }

        try {
            $service->save(
                $contest,
                $judge,
                $phase,
                $validated,
                (string) $request->ip(),
                allowSubmittedEdit: true,
                actorUserId: (int) $request->user()->id
            );
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors())->withInput();
        }

        $parameters = ['contest' => $contest, 'judge_id' => $judge->id];

        if ($phase !== null) {
            $parameters['phase'] = $phase;
        }

        return redirect()
            ->route('admin.scores.edit', $parameters)
            ->with('status', 'Admin score entry saved.');
    }
}
