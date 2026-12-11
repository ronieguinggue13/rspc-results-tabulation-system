<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Contest;
use App\Models\FinalResult;
use App\Services\ContestStatusService;
use App\Services\Tabulation\ContestTabulationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ValidatorController extends Controller
{
    public function index(): View
    {
        $contests = Contest::query()
            ->with(['category'])
            ->withCount('contestants')
            ->orderBy('status')
            ->orderBy('category_id')
            ->get();

        $individualContests = $contests->where('category.type', 'individual');

        return view('validator.index', [
            'contests' => $contests,
            'individualContests' => $individualContests,
        ]);
    }

    public function confirm(
        Contest $contest,
        ContestTabulationService $tabulation,
        ContestStatusService $statusService
    ): RedirectResponse {
        try {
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

    public function printPhaseTwoCodes(Contest $contest): View
    {
        abort_unless(
            $contest->category->type === 'individual',
            404,
            'Phase 2 blind-code printing is available only for individual contests.'
        );

        abort_unless($contest->validator_confirmed_at !== null, 403, 'Validator confirmation is required first.');

        $codes = $contest->phaseCodes()
            ->where('phase', 2)
            ->orderBy('suffix')
            ->get();

        return view('validator.phase-two-codes', [
            'contest' => $contest,
            'codes' => $codes,
        ]);
    }
}
