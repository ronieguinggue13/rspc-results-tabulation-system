<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAdminScoreEntryRequest;
use App\Models\Contest;
use App\Models\Judge;
use App\Services\JudgeScoreSheetService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

class AdminScoreEntryController extends Controller
{
    public function edit(Contest $contest): View
    {
        $judges = $contest->judges()->with('user')->orderBy('name')->get();

        $phases = $contest->category->type === 'individual'
            ? collect([1, 2, 3])->map(fn (int $phase): array => [
                'phase' => $phase,
                'available' => $contest->canScorePhase($phase),
            ])
            : [null];

        $criteria = $contest->criteria()->orderBy('sort')->get();

        if ($criteria->isEmpty()) {
            $criteria = $contest->category->criteria()->orderBy('sort')->get();
        }

        $contestants = $contest->contestants()->with(['division', 'phaseCodes'])->orderBy('id')->get();

        return view('admin.scores.edit', [
            'contest' => $contest,
            'judges' => $judges,
            'phases' => $phases,
            'criteria' => $criteria,
            'contestants' => $contestants,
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

        if ($phase !== null && ! $contest->canScorePhase((int) $phase)) {
            return back()->withErrors([
                'phase' => 'This phase is not open for scoring until the preceding phase result is verified.',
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
                (string) $request->ip()
            );
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors())->withInput();
        }

        return back()->with('status', 'Admin score entry saved.');
    }
}
