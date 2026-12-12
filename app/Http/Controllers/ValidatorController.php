<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Contest;
use App\Models\ContestCategory;
use App\Models\ContestPhaseVerification;
use App\Models\FinalResult;
use App\Services\ContestStatusService;
use App\Services\Tabulation\ContestTabulationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ValidatorController extends Controller
{
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'group' => ['sometimes', 'nullable', Rule::in(['all', ...array_keys(ContestCategory::majorContestGroups())])],
            'contest_id' => ['sometimes', 'nullable', 'integer', Rule::exists('contests', 'id')],
        ]);
        $groupFilter = $validated['group'] ?? 'all';
        $selectedContestId = isset($validated['contest_id']) ? (int) $validated['contest_id'] : null;
        $query = Contest::query()
            ->with(['category', 'phaseVerifications'])
            ->withCount('contestants')
            ->orderBy('status')
            ->orderBy('category_id');

        if ($groupFilter !== 'all') {
            $query->whereHas('category', fn ($category) => $category->where('type', $groupFilter));
        }

        $contestOptions = $query->get();
        $contests = $contestOptions;
        if ($selectedContestId !== null) {
            $selectedContest = $contestOptions->firstWhere('id', $selectedContestId);
            if ($selectedContest === null) {
                throw ValidationException::withMessages([
                    'contest_id' => 'Choose a contest within the selected contest group.',
                ]);
            }
            $contests = collect([$selectedContest]);
        }

        $individualContests = $contests->where('category.type', 'individual');

        return view('validator.index', [
            'contests' => $contests,
            'contestOptions' => $contestOptions,
            'individualContests' => $individualContests,
            'groupFilter' => $groupFilter,
            'selectedContestId' => $selectedContestId,
        ]);
    }

    public function confirm(
        Contest $contest,
        ContestTabulationService $tabulation,
        ContestStatusService $statusService
    ): RedirectResponse {
        try {
            if ($contest->category->type === 'individual') {
                foreach ([1, 2, 3] as $phase) {
                    if (! $contest->isPhaseVerified($phase)) {
                        throw ValidationException::withMessages([
                            'contest' => "Verify phase {$phase} results before confirming and locking this contest.",
                        ]);
                    }
                }
            }

            $tabulation->recompute($contest);

            $pendingTies = FinalResult::query()
                ->where('contest_id', $contest->id)
                ->where('needs_committee_decision', true)
                ->exists();

            if ($pendingTies) {
                throw ValidationException::withMessages([
                    'contest' => 'Committee tie-break decisions must be resolved before validator confirmation.',
                ]);
            }

            DB::transaction(function () use ($contest): void {
                $contest->update([
                    'validator_confirmed_at' => now(),
                    'validator_confirmed_by' => auth()->id(),
                ]);
            });

            $statusService->change(
                $contest->fresh(),
                'lock',
                (int) auth()->id(),
                (string) request()->ip()
            );

            AuditLog::create([
                'user_id' => auth()->id(),
                'action' => 'validator_confirmed_results',
                'model' => Contest::class,
                'model_id' => (string) $contest->id,
                'old' => ['validator_confirmed_at' => null],
                'new' => ['validator_confirmed_at' => now()->toIso8601String(), 'status' => 'locked'],
                'ip' => (string) request()->ip(),
            ]);
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        return back()->with('status', 'Validator confirmed the results and locked the contest.');
    }

    public function verifyPhase(
        Contest $contest,
        int $phase,
        ContestTabulationService $tabulation
    ): RedirectResponse {
        if (! $contest->canScorePhase($phase)) {
            return back()->withErrors([
                'phase' => 'This phase cannot be verified until the preceding phase result is verified.',
            ]);
        }

        try {
            $tabulation->recomputePhase($contest, $phase);

            DB::transaction(function () use ($contest, $phase): void {
                $verification = ContestPhaseVerification::query()->create([
                    'contest_id' => $contest->id,
                    'phase' => $phase,
                    'verified_by' => auth()->id(),
                    'verified_at' => now(),
                ]);

                AuditLog::create([
                    'user_id' => auth()->id(),
                    'action' => 'verified_contest_phase',
                    'model' => ContestPhaseVerification::class,
                    'model_id' => (string) $verification->id,
                    'old' => null,
                    'new' => [
                        'contest_id' => $contest->id,
                        'phase' => $phase,
                        'verified_at' => $verification->verified_at->toIso8601String(),
                    ],
                    'ip' => (string) request()->ip(),
                ]);
            });
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        return back()->with('status', "Phase {$phase} results verified.");
    }

    public function printBlindCodes(Request $request): View
    {
        $validated = $request->validate([
            'contest_id' => ['required', 'integer', 'exists:contests,id'],
            'phase' => ['required', 'integer', 'in:1,2,3'],
        ]);

        $contest = Contest::query()
            ->with('category')
            ->findOrFail($validated['contest_id']);

        return $this->blindCodesView($contest, (int) $validated['phase']);
    }

    public function printPhaseTwoCodes(Contest $contest): View
    {
        return $this->blindCodesView($contest, 2);
    }

    private function blindCodesView(Contest $contest, int $phase): View
    {
        abort_unless(
            $contest->canPrintPhaseCodes($phase),
            404,
            'Blind codes are available only for an open individual contest phase.'
        );

        $codes = $contest->phaseCodes()
            ->where('phase', $phase)
            ->orderBy('suffix')
            ->get();

        return view('validator.blind-codes', [
            'contest' => $contest,
            'phase' => $phase,
            'codes' => $codes,
        ]);
    }
}
