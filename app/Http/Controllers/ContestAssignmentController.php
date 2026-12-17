<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreContestAssignmentsRequest;
use App\Models\AuditLog;
use App\Models\Contest;
use App\Models\ContestCategory;
use App\Models\Judge;
use App\Models\User;
use App\Services\EventWideJudgeAssignmentService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class ContestAssignmentController extends Controller
{
    public function index(): View
    {
        return view('admin.assignments.index', [
            'contests' => Contest::query()
                ->with(['category', 'judges', 'registrars'])
                ->orderBy('category_id')
                ->orderBy('level')
                ->orderBy('language')
                ->get(),
            'judges' => Judge::query()->with('user')->orderBy('name')->get(),
            'eventWideJudgeIds' => Schema::hasTable('event_wide_judges')
                ? DB::table('event_wide_judges')->pluck('judge_id')->all()
                : [],
            'registrars' => User::role('registrar')->orderBy('name')->get(),
        ]);
    }

    public function assignEventWide(Request $request, EventWideJudgeAssignmentService $service): RedirectResponse
    {
        $validated = $request->validate([
            'judges' => ['required', 'array', 'min:1'],
            'judges.*' => ['required', 'integer', 'distinct', 'exists:judges,id'],
        ]);
        $result = $service->assign($validated['judges'], (int) $request->user()->id, (string) $request->ip());

        return back()->with('status', "Event-wide assignment saved: {$result['added']} phase assignment(s) added; {$result['skipped']} validated or locked phase assignment(s) skipped. Future contests will also be assigned.");
    }

    public function byEvent(Request $request): View
    {
        $validated = $request->validate([
            'category_id' => ['nullable', 'integer', 'exists:contest_categories,id'],
        ]);
        $category = isset($validated['category_id'])
            ? ContestCategory::query()->with([
                'contests' => fn ($query) => $query->orderBy('level')->orderBy('language'),
                'contests.judges',
                'contests.phaseVerifications',
            ])->findOrFail($validated['category_id'])
            : null;

        return view('admin.assignments.by-event', [
            'categories' => ContestCategory::query()->orderBy('type')->orderBy('name')->get(),
            'category' => $category,
            'judges' => Judge::query()->orderBy('name')->get(),
        ]);
    }

    public function assignByEvent(Request $request, ContestCategory $category, EventWideJudgeAssignmentService $service): RedirectResponse
    {
        $validated = $request->validate([
            'judges' => ['required', 'array', 'min:1'],
            'judges.*' => ['required', 'integer', 'distinct', 'exists:judges,id'],
        ]);
        $result = $service->assignToCategory($category, $validated['judges'], (int) $request->user()->id, (string) $request->ip());

        return redirect()->route('admin.assignments.by-event', ['category_id' => $category->id])
            ->with('status', "Event assignments saved: {$result['added']} phase assignment(s) added; {$result['skipped']} validated or locked phase assignment(s) skipped.");
    }

    public function stopEventWide(Request $request, Judge $judge, EventWideJudgeAssignmentService $service): RedirectResponse
    {
        if (! $service->stopFutureAssignments($judge, (int) $request->user()->id, (string) $request->ip())) {
            return back()->withErrors(['judges' => 'This judge does not have event-wide automatic assignment enabled.']);
        }

        return back()->with('status', "Automatic assignment for {$judge->name} stopped. Existing contest assignments were retained.");
    }

    public function update(
        StoreContestAssignmentsRequest $request,
        Contest $contest
    ): RedirectResponse {
        $validated = $request->validated();
        $judgeAssignments = collect($validated['judges'] ?? [])
            ->flatMap(fn (array $judgeIds, int|string $phase): array => collect($judgeIds)
                ->map(fn (int|string $judgeId): array => [
                    'judge_id' => (int) $judgeId,
                    'phase' => (int) $phase,
                ])
                ->all())
            ->values()
            ->all();
        $registrarIds = array_values(array_unique($validated['registrars'] ?? []));

        foreach ($judgeAssignments as $assignment) {
            $phase = (int) $assignment['phase'];

            if ($contest->category->type === 'individual' && ! in_array($phase, $contest->individualPhases(), true)) {
                throw ValidationException::withMessages([
                    'judges' => 'Select an enabled phase for this individual contest.',
                ]);
            }

            if ($contest->category->type !== 'individual' && $phase !== 0) {
                throw ValidationException::withMessages([
                    'judges' => 'Group and school-paper contests use the single non-phased assignment.',
                ]);
            }
        }

        DB::transaction(function () use ($contest, $judgeAssignments, $registrarIds, $request): void {
            $oldJudges = $contest->judges()
                ->get()
                ->map(fn (Judge $judge): array => [
                    'judge_id' => $judge->id,
                    'phase' => $judge->pivot->phase,
                ])
                ->all();
            $oldRegistrars = $contest->registrars()->pluck('users.id')->all();

            $contest->judges()->detach();

            foreach ($judgeAssignments as $assignment) {
                $phase = (int) $assignment['phase'];
                $contest->judges()->attach(
                    (int) $assignment['judge_id'],
                    ['phase' => $phase === 0 ? null : $phase]
                );
            }

            $contest->registrars()->sync($registrarIds);

            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'updated_contest_assignments',
                'model' => Contest::class,
                'model_id' => (string) $contest->id,
                'old' => ['judges' => $oldJudges, 'registrars' => $oldRegistrars],
                'new' => ['judges' => $judgeAssignments, 'registrars' => $registrarIds],
                'ip' => (string) $request->ip(),
            ]);
        });

        return back()->with('status', 'Contest assignments updated.');
    }

    public function unassignJudge(Request $request, Contest $contest, Judge $judge, int $phase): RedirectResponse
    {
        if ($contest->category->type === 'individual' && ! in_array($phase, $contest->individualPhases(), true)) {
            return back()->withErrors([
                'judges' => 'Individual contest judge assignments require a valid phase.',
            ]);
        }

        if ($contest->category->type !== 'individual' && $phase !== 0) {
            return back()->withErrors([
                'judges' => 'Group and school-paper judge assignments use the single non-phased assignment.',
            ]);
        }

        $assignmentPhase = $phase === 0 ? null : $phase;

        try {
            DB::transaction(function () use ($request, $contest, $judge, $assignmentPhase): void {
                $assignment = $contest->judges()
                    ->where('judges.id', $judge->id)
                    ->when(
                        $assignmentPhase === null,
                        fn ($query) => $query->whereNull('contest_judge.phase'),
                        fn ($query) => $query->where('contest_judge.phase', $assignmentPhase)
                    )
                    ->first();

                if (! $assignment) {
                    throw ValidationException::withMessages([
                        'judges' => 'This judge is not assigned to the selected contest phase.',
                    ]);
                }

                $pivotQuery = DB::table('contest_judge')
                    ->where('contest_id', $contest->id)
                    ->where('judge_id', $judge->id);

                if ($assignmentPhase === null) {
                    $pivotQuery->whereNull('phase');
                } else {
                    $pivotQuery->where('phase', $assignmentPhase);
                }

                if ($pivotQuery->delete() === 0) {
                    throw ValidationException::withMessages([
                        'judges' => 'This judge is not assigned to the selected contest phase.',
                    ]);
                }

                AuditLog::create([
                    'user_id' => $request->user()->id,
                    'action' => 'unassigned_judge_from_contest',
                    'model' => Contest::class,
                    'model_id' => (string) $contest->id,
                    'old' => [
                        'judge_id' => $judge->id,
                        'judge_name' => $judge->name,
                        'phase' => $assignmentPhase,
                    ],
                    'new' => null,
                    'ip' => (string) $request->ip(),
                ]);
            });
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        $phaseLabel = $assignmentPhase === null ? 'the contest' : "Phase {$assignmentPhase}";

        return back()->with('status', "{$judge->name} was unassigned from {$phaseLabel}.");
    }
}
