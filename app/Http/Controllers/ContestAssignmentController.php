<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreContestAssignmentsRequest;
use App\Models\AuditLog;
use App\Models\Contest;
use App\Models\ContestCategory;
use App\Models\Judge;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ContestAssignmentController extends Controller
{
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'group' => ['sometimes', 'nullable', Rule::in(['all', ...array_keys(ContestCategory::majorContestGroups())])],
            'contest_id' => ['sometimes', 'nullable', 'integer', Rule::exists('contests', 'id')],
        ]);
        $groupFilter = $validated['group'] ?? 'all';
        $selectedContestId = isset($validated['contest_id']) ? (int) $validated['contest_id'] : null;
        $contestQuery = Contest::query()
            ->with(['category', 'judges', 'registrars'])
            ->orderBy('category_id')
            ->orderBy('level')
            ->orderBy('language');

        if ($groupFilter !== 'all') {
            $contestQuery->whereHas('category', fn ($query) => $query->where('type', $groupFilter));
        }

        $contestOptions = $contestQuery->get();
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

        return view('admin.assignments.index', [
            'contests' => $contests,
            'contestOptions' => $contestOptions,
            'selectedContestId' => $selectedContestId,
            'judges' => Judge::query()->with('user')->orderBy('name')->get(),
            'registrars' => User::role('registrar')->orderBy('name')->get(),
            'groupFilter' => $groupFilter,
        ]);
    }

    public function update(
        StoreContestAssignmentsRequest $request,
        Contest $contest
    ): RedirectResponse {
        $validated = $request->validated();
        $judgeAssignments = collect($validated['judges'] ?? [])
            ->filter(fn (array $assignment): bool => isset($assignment['judge_id']))
            ->map(fn (array $assignment): array => [
                'judge_id' => (int) $assignment['judge_id'],
                'phase' => (int) ($assignment['phase'] ?? 0),
            ])
            ->unique(fn (array $assignment): string => $assignment['judge_id'].'-'.$assignment['phase'])
            ->values()
            ->all();
        $registrarIds = collect($validated['registrars'] ?? [])
            ->filter(fn ($registrarId): bool => $registrarId !== null && $registrarId !== '')
            ->map(fn ($registrarId): int => (int) $registrarId)
            ->unique()
            ->values()
            ->all();

        foreach ($judgeAssignments as $assignment) {
            $phase = (int) $assignment['phase'];

            if ($contest->category->type === 'individual' && ! in_array($phase, [1, 2, 3], true)) {
                throw ValidationException::withMessages([
                    'judges' => 'Individual contests require a Phase 1, 2, or 3 assignment.',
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
}
