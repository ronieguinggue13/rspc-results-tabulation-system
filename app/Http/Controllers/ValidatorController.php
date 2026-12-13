<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Contest;
use App\Models\ContestPhaseVerification;
use App\Models\FinalResult;
use App\Services\ContestStatusService;
use App\Services\Tabulation\ContestTabulationService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ValidatorController extends Controller
{
    public function index(): View
    {
        $contests = Contest::query()
            ->with(['category', 'phaseVerifications'])
            ->withCount('contestants')
            ->orderBy('status')
            ->orderBy('category_id')
            ->get();

        return view('validator.index', [
            'contests' => $contests,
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

    public function printBlindCodeStickers(Request $request): View
    {
        $validated = $request->validate([
            'contest_id' => ['required', 'integer', 'exists:contests,id'],
            'phase' => ['required', 'integer', 'in:1,2,3'],
        ]);
        $contest = Contest::query()->with('category')->findOrFail($validated['contest_id']);
        $phase = (int) $validated['phase'];
        $codes = $this->blindCodesFor($contest, $phase);

        return view('validator.blind-code-stickers', [
            'contest' => $contest,
            'phase' => $phase,
            'sheets' => $codes->pluck('code')->flatMap(fn (string $code): array => [$code, $code])->chunk(30),
        ]);
    }

    private function blindCodesView(Contest $contest, int $phase): View
    {
        return view('validator.blind-codes', [
            'contest' => $contest,
            'phase' => $phase,
            'codes' => $this->blindCodesFor($contest, $phase),
        ]);
    }

    private function blindCodesFor(Contest $contest, int $phase): Collection
    {
        $allowed = $contest->category->type === 'individual'
            ? $contest->canPrintPhaseCodes($phase)
            : in_array($contest->category->type, ['group', 'school_paper'], true) && $phase === 1;

        abort_unless($allowed, 404, 'Blind codes are not available for this contest phase.');

        return $contest->phaseCodes()
            ->join('contestants', 'contestants.id', '=', 'phase_codes.contestant_id')
            ->join('divisions', 'divisions.id', '=', 'contestants.division_id')
            ->where('phase_codes.phase', $phase)
            ->where('contestants.full_name', '!=', 'NO ENTRY')
            ->orderBy('divisions.name')
            ->orderBy('divisions.code')
            ->orderBy('phase_codes.suffix')
            ->orderBy('phase_codes.id')
            ->get(['phase_codes.*']);
    }
}
