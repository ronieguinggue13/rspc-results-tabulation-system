<?php

namespace App\Http\Controllers;

use App\Models\Contest;
use App\Models\ContestCategory;
use App\Models\Division;
use App\Models\LearnerContestant;
use App\Models\LearnerEventHistory;
use App\Services\ContestantRegistrationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class LearnerContestantController extends Controller
{
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);
        $search = trim((string) ($validated['search'] ?? ''));
        $user = $request->user();
        $registrarOnly = $user->hasRole('registrar')
            && ! $user->hasAnyRole(['super_admin', 'RTWG_admin']);

        $learnersQuery = LearnerContestant::query()
            ->with(['eventHistories' => fn ($query) => $query
                ->orderByDesc('conference_name')
                ->orderBy('contest_name')]);

        if ($registrarOnly) {
            $learnersQuery->where(function ($query) use ($user): void {
                $query->whereHas('contestants.contest.registrars', fn ($registrars) => $registrars
                    ->where('users.id', $user->id))
                    ->orWhereHas('teamMembers.contestant.contest.registrars', fn ($registrars) => $registrars
                        ->where('users.id', $user->id));
            });
        }

        if ($search !== '') {
            $learnersQuery->where(function ($query) use ($search): void {
                $query->where('lrn', 'like', '%'.$search.'%')
                    ->orWhere('full_name', 'like', '%'.$search.'%')
                    ->orWhereHas('eventHistories', fn ($histories) => $histories
                        ->where('conference_name', 'like', '%'.$search.'%')
                        ->orWhere('contest_name', 'like', '%'.$search.'%'));
            });
        }

        $learners = $learnersQuery->orderBy('full_name')->paginate(20)->withQueryString();
        $contestsQuery = Contest::query()
            ->with('category')
            ->whereHas('category', fn ($category) => $category->where('type', 'individual'))
            ->whereNotIn('status', ['locked', 'published']);

        if ($registrarOnly) {
            $contestsQuery->whereHas('registrars', fn ($registrars) => $registrars
                ->where('users.id', $user->id));
        }

        $contests = $contestsQuery
            ->orderBy(ContestCategory::query()->select('name')
                ->whereColumn('contest_categories.id', 'contests.category_id'))
            ->orderBy('level')
            ->orderBy('language')
            ->get();
        $divisions = Division::query()->orderBy('code')->get();

        return view('admin.learners.index', compact('learners', 'contests', 'divisions', 'search'));
    }

    public function store(Request $request, ContestantRegistrationService $registrationService): RedirectResponse
    {
        $validated = $request->validate([
            'contest_id' => ['required', 'integer', Rule::exists('contests', 'id')],
            'division_id' => ['required', 'integer', Rule::exists('divisions', 'id')],
            'full_name' => ['required', 'string', 'max:255'],
            'lrn' => ['required', 'string', 'digits:12'],
            'conference_name' => ['required', 'string', 'max:255'],
            'gender' => ['nullable', 'string', 'max:30'],
            'school' => ['required', 'string', 'max:255'],
            'coach' => ['required', 'string', 'max:255'],
        ]);
        $contest = Contest::query()->with('category')->findOrFail($validated['contest_id']);

        if ($contest->category->type !== 'individual') {
            throw ValidationException::withMessages([
                'contest_id' => 'The learner dashboard registers individual contest entries only.',
            ]);
        }

        $contestant = $registrationService->register($contest, [
            ...$validated,
            'team_members' => [],
            'school_paper_name' => null,
            'station_name' => null,
        ]);

        return to_route('admin.learners.index')
            ->with('status', 'Learner registered. New registration ID: '.$contestant->registration_id);
    }

    public function addHistory(Request $request, LearnerContestant $learnerContestant): RedirectResponse
    {
        $this->ensureLearnerAccess($learnerContestant, $request);
        $validated = $request->validate([
            'conference_name' => ['required', 'string', 'max:255'],
            'contest_name' => ['required', 'string', 'max:255'],
        ]);

        $existing = $learnerContestant->eventHistories()
            ->where('conference_name', $validated['conference_name'])
            ->where('contest_name', $validated['contest_name'])
            ->first();

        if ($existing === null) {
            LearnerEventHistory::query()->create([
                'learner_contestant_id' => $learnerContestant->id,
                ...$validated,
                'source' => 'manual',
            ]);
        }

        return to_route('admin.learners.index')
            ->with('status', $existing === null
                ? 'Previous RSPC event added to learner history.'
                : 'That RSPC event is already in this learner history.');
    }

    private function ensureLearnerAccess(LearnerContestant $learner, Request $request): void
    {
        $user = $request->user();
        if (! $user->hasRole('registrar') || $user->hasAnyRole(['super_admin', 'RTWG_admin'])) {
            return;
        }

        $assignedEntryExists = $learner->contestants()
            ->whereHas('contest.registrars', fn ($registrars) => $registrars
                ->where('users.id', $user->id))
            ->exists()
            || $learner->teamMembers()
                ->whereHas('contestant.contest.registrars', fn ($registrars) => $registrars
                    ->where('users.id', $user->id))
                ->exists();

        abort_unless($assignedEntryExists, 404);
    }
}
