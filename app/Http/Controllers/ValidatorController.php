<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Contest;
use App\Models\ContestCategory;
use App\Models\ContestPhaseVerification;
use App\Models\FinalResult;
use App\Models\JudgeScoreSheet;
use App\Models\PhaseResult;
use App\Models\StandingPublication;
use App\Services\ContestStatusService;
use App\Services\JudgeSheetProgressService;
use App\Services\ScoreSheetEncoderService;
use App\Services\Tabulation\ContestTabulationService;
use App\Services\Tabulation\PhaseResultsComparisonService;
use App\Services\Tabulation\RankSumTieDecisionService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ValidatorController extends Controller
{
    public function index(Request $request, JudgeSheetProgressService $sheetProgress): View
    {
        $validated = $request->validate([
            'level' => ['nullable', 'string', 'max:255'],
            'medium' => ['nullable', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:255'],
            'result_status' => ['nullable', 'in:awaiting,tie_breaker,locked,print_opened'],
        ]);
        $level = $validated['level'] ?? '';
        $medium = $validated['medium'] ?? '';
        $code = trim($validated['code'] ?? '');
        $resultStatus = $validated['result_status'] ?? '';
        $levels = Contest::query()->whereNotNull('level')->distinct()->orderBy('level')->pluck('level');
        $media = Contest::query()->whereNotNull('language')->distinct()->orderBy('language')->pluck('language');
        $contests = Contest::query()
            ->with(['category', 'validator', 'phaseVerifications.verifier'])
            ->withCount('contestants')
            ->withCount(['finalResults as pending_ties_count' => fn ($query) => $query->where('needs_committee_decision', true)])
            ->filterLevelMediumCode($level, $medium, $code)
            ->when($resultStatus === 'tie_breaker', fn ($query) => $query->whereHas(
                'finalResults', fn ($results) => $results->where('needs_committee_decision', true)
            ))
            ->when(in_array($resultStatus, ['awaiting', 'locked', 'print_opened'], true), fn ($query) => $query->whereDoesntHave(
                'finalResults', fn ($results) => $results->where('needs_committee_decision', true)
            ))
            ->when($resultStatus === 'awaiting', fn ($query) => $query->whereNotIn('status', ['locked', 'published']))
            ->when($resultStatus === 'locked', fn ($query) => $query->whereIn('status', ['locked', 'published'])
                ->where(fn ($query) => $query->whereNull('validator_confirmed_at')->orWhereNull('confirmed_results_printed_at')))
            ->when($resultStatus === 'print_opened', fn ($query) => $query->whereIn('status', ['locked', 'published'])
                ->whereNotNull('validator_confirmed_at')->whereNotNull('confirmed_results_printed_at'))
            ->orderBy('status')
            ->orderBy('category_id')
            ->get();

        $encodedCategoryIds = Contest::query()
            ->whereHas('judges', fn ($query) => $query->where('judges.user_id', auth()->id()))
            ->distinct()
            ->pluck('category_id')
            ->merge(
                JudgeScoreSheet::query()
                    ->whereHas('judge', fn ($query) => $query->where('user_id', auth()->id()))
                    ->with('contest:id,category_id')
                    ->get()
                    ->pluck('contest.category_id')
            )
            ->unique()
            ->values();

        return view('validator.index', [
            'contests' => $contests,
            'encodedCategoryIds' => $encodedCategoryIds,
            'sheetProgress' => $sheetProgress->forContests($contests),
            'level' => $level,
            'medium' => $medium,
            'code' => $code,
            'resultStatus' => $resultStatus,
            'levels' => $levels,
            'media' => $media,
            'printCategories' => ContestCategory::query()->whereIn('id', $contests->pluck('category_id')->unique())->orderBy('name')->get()
                ->reject(fn (ContestCategory $category): bool => $encodedCategoryIds->contains($category->id)),
        ]);
    }

    public function confirm(
        Contest $contest,
        ContestTabulationService $tabulation,
        ContestStatusService $statusService,
        RankSumTieDecisionService $tieDecisions
    ): RedirectResponse {
        try {
            $confirmed = DB::transaction(function () use ($contest, $tabulation, $statusService, $tieDecisions): bool {
                $contest = Contest::query()->lockForUpdate()->findOrFail($contest->id);
                if ($this->hasEncodedInCategory($contest, (int) auth()->id())) {
                    throw ValidationException::withMessages([
                        'contest' => 'You cannot confirm results for a category where you are assigned as a judge or entered scores.',
                    ]);
                }

                if ($contest->category->type === 'individual') {
                    if (! collect($contest->individualPhases())
                        ->every(fn (int $phase): bool => $contest->isPhaseVerified($phase))) {
                        throw ValidationException::withMessages([
                            'contest' => 'Verify all configured phases before confirming and locking this contest.',
                        ]);
                    }
                }

                $previousResults = $contest->finalResults()->get();
                $previousDecisionSums = DB::table('rank_sum_tie_decisions')
                    ->where('contest_id', $contest->id)->pluck('rank_sum')->all();
                $tabulation->recompute($contest);
                $tieDecisions->retainExistingRanks(
                    $contest, $previousResults, $previousDecisionSums,
                    (int) auth()->id(), (string) request()->ip(), $tabulation
                );

                $pendingTies = FinalResult::query()
                    ->where('contest_id', $contest->id)
                    ->where('needs_committee_decision', true)
                    ->exists();

                if ($pendingTies) {
                    return false;
                }

                $contest->update([
                    'validator_confirmed_at' => now(),
                    'validator_confirmed_by' => auth()->id(),
                    'confirmed_results_printed_at' => null,
                ]);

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

                return true;
            });
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        if (! $confirmed) {
            return back()->withErrors([
                'contest' => 'Rank-sum tie decisions must be resolved before validator confirmation.',
            ]);
        }

        return back()->with('status', 'Validator confirmed the results and locked the contest.');
    }

    public function publish(Request $request, Contest $contest, ContestStatusService $statusService): RedirectResponse
    {
        abort_if($this->hasEncodedInCategory($contest, (int) $request->user()->id), 403);
        $request->validate(['confirmed' => ['required', 'accepted']]);

        try {
            DB::transaction(function () use ($contest, $statusService, $request): void {
                $contest = Contest::query()->lockForUpdate()->findOrFail($contest->id);
                if ($contest->status !== 'locked' || $contest->validator_confirmed_at === null) {
                    throw ValidationException::withMessages([
                        'contest' => 'Only confirmed and locked results can be published to the presenter.',
                    ]);
                }

                $statusService->change($contest, 'publish', (int) $request->user()->id, (string) $request->ip());
            });
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        return back()->with('status', 'Contest results published to the presenter. Public access remains closed.');
    }

    public function unlock(Request $request, Contest $contest, ContestStatusService $statusService): RedirectResponse
    {
        abort_if($this->hasEncodedInCategory($contest, (int) $request->user()->id), 403);
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000', 'not_regex:/^\s*$/u'],
        ]);
        $updated = $statusService->change(
            $contest,
            'unlock',
            (int) $request->user()->id,
            (string) $request->ip(),
            trim($validated['reason'])
        );

        return back()->with('status', $updated->status === 'locked'
            ? 'Contest unpublished and returned to locked status.'
            : 'Contest unlocked and reopened for editing.');
    }

    public function ties(Contest $contest): View
    {
        abort_if($this->hasEncodedInCategory($contest, (int) auth()->id()), 403);
        abort_unless(in_array($contest->category->type, ['individual', 'group'], true), 404);
        $results = $contest->finalResults()->with(['contestant.phaseCodes', 'contestant.phaseResults'])
            ->where('is_disqualified', false)->orderBy('rank_sum')->orderBy('contestant_id')->get();
        $ties = $results->where('needs_committee_decision', true)->groupBy('rank_sum');
        $decisions = DB::table('rank_sum_tie_decisions')->where('contest_id', $contest->id)->orderBy('rank_sum')->get();

        return view('validator.ties', compact('contest', 'results', 'ties', 'decisions'));
    }

    public function resolveTie(Request $request, Contest $contest, int $rankSum, RankSumTieDecisionService $decisions, ContestTabulationService $tabulation): RedirectResponse
    {
        abort_if($this->hasEncodedInCategory($contest, (int) auth()->id()), 403);
        abort_unless(in_array($contest->category->type, ['individual', 'group'], true), 404);
        $validated = $request->validate([
            'decision_source' => ['required', 'in:judge,validator'],
            'note' => ['required', 'string', 'max:2000'],
            'ranks' => ['required', 'array', 'min:2'],
            'ranks.*' => ['required', 'integer', 'min:1'],
        ]);
        $decisions->resolve($contest, $rankSum, $validated['ranks'], $validated['decision_source'], $validated['note'], (int) $request->user()->id, (string) $request->ip(), $tabulation);

        return to_route('validator.ties', $contest)->with('status', 'Tie decision saved.');
    }

    public function reopenTie(Request $request, Contest $contest, int $rankSum, RankSumTieDecisionService $decisions, ContestTabulationService $tabulation): RedirectResponse
    {
        abort_if($this->hasEncodedInCategory($contest, (int) auth()->id()), 403);
        abort_unless(in_array($contest->category->type, ['individual', 'group'], true), 404);
        $decisions->reopen($contest, $rankSum, (int) $request->user()->id, (string) $request->ip(), $tabulation);

        return to_route('validator.ties', $contest)->with('status', 'Tie decision reopened.');
    }

    public function verifyPhase(
        Contest $contest,
        int $phase,
        ContestTabulationService $tabulation
    ): RedirectResponse {
        try {
            DB::transaction(function () use ($contest, $phase, $tabulation): void {
                $contest = Contest::query()->lockForUpdate()->findOrFail($contest->id);
                if ($contest->category->type !== 'individual'
                    || ! in_array($phase, $contest->individualPhases(), true)
                    || ! $contest->canVerifyPhase($phase)) {
                    throw ValidationException::withMessages([
                        'phase' => 'Individual contest phases must be verified in order after each phase is complete.',
                    ]);
                }

                if ($this->hasEncodedInCategory($contest, (int) auth()->id())) {
                    throw ValidationException::withMessages([
                        'phase' => 'You cannot verify results for a category where you are assigned as a judge or entered scores.',
                    ]);
                }

                $tabulation->recomputePhase($contest, $phase);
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

    public function retractPhase(Request $request, Contest $contest, int $phase): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        if ($contest->category->type !== 'individual' || ! in_array($phase, $contest->individualPhases(), true)) {
            return back()->withErrors([
                'phase' => 'Only verified individual contest phases can be retracted.',
            ]);
        }

        if (in_array($contest->status, ['locked', 'published'], true)) {
            return back()->withErrors([
                'phase' => 'A locked or published contest cannot have its phase validation retracted.',
            ]);
        }

        try {
            if ($this->hasEncodedInCategory($contest, (int) auth()->id())) {
                throw ValidationException::withMessages([
                    'phase' => 'You cannot retract validation for a category where you are assigned as a judge or entered scores.',
                ]);
            }

            DB::transaction(function () use ($contest, $phase, $validated): void {
                $contest = Contest::query()->lockForUpdate()->findOrFail($contest->id);
                if ($contest->category->type !== 'individual'
                    || ! in_array($phase, $contest->individualPhases(), true)
                    || in_array($contest->status, ['locked', 'published'], true)) {
                    throw ValidationException::withMessages([
                        'phase' => 'Only verified phases of an unlocked individual contest can be retracted.',
                    ]);
                }
                $verification = ContestPhaseVerification::query()
                    ->where('contest_id', $contest->id)
                    ->where('phase', $phase)
                    ->lockForUpdate()
                    ->first();

                if (! $verification) {
                    throw ValidationException::withMessages([
                        'phase' => 'This phase has not been verified.',
                    ]);
                }

                $reopenedSheets = JudgeScoreSheet::query()
                    ->where('contest_id', $contest->id)
                    ->where('phase', $phase)
                    ->where('status', 'submitted')
                    ->update([
                        'status' => 'draft',
                        'submitted_at' => null,
                        'updated_at' => now(),
                    ]);

                $clearedResults = PhaseResult::query()
                    ->where('contest_id', $contest->id)
                    ->where('phase', $phase)
                    ->delete();

                $revokedStandings = StandingPublication::revokePhaseForContest($contest, $phase);

                AuditLog::create([
                    'user_id' => auth()->id(),
                    'action' => 'retracted_contest_phase',
                    'model' => ContestPhaseVerification::class,
                    'model_id' => (string) $verification->id,
                    'old' => [
                        'contest_id' => $contest->id,
                        'phase' => $phase,
                        'verified_by' => $verification->verified_by,
                        'verified_at' => $verification->verified_at->toIso8601String(),
                    ],
                    'new' => [
                        'retracted_at' => now()->toIso8601String(),
                        'retracted_by' => auth()->id(),
                        'reason' => $validated['reason'],
                        'reopened_score_sheets' => $reopenedSheets,
                        'cleared_phase_results' => $clearedResults,
                        'revoked_standings' => $revokedStandings,
                    ],
                    'ip' => (string) request()->ip(),
                ]);

                $verification->delete();
            });
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors())->withInput();
        }

        return back()->with('status', "Phase {$phase} validation retracted. Score entry is reopened for this phase.");
    }

    public function previewPhase(
        Contest $contest,
        int $phase,
        ContestTabulationService $tabulation,
        ScoreSheetEncoderService $encoders
    ): View|RedirectResponse {
        abort_unless(
            $contest->category->type === 'individual'
                && in_array($phase, $contest->individualPhases(), true)
                && $contest->canVerifyPhase($phase),
            404
        );
        abort_if($this->hasEncodedInCategory($contest, (int) auth()->id()), 403);

        try {
            $results = $tabulation->previewPhase($contest, $phase);
        } catch (ValidationException $exception) {
            return redirect()
                ->route('validator.index')
                ->withErrors($exception->errors());
        }

        $contestants = $contest->contestants()
            ->with(['phaseCodes' => fn ($query) => $query->where('phase', $phase)])
            ->get()
            ->keyBy('id');
        $previewRows = collect($results)->map(function (array $result) use ($contestants): array {
            $contestant = $contestants->get($result['contestant_id']);

            return [
                'code' => $contestant?->phaseCodes->first()?->code
                    ?? $contestant?->pen_name
                    ?? "Entry {$result['contestant_id']}",
                'total_score' => $result['total_score'],
                'rank' => $result['rank'],
                'is_disqualified' => $result['is_disqualified'],
            ];
        });

        return view('validator.phase-preview', [
            'contest' => $contest->load('category'),
            'phase' => $phase,
            'previewRows' => $previewRows,
            'sheetEncoders' => collect($encoders->forContest($contest))
                ->filter(fn (array $sheet): bool => $sheet['phase'] === $phase && $sheet['status'] === 'submitted'),
        ]);
    }

    public function previewGroup(Contest $contest, ContestTabulationService $tabulation, ScoreSheetEncoderService $encoders): View|RedirectResponse
    {
        abort_unless($contest->category->type === 'group' && ! in_array($contest->status, ['locked', 'published'], true), 404);
        abort_if($this->hasEncodedInCategory($contest, (int) auth()->id()), 403);

        try {
            $preview = $tabulation->previewGroup($contest);
        } catch (ValidationException $exception) {
            return redirect()->route('validator.index')->withErrors($exception->errors());
        }

        return view('validator.group-preview', [
            'contest' => $contest,
            ...$preview,
            'contestants' => $contest->contestants()
                ->with(['phaseCodes' => fn ($query) => $query->where('phase', 1)])
                ->get()->keyBy('id'),
            'sheetEncoders' => $encoders->forContest($contest),
        ]);
    }

    public function comparePhases(Contest $contest, PhaseResultsComparisonService $comparison): View
    {
        abort_unless($contest->category->type === 'individual', 404);
        abort_if($this->hasEncodedInCategory($contest, (int) auth()->id()), 403);

        return view('validator.phase-comparison', [
            'contest' => $contest,
            'phaseComparison' => $comparison->forContest($contest),
        ]);
    }

    public function printPhaseComparison(Contest $contest, PhaseResultsComparisonService $comparison, ScoreSheetEncoderService $encoders): View
    {
        abort_unless($contest->category->type === 'individual', 404);
        abort_if($this->hasEncodedInCategory($contest, (int) auth()->id()), 403);

        return view('validator.print-phase-comparison', [
            'contest' => $contest,
            'phaseComparison' => $comparison->forContest($contest, verifiedOnly: true),
            'sheetEncoders' => $encoders->forContest($contest),
        ]);
    }

    public function printCategoryComparisons(Request $request, PhaseResultsComparisonService $comparison, ScoreSheetEncoderService $encoders): View
    {
        $categories = $this->printCategories($request);
        abort_if($categories->contains(fn (ContestCategory $category): bool => $category->type !== 'individual'), 422);
        $contests = Contest::query()->with('category')
            ->whereIn('category_id', $categories->modelKeys())
            ->orderBy('category_id')->orderBy('level')->orderBy('language')->orderBy('id')->get();
        $documents = $contests->map(fn (Contest $contest): array => [
            'contest' => $contest,
            'phaseComparison' => $comparison->forContest($contest, verifiedOnly: true),
            'sheetEncoders' => $encoders->forContest($contest),
        ]);
        $emptyCategories = $categories->reject(fn (ContestCategory $category): bool => $contests->contains('category_id', $category->id));

        return view('validator.print-phase-comparison', compact('documents', 'emptyCategories'));
    }

    public function printPhaseResults(Contest $contest, int $phase, ScoreSheetEncoderService $encoders): View
    {
        abort_unless(
            $contest->category->type === 'individual'
                && in_array($phase, $contest->individualPhases(), true),
            404
        );
        abort_if($this->hasEncodedInCategory($contest, (int) auth()->id()), 403);

        $verification = $contest->phaseVerifications()
            ->with('verifier')
            ->where('phase', $phase)
            ->firstOrFail();
        $results = $contest->phaseResults()
            ->where('phase', $phase)
            ->with(['contestant.phaseCodes' => fn ($query) => $query->where('phase', $phase)])
            ->orderedByRank()
            ->get();

        return view('validator.validated-results', [
            'contest' => $contest,
            'phase' => $phase,
            'results' => $results,
            'validator' => $verification->verifier,
            'validatedAt' => $verification->verified_at,
            'sheetEncoders' => collect($encoders->forContest($contest))
                ->filter(fn (array $sheet): bool => $sheet['phase'] === $phase && $sheet['status'] === 'submitted'),
        ]);
    }

    public function printFinalResults(Contest $contest, ScoreSheetEncoderService $encoders): View
    {
        abort_if($this->hasEncodedInCategory($contest, (int) auth()->id()), 403);

        return DB::transaction(function () use ($contest, $encoders): View {
            $contest = Contest::query()->lockForUpdate()->findOrFail($contest->id);
            abort_unless(
                $contest->validator_confirmed_at && in_array($contest->status, ['locked', 'published'], true),
                404
            );
            $contest->load('validator');
            $sheetEncoders = collect($encoders->forContest($contest))
                ->filter(fn (array $sheet): bool => $sheet['status'] === 'submitted');
            $contest->update(['confirmed_results_printed_at' => now()]);

            return view('validator.validated-results', [
                'contest' => $contest,
                'phase' => null,
                'results' => $this->finalResultsForPrinting($contest),
                'validator' => $contest->validator,
                'validatedAt' => $contest->validator_confirmed_at,
                'sheetEncoders' => $sheetEncoders,
            ]);
        });
    }

    public function printCategoryResults(Request $request, ScoreSheetEncoderService $encoders): View
    {
        $categories = $this->printCategories($request);

        return DB::transaction(function () use ($categories, $encoders): View {
            $contests = Contest::query()->whereIn('category_id', $categories->modelKeys())
                ->whereNotNull('validator_confirmed_at')->whereIn('status', ['locked', 'published'])
                ->orderBy('category_id')->orderBy('level')->orderBy('language')->orderBy('id')
                ->lockForUpdate()->get();
            $contests->load(['category', 'validator']);
            $documents = $contests->map(function (Contest $contest) use ($encoders): array {
                $document = [
                    'contest' => $contest,
                    'phase' => null,
                    'results' => $this->finalResultsForPrinting($contest),
                    'validator' => $contest->validator,
                    'validatedAt' => $contest->validator_confirmed_at,
                    'sheetEncoders' => collect($encoders->forContest($contest))
                        ->filter(fn (array $sheet): bool => $sheet['status'] === 'submitted'),
                ];
                $contest->update(['confirmed_results_printed_at' => now()]);

                return $document;
            });
            $emptyCategories = $categories->reject(fn (ContestCategory $category): bool => $contests->contains('category_id', $category->id));

            return view('validator.validated-results', compact('documents', 'emptyCategories'));
        });
    }

    private function printCategories(Request $request): Collection
    {
        $validated = $request->validate([
            'category_ids' => ['required', 'array', 'min:1', 'max:100'],
            'category_ids.*' => ['required', 'integer', 'distinct', 'exists:contest_categories,id'],
        ]);
        $categories = ContestCategory::query()->whereIn('id', $validated['category_ids'])->orderBy('name')->get();
        foreach ($categories as $category) {
            abort_if($this->hasEncodedInCategoryId($category->id, (int) $request->user()->id), 403);
        }

        return $categories;
    }

    public function printPreliminaryRanking(Contest $contest, ScoreSheetEncoderService $encoders): View
    {
        abort_if($this->hasEncodedInCategory($contest, (int) auth()->id()), 403);
        abort_if(in_array($contest->status, ['locked', 'published'], true), 404);

        return view('validator.validated-results', [
            'contest' => $contest,
            'phase' => null,
            'results' => $this->finalResultsForPrinting($contest),
            'validator' => null,
            'validatedAt' => null,
            'sheetEncoders' => collect($encoders->forContest($contest))
                ->filter(fn (array $sheet): bool => $sheet['status'] === 'submitted'),
            'preliminary' => true,
        ]);
    }

    private function finalResultsForPrinting(Contest $contest): Collection
    {
        return $contest->finalResults()
            ->with(['contestant.division', 'contestant.phaseCodes'])
            ->orderByRaw('CASE WHEN final_rank IS NULL THEN 1 ELSE 0 END')
            ->orderBy('final_rank')
            ->orderBy('contestant_id')
            ->get();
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

        if (
            $contest->category->type === 'individual'
            && ! $contest->isPhaseVerified($phase)
            && ! $contest->canVerifyPhase($phase)
        ) {
            abort(404, 'Blind-code stickers are not available before the previous phase is verified.');
        }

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
            'regenerated' => false,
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

    private function hasEncodedInCategory(Contest $contest, int $userId): bool
    {
        return $this->hasEncodedInCategoryId($contest->category_id, $userId);
    }

    private function hasEncodedInCategoryId(int $categoryId, int $userId): bool
    {
        $assignedAsJudge = Contest::query()
            ->where('category_id', $categoryId)
            ->whereHas('judges', fn ($query) => $query->where('judges.user_id', $userId))
            ->exists();

        if ($assignedAsJudge) {
            return true;
        }

        return JudgeScoreSheet::query()
            ->whereHas('judge', fn ($query) => $query->where('user_id', $userId))
            ->whereHas('contest', fn ($query) => $query->where('category_id', $categoryId))
            ->exists();
    }
}
