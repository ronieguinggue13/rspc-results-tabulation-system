<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreContestantRequest;
use App\Models\Contest;
use App\Models\Division;
use App\Models\PhaseCode;
use App\Services\Tabulation\PhaseCodeGenerator;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;

class ContestantRegistrationController extends Controller
{
    public function index(): View
    {
        $contests = Contest::query()
            ->with('category')
            ->withCount('contestants')
            ->orderBy('category_id')
            ->orderBy('level')
            ->orderBy('language')
            ->paginate(20);

        return view('admin.registrations.index', compact('contests'));
    }

    public function show(Contest $contest): View
    {
        $contest->load('category');
        $contestants = $contest->contestants()
            ->with(['division', 'teamMembers'])
            ->orderBy('division_id')
            ->orderBy('id')
            ->paginate(25);

        return view('admin.registrations.show', compact('contest', 'contestants'));
    }

    public function create(Contest $contest): View|RedirectResponse
    {
        $contest->load('category');

        if (in_array($contest->status, ['locked', 'published'], true)) {
            return redirect()
                ->route('admin.registrations.show', $contest)
                ->with('error', 'Registration is closed for locked or published contests.');
        }

        $divisions = Division::query()->orderBy('code')->get();

        return view('admin.registrations.create', compact('contest', 'divisions'));
    }

    public function store(
        StoreContestantRequest $request,
        Contest $contest,
        PhaseCodeGenerator $phaseCodeGenerator
    ): RedirectResponse {
        $validated = $request->validated();

        $contestant = DB::transaction(function () use ($validated, $contest, $phaseCodeGenerator) {
            $lockedContest = Contest::query()
                ->with('category')
                ->lockForUpdate()
                ->findOrFail($contest->id);

            if (in_array($lockedContest->status, ['locked', 'published'], true)) {
                throw ValidationException::withMessages([
                    'contest' => 'Registration is closed for locked or published contests.',
                ]);
            }

            $contestantCount = $lockedContest->contestants()->count();

            if ($contestantCount >= 60) {
                throw ValidationException::withMessages([
                    'division_id' => 'This contest has reached its 60-entry limit for blind phase codes.',
                ]);
            }

            $divisionEntries = $lockedContest->contestants()
                ->where('division_id', $validated['division_id']);

            if ($lockedContest->category->type === 'school_paper') {
                if ($divisionEntries->count() >= 5) {
                    throw ValidationException::withMessages([
                        'division_id' => 'A division may submit up to five entries in this school-paper section.',
                    ]);
                }
            } elseif ($divisionEntries->exists()) {
                throw ValidationException::withMessages([
                    'division_id' => 'This division already has an entry in this contest.',
                ]);
            }

            $contestant = $lockedContest->contestants()->create([
                'division_id' => $validated['division_id'],
                'full_name' => $validated['full_name'],
                'pen_name' => (string) Str::uuid(),
                'gender' => $validated['gender'] ?? null,
                'school' => $validated['school'],
                'coach' => $validated['coach'],
                'school_paper_name' => $validated['school_paper_name'] ?? null,
            ]);

            if ($lockedContest->category->type === 'group') {
                $contestant->teamMembers()->createMany($validated['team_members']);
            }

            $phaseCodes = $phaseCodeGenerator->generateForContest($lockedContest);
            $phaseOneCode = $phaseCodes->first(
                fn (PhaseCode $phaseCode): bool => $phaseCode->contestant_id === $contestant->id
                    && $phaseCode->phase === 1
            );

            if ($phaseOneCode === null) {
                throw new LogicException('A phase-one blind code was not generated for the registered entry.');
            }

            $contestant->pen_name = $phaseOneCode->code;
            $contestant->saveOrFail();

            return $contestant;
        });

        return to_route('admin.registrations.show', $contest)
            ->with('status', 'Registration saved. Blind code: '.$contestant->pen_name);
    }
}
