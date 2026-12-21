<?php

namespace App\Http\Controllers;

use App\Exports\GroupRosterExport;
use App\Http\Requests\StoreContestantRequest;
use App\Http\Requests\StoreEnclosure1AImportRequest;
use App\Imports\Enclosure1AContestantImport;
use App\Models\AuditLog;
use App\Models\CoachSchool;
use App\Models\Contest;
use App\Models\Contestant;
use App\Models\ContestCategory;
use App\Models\Division;
use App\Models\JudgeScoreSheet;
use App\Models\LearnerContestant;
use App\Models\PhaseCode;
use App\Models\PrintLog;
use App\Models\RoleTaskOption;
use App\Models\SchoolOfficeOption;
use App\Models\TeamMember;
use App\Services\ContestantRegistrationService;
use App\Services\Enclosure1AContestantImportService;
use App\Services\Reports\ReportDataService;
use App\Services\Tabulation\PhaseCodeGenerator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ContestantRegistrationController extends Controller
{
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'contest_type' => ['nullable', Rule::in(array_keys(ContestCategory::majorContestGroups()))],
            'sort' => ['sometimes', Rule::in(['category', 'level', 'language', 'entries'])],
            'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
        ]);
        $search = trim((string) ($validated['search'] ?? ''));
        $sort = $validated['sort'] ?? 'category';
        $direction = $validated['direction'] ?? 'asc';
        $contestType = $validated['contest_type'] ?? '';

        $query = Contest::query()
            ->with('category')
            ->withCount('contestants');

        if ($contestType !== '') {
            $query->whereHas('category', fn ($category) => $category->where('type', $contestType));
        }

        if ($search !== '') {
            $query->where(function ($candidate) use ($search): void {
                $candidate->whereHas('category', fn ($category) => $category
                    ->where('name', 'like', '%'.$search.'%'))
                    ->orWhere('level', 'like', '%'.$search.'%')
                    ->orWhere('language', 'like', '%'.$search.'%');
            });
        }

        match ($sort) {
            'level' => $query->orderBy('level', $direction),
            'language' => $query->orderBy('language', $direction),
            'entries' => $query->orderBy('contestants_count', $direction),
            default => $query->orderBy(
                ContestCategory::query()->select('name')
                    ->whereColumn('contest_categories.id', 'contests.category_id'),
                $direction
            ),
        };
        $contests = $query->orderBy('contests.id')->paginate(20)->withQueryString();

        return view('admin.registrations.index', compact('contests', 'search', 'sort', 'direction', 'contestType'));
    }

    public function import(
        StoreEnclosure1AImportRequest $request,
        Enclosure1AContestantImportService $importService
    ): RedirectResponse {
        $import = new Enclosure1AContestantImport($importService);
        Excel::import($import, $request->file('file'));

        return to_route('admin.registrations.index')
            ->with('import_report', $import->report());
    }

    public function show(Request $request, Contest $contest): View
    {
        $contest->load('category');
        $validated = $request->validate([
            'sort' => ['sometimes', Rule::in($this->sortOptions($contest))],
            'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);
        $sort = $validated['sort'] ?? 'division';
        $direction = $validated['direction'] ?? 'asc';
        $search = trim((string) ($validated['search'] ?? ''));
        $query = $this->registrationListQuery($contest, $sort, $direction);

        if ($search !== '') {
            $query->where(function ($candidate) use ($search, $contest): void {
                $candidate->where('full_name', 'like', '%'.$search.'%')
                    ->orWhere('registration_id', 'like', '%'.$search.'%')
                    ->orWhere('school', 'like', '%'.$search.'%')
                    ->orWhere('coach', 'like', '%'.$search.'%')
                    ->orWhere('school_paper_name', 'like', '%'.$search.'%')
                    ->orWhere('school_head', 'like', '%'.$search.'%')
                    ->orWhere('station_name', 'like', '%'.$search.'%')
                    ->orWhere('pen_name', 'like', '%'.$search.'%')
                    ->orWhereHas('division', fn ($division) => $division
                        ->where('name', 'like', '%'.$search.'%')
                        ->orWhere('code', 'like', '%'.$search.'%'));
                if ($contest->category->type === 'group') {
                    $candidate->orWhereHas('phaseCodes', fn ($codes) => $codes
                        ->where('phase', 1)->where('code', 'like', '%'.$search.'%'));
                }
            });
        }

        $contestants = $query->paginate(25)->withQueryString();
        $noEntryDivisions = Division::query()
            ->whereDoesntHave('contestants', fn ($contestant) => $contestant
                ->where('contest_id', $contest->id))
            ->orderBy('code')
            ->get();

        return view('admin.registrations.show', compact(
            'contest',
            'contestants',
            'sort',
            'direction',
            'search',
            'noEntryDivisions'
        ));
    }

    public function printList(Request $request, Contest $contest): View
    {
        $contest->load('category');
        $validated = $request->validate([
            'sort' => ['sometimes', Rule::in($this->sortOptions($contest))],
            'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
        ]);
        $sort = $validated['sort'] ?? 'division';
        $direction = $validated['direction'] ?? 'asc';
        $contestants = $this->registrationListQuery($contest, $sort, $direction)->get();
        $user = $request->user();
        $printLog = PrintLog::query()->create([
            'contest_id' => $contest->id,
            'user_id' => $user?->id,
            'account_name' => $user?->name ?? 'Unknown account',
            'document_type' => 'registration_sheet',
            'contest_status' => $contest->status,
            'generated_at' => now(),
        ]);

        return view('admin.registrations.print', [
            'sheets' => [['contest' => $contest, 'contestants' => $contestants, 'printLog' => $printLog]],
            'phase' => null,
            'skipped' => collect(),
        ]);
    }

    public function printPhaseCodes(Request $request, Contest $contest): View
    {
        $contest->load('category');
        $this->ensureRegistrarAssigned($contest);

        $validated = $request->validate([
            'phase' => ['required', 'integer', Rule::in($contest->phaseCodePhases())],
        ]);
        $phase = (int) $validated['phase'];
        $this->ensurePhaseCodeAvailable($contest, $phase);

        return $this->phaseCodesView($request, $contest, $phase);
    }

    public function regeneratePhaseCodes(
        Request $request,
        Contest $contest,
        PhaseCodeGenerator $phaseCodeGenerator
    ): View {
        $contest->load('category');
        $this->ensureRegistrarAssigned($contest);

        $validated = $request->validate([
            'phase' => ['required', 'integer', Rule::in($contest->phaseCodePhases())],
        ]);
        $phase = (int) $validated['phase'];
        $this->ensurePhaseCodeAvailable($contest, $phase);

        DB::transaction(function () use ($contest, $phase, $request, $phaseCodeGenerator): void {
            $previousCodeCount = $contest->phaseCodes()->where('phase', $phase)->count();
            $newCodes = $phaseCodeGenerator->regeneratePhaseForContest($contest, $phase);

            AuditLog::query()->create([
                'user_id' => $request->user()?->id,
                'action' => 'reassigned_phase_blind_codes',
                'model' => Contest::class,
                'model_id' => (string) $contest->id,
                'old' => [
                    'phase' => $phase,
                    'code_count' => $previousCodeCount,
                ],
                'new' => [
                    'phase' => $phase,
                    'code_count' => $newCodes->count(),
                ],
                'ip' => (string) $request->ip(),
            ]);
        });

        return $this->phaseCodesView($request, $contest, $phase, true);
    }

    public function printBatch(Request $request): View
    {
        $validated = $request->validate([
            'contest_type' => ['required', Rule::in(array_keys(ContestCategory::majorContestGroups()))],
            'phase' => ['required', 'integer', Rule::in([1, 2, 3])],
            'category_name' => ['sometimes', 'nullable', 'string', Rule::in([
                'TV Script Writing & Broadcasting',
                'Radio Script Writing & Broadcasting',
                'Online Publishing',
                'Collaborative Desktop Publishing',
            ])],
        ]);
        $phase = (int) $validated['phase'];
        $contestType = $validated['contest_type'];
        $categoryName = $validated['category_name'] ?? null;

        if ($contestType !== 'individual' && $phase !== 1) {
            throw ValidationException::withMessages([
                'phase' => 'Group and school paper contests have only Phase 1.',
            ]);
        }
        if ($categoryName !== null && $contestType !== 'group') {
            throw ValidationException::withMessages([
                'category_name' => 'Event-specific registration lists require Group Contests.',
            ]);
        }

        $user = $request->user();
        $query = Contest::query()
            ->with('category')
            ->whereHas('category', fn ($category) => $category->where('type', $contestType));
        if ($contestType === 'individual' && $phase > 1) {
            $query->whereHas('category', fn ($category) => $category->where('name', '!=', 'Mobile Journalism'));
        }
        if ($categoryName !== null) {
            $query->whereHas('category', fn ($category) => $category->where('name', $categoryName));
        }

        if ($user->hasRole('registrar') && ! $user->hasAnyRole(['super_admin', 'RTWG_admin'])) {
            $query->whereHas('registrars', fn ($registrar) => $registrar->where('users.id', $user->id));
        }

        $contests = $query
            ->orderBy(ContestCategory::query()->select('name')
                ->whereColumn('contest_categories.id', 'contests.category_id'))
            ->orderBy('level')
            ->orderBy('language')
            ->orderBy('id')
            ->get();
        $generatedAt = now();

        $sheets = DB::transaction(function () use ($contests, $phase, $user, $generatedAt): array {
            $sheets = [];
            foreach ($contests as $contest) {
                $contestants = $this->registrationListQuery($contest, 'division', 'asc')
                    ->with(['phaseCodes' => fn ($query) => $query->where('phase', $phase)])
                    ->get();
                $printLog = PrintLog::query()->create([
                    'contest_id' => $contest->id,
                    'user_id' => $user->id,
                    'account_name' => $user->name,
                    'document_type' => 'registration_sheet',
                    'contest_status' => $contest->status,
                    'generated_at' => $generatedAt,
                ]);
                $sheets[] = compact('contest', 'contestants', 'printLog');
            }

            return $sheets;
        });

        return view('admin.registrations.print', compact('sheets', 'phase'));
    }

    public function printIndividualBlindCodes(Request $request): View
    {
        $validated = $request->validate([
            'phase' => ['required', 'integer', Rule::in([1, 2, 3])],
        ]);

        return $this->printBlindCodesBatch($request, 'individual', (int) $validated['phase']);
    }

    public function printGroupBlindCodes(Request $request): View
    {
        return $this->printBlindCodesBatch($request, 'group', 1);
    }

    private function printBlindCodesBatch(Request $request, string $contestType, int $phase): View
    {
        $user = $request->user();

        $query = Contest::query()
            ->with('category')
            ->whereHas('category', fn ($category) => $category->where('type', $contestType));
        if ($contestType === 'individual' && $phase > 1) {
            $query->whereHas('category', fn ($category) => $category->where('name', '!=', 'Mobile Journalism'));
        }

        if ($user->hasRole('registrar') && ! $user->hasAnyRole(['super_admin', 'RTWG_admin'])) {
            $query->whereHas('registrars', fn ($registrar) => $registrar->where('users.id', $user->id));
        }

        $contests = $query
            ->orderBy(ContestCategory::query()->select('name')
                ->whereColumn('contest_categories.id', 'contests.category_id'))
            ->orderBy('level')
            ->orderBy('language')
            ->orderBy('id')
            ->get();
        $generatedAt = now();

        $sheets = DB::transaction(function () use ($contests, $phase, $user, $generatedAt): array {
            $sheets = [];
            foreach ($contests as $contest) {
                $codes = $contest->phaseCodes()
                    ->join('contestants', 'contestants.id', '=', 'phase_codes.contestant_id')
                    ->join('divisions', 'divisions.id', '=', 'contestants.division_id')
                    ->where('phase_codes.phase', $phase)
                    ->where('contestants.full_name', '!=', 'NO ENTRY')
                    ->orderBy('divisions.name')
                    ->orderBy('divisions.code')
                    ->orderBy('phase_codes.suffix')
                    ->orderBy('phase_codes.id')
                    ->get(['phase_codes.*']);
                PrintLog::query()->create([
                    'contest_id' => $contest->id,
                    'user_id' => $user->id,
                    'account_name' => $user->name,
                    'document_type' => 'registration_sheet',
                    'contest_status' => $contest->status,
                    'generated_at' => $generatedAt,
                ]);
                $sheets[] = compact('contest', 'codes');
            }

            return $sheets;
        });

        return view('admin.registrations.print-blind-codes', compact('sheets', 'phase', 'contestType'));
    }

    public function exportGroupRoster(Contest $contest): BinaryFileResponse
    {
        $contest->load('category');
        $this->ensureRegistrarAssigned($contest);
        abort_unless($contest->category->type === 'group', 404);

        return Excel::download(
            new GroupRosterExport($contest),
            "group-roster-contest-{$contest->id}.xlsx"
        );
    }

    public function create(Contest $contest, ReportDataService $reports): View|RedirectResponse
    {
        $contest->load('category');

        if (in_array($contest->status, ['locked', 'published'], true)) {
            return redirect()
                ->route('admin.registrations.show', $contest)
                ->with('error', 'Registration is closed for locked or published contests.');
        }

        $divisions = Division::query()->orderBy('code')->get();
        $conferenceName = old('conference_name', '');
        $teamMembers = [[
            'name' => '',
            'role' => '',
            'gender' => '',
            'school' => '',
            'lrn' => '',
        ]];

        $registrationSuggestions = $contest->category->type === 'school_paper'
            ? $this->registrationSuggestions($reports)
            : null;
        $learnerProfiles = $this->availableLearnerProfiles();
        $coachSuggestions = CoachSchool::query()->orderBy('name')->pluck('name');
        $roleSuggestions = RoleTaskOption::query()->orderBy('name')->pluck('name');
        $schoolSuggestions = SchoolOfficeOption::query()->orderBy('name')->pluck('name');

        return view('admin.registrations.create', compact('contest', 'divisions', 'teamMembers', 'conferenceName', 'registrationSuggestions', 'learnerProfiles', 'coachSuggestions', 'roleSuggestions', 'schoolSuggestions'));
    }

    public function edit(Contest $contest, Contestant $contestant, ReportDataService $reports): View|RedirectResponse
    {
        $contest->load('category');

        if (in_array($contest->status, ['locked', 'published'], true)) {
            return redirect()
                ->route('admin.registrations.show', $contest)
                ->with('error', 'Registration is closed for locked or published contests.');
        }

        $contestant = $contest->contestants()
            ->with(['teamMembers.learnerContestant', 'learnerContestant'])
            ->findOrFail($contestant->id);
        $divisions = Division::query()->orderBy('code')->get();
        $conferenceName = old('conference_name', $contestant->conference_name ?? '');
        $teamMembers = $contestant->teamMembers
            ->map(fn ($member): array => [
                'id' => $member->id,
                'name' => $member->name,
                'role' => $member->role,
                'gender' => $member->gender ?? $contestant->gender ?? '',
                'school' => $member->school ?: $contestant->school,
                'lrn' => $member->learnerContestant?->lrn ?? '',
            ])
            ->all();

        if ($teamMembers === [] && $contest->category->type === 'group') {
            $teamMembers = [[
                'name' => '',
                'role' => '',
                'gender' => '',
                'school' => $contestant->school,
                'lrn' => '',
            ]];
        }

        $registrationSuggestions = $contest->category->type === 'school_paper'
            ? $this->registrationSuggestions($reports)
            : null;
        $learnerProfiles = $this->availableLearnerProfiles();
        $coachSuggestions = CoachSchool::query()->orderBy('name')->pluck('name');
        $roleSuggestions = RoleTaskOption::query()->orderBy('name')->pluck('name');
        $schoolSuggestions = SchoolOfficeOption::query()->orderBy('name')->pluck('name');

        return view('admin.registrations.create', compact('contest', 'contestant', 'divisions', 'teamMembers', 'conferenceName', 'registrationSuggestions', 'learnerProfiles', 'coachSuggestions', 'roleSuggestions', 'schoolSuggestions'));
    }

    private function availableLearnerProfiles(): Collection
    {
        $user = Auth::user();

        return LearnerContestant::query()
            ->when($user->hasRole('registrar') && ! $user->hasAnyRole(['super_admin', 'RTWG_admin']), function ($query) use ($user): void {
                $query->where(function ($learners) use ($user): void {
                    $learners->where(fn ($unused) => $unused->doesntHave('contestants')->doesntHave('teamMembers'))
                        ->orWhereHas('contestants.contest.registrars', fn ($registrars) => $registrars->where('users.id', $user->id))
                        ->orWhereHas('teamMembers.contestant.contest.registrars', fn ($registrars) => $registrars->where('users.id', $user->id));
                });
            })
            ->orderBy('full_name')->get(['id', 'full_name', 'lrn', 'academy_number']);
    }

    private function registrationSuggestions(ReportDataService $reports): array
    {
        $masterlists = $reports->editableMasterlists();
        $names = static fn (array $entries) => collect($entries)
            ->pluck('name')
            ->map(fn ($name) => trim((string) $name))
            ->filter(fn ($name) => $name !== '')
            ->unique(fn ($name) => mb_strtolower($name))
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();

        $paperDetails = Contestant::query()
            ->where('full_name', '!=', 'NO ENTRY')
            ->whereNotNull('school_paper_name')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get(['school_paper_name', 'division_id', 'school', 'school_head', 'coach'])
            ->filter(fn (Contestant $entry): bool => trim($entry->school_paper_name) !== '')
            ->unique(fn (Contestant $entry): string => mb_strtolower(trim($entry->school_paper_name)))
            ->map(fn (Contestant $entry): array => [
                'name' => trim($entry->school_paper_name),
                'division_id' => $entry->division_id,
                'school' => trim($entry->school),
                'school_head' => $entry->school_head ?? '',
                'coach' => $entry->coach,
            ])
            ->values()
            ->all();

        return [
            'schools' => $names($masterlists['schools']),
            'coaches' => $names($masterlists['coaches']),
            'papers' => $names($masterlists['school_papers']),
            'paper_details' => $paperDetails,
        ];
    }

    public function store(
        StoreContestantRequest $request,
        Contest $contest,
        ContestantRegistrationService $registrationService
    ): RedirectResponse {
        if ($contest->category->type === 'school_paper') {
            $result = $registrationService->registerSchoolPaper($contest, $request->validated());

            return to_route('admin.registrations.show', $contest)
                ->with('status', count($result['created']).' school-paper event(s) registered. Blind code: '.$result['entry']->pen_name)
                ->with('school_paper_skipped', $result['skipped']);
        }

        $contestant = $registrationService->register($contest, $request->validated());

        return to_route('admin.registrations.show', $contest)
            ->with('status', 'Registration saved. Blind code: '.$contestant->pen_name);
    }

    public function update(
        StoreContestantRequest $request,
        Contest $contest,
        Contestant $contestant,
        ContestantRegistrationService $registrationService
    ): RedirectResponse {
        $contestant = $registrationService->update($contest, $contestant, $request->validated());

        return to_route('admin.registrations.show', $contest)
            ->with('status', 'Registration updated. Blind code remains: '.$contestant->pen_name);
    }

    public function markNoEntry(
        Contest $contest,
        Division $division,
        ContestantRegistrationService $registrationService
    ): RedirectResponse {
        $registrationService->markNoEntry($contest, $division);

        return to_route('admin.registrations.show', $contest)
            ->with('status', 'Division '.$division->code.' set to NO ENTRY.');
    }

    public function markContestantAbsent(
        Request $request,
        Contest $contest,
        Contestant $contestant,
        ContestantRegistrationService $registrationService
    ): RedirectResponse {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
        ]);
        $registrationService->markContestantAbsent($contest, $contestant, trim($validated['reason']));

        return to_route('admin.registrations.show', $contest)
            ->with('status', $contestant->full_name.' marked absent.');
    }

    public function markTeamMemberAbsent(
        Request $request,
        Contest $contest,
        Contestant $contestant,
        TeamMember $teamMember,
        ContestantRegistrationService $registrationService
    ): RedirectResponse {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
        ]);
        $registrationService->markTeamMemberAbsent(
            $contest,
            $contestant,
            $teamMember,
            trim($validated['reason'])
        );

        return to_route('admin.registrations.show', $contest)
            ->with('status', $teamMember->name.' marked absent.');
    }

    public function disqualifyAndMarkNoEntry(
        Contest $contest,
        Contestant $contestant,
        ContestantRegistrationService $registrationService
    ): RedirectResponse {
        $registrationService->disqualifyAndMarkNoEntry($contest, $contestant);

        return to_route('admin.registrations.show', $contest)
            ->with('status', $contestant->full_name.' disqualified and division marked NO ENTRY.');
    }

    public function removeDisqualifiedForReplacement(
        Request $request,
        Contest $contest,
        Contestant $contestant,
        ContestantRegistrationService $registrationService
    ): RedirectResponse {
        $validated = $request->validate([
            'regional_director_letter_submitted' => ['required', 'accepted'],
        ]);
        $registrationService->removeDisqualifiedForReplacement(
            $contest,
            $contestant,
            (bool) $validated['regional_director_letter_submitted']
        );

        return to_route('admin.registrations.show', $contest)
            ->with('status', $contestant->full_name.' removed for replacement; the signed Regional Director letter was confirmed.');
    }

    public function destroy(
        Contest $contest,
        Contestant $contestant,
        ContestantRegistrationService $registrationService
    ): RedirectResponse {
        $registrationService->delete($contest, $contestant);

        return to_route('admin.registrations.show', $contest)
            ->with('status', 'Registration entry removed.');
    }

    public function clearSelectedEntries(
        Request $request,
        Contest $contest,
        ContestantRegistrationService $registrationService
    ): RedirectResponse {
        $validated = $request->validate([
            'contestants' => ['required', 'array', 'min:1', 'max:200'],
            'contestants.*' => ['required', 'integer', 'distinct', 'exists:contestants,id'],
        ]);
        $contestants = $contest->contestants()
            ->whereIn('id', array_map('intval', $validated['contestants']))
            ->get();

        if ($contestants->count() !== count($validated['contestants'])) {
            throw ValidationException::withMessages([
                'contestants' => 'One or more selected entries do not belong to this contest.',
            ]);
        }

        DB::transaction(function () use ($contest, $contestants, $registrationService): void {
            foreach ($contestants as $contestant) {
                $registrationService->delete($contest, $contestant);
            }
        });

        return to_route('admin.registrations.show', $contest)
            ->with('status', $contestants->count().' selected registration(s) removed.');
    }

    public function clear(Contest $contest): RedirectResponse
    {
        $blockedReason = DB::transaction(function () use ($contest): ?string {
            $lockedContest = Contest::query()
                ->whereKey($contest->id)
                ->lockForUpdate()
                ->firstOrFail();
            $this->ensureRegistrarAssigned($lockedContest);

            if (($reason = $this->clearBlockedReason($lockedContest)) !== null) {
                return $reason;
            }

            $this->clearContestEntries($lockedContest);

            return null;
        });

        if ($blockedReason !== null) {
            return back()->with('error', $blockedReason);
        }

        return to_route('admin.registrations.show', $contest)
            ->with('status', 'All entries for this contest have been cleared.');
    }

    public function clearSelected(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'contests' => ['required', 'array', 'min:1', 'max:100'],
            'contests.*' => ['required', 'integer', 'distinct', 'exists:contests,id'],
        ]);
        $contestIds = array_map('intval', $validated['contests']);

        $blockedReason = DB::transaction(function () use ($contestIds): ?string {
            $contests = Contest::query()
                ->whereIn('id', $contestIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($contests as $contest) {
                $this->ensureRegistrarAssigned($contest);

                if (($reason = $this->clearBlockedReason($contest)) !== null) {
                    return $contest->category->name.' ('.$contest->level.' / '.$contest->language.'): '.$reason;
                }
            }

            foreach ($contests as $contest) {
                $this->clearContestEntries($contest);
            }

            return null;
        });

        if ($blockedReason !== null) {
            return back()->with('error', 'No contests were cleared. '.$blockedReason);
        }

        return to_route('admin.registrations.index')
            ->with('status', count($contestIds).' contest(s) cleared successfully.');
    }

    private function clearBlockedReason(Contest $contest): ?string
    {
        if (in_array($contest->status, ['locked', 'published'], true)) {
            return 'Entries cannot be cleared from a locked or published contest.';
        }

        if (
            $contest->scores()->exists()
            || $contest->phaseResults()->exists()
            || $contest->finalResults()->exists()
            || $contest->timeRecords()->exists()
            || $contest->phaseVerifications()->exists()
            || $contest->overallPoints()->exists()
            || JudgeScoreSheet::query()->where('contest_id', $contest->id)->exists()
            || $contest->contestants()->whereHas('schoolPaperOffenses')->exists()
        ) {
            return 'Entries cannot be cleared after scoring or validation activity has started.';
        }

        return null;
    }

    private function clearContestEntries(Contest $contest): void
    {
        $contest->contestants()->delete();
        $contest->update([
            'status' => 'draft',
            'validator_confirmed_at' => null,
            'validator_confirmed_by' => null,
        ]);
    }

    private function registrationListQuery(Contest $contest, string $sort, string $direction)
    {
        $query = $contest->contestants()->with([
            'division',
            'phaseCodes' => fn ($query) => $query->where('phase', 1),
            'absentBy',
            'teamMembers.absentBy',
        ]);

        if ($sort === 'division') {
            $query->orderBy(
                Division::query()
                    ->select('name')
                    ->whereColumn('divisions.id', 'contestants.division_id'),
                $direction
            );
        } elseif ($sort === 'code' && $contest->category->type === 'group') {
            $phaseCode = PhaseCode::query()->select('code')
                ->whereColumn('contestant_id', 'contestants.id')
                ->where('phase', 1)
                ->limit(1);
            $query->orderByRaw(
                'COALESCE(('.$phaseCode->toSql().'), contestants.pen_name) '.$direction,
                $phaseCode->getBindings()
            );
        } else {
            $column = match ($sort) {
                'registration' => 'registration_id',
                'entry' => 'full_name',
                'school' => 'school',
                'coach' => 'coach',
                'paper' => 'school_paper_name',
                'school_head' => 'school_head',
                'station' => 'station_name',
                'code' => 'pen_name',
            };
            $query->orderBy($column, $direction);
        }

        return $query->orderBy('contestants.id');
    }

    private function ensurePhaseCodeAvailable(Contest $contest, int $phase): void
    {
        $allowed = $contest->category->type === 'individual'
            ? $contest->canPrintPhaseCodes($phase)
            : in_array($contest->category->type, ['group', 'school_paper'], true) && $phase === 1;

        abort_unless($allowed, 404, 'Phase codes are not available for this contest phase.');
    }

    private function phaseCodesView(
        Request $request,
        Contest $contest,
        int $phase,
        bool $regenerated = false
    ): View {
        $codes = $contest->phaseCodes()
            ->join('contestants', 'contestants.id', '=', 'phase_codes.contestant_id')
            ->join('divisions', 'divisions.id', '=', 'contestants.division_id')
            ->where('phase_codes.phase', $phase)
            ->where('contestants.full_name', '!=', 'NO ENTRY')
            ->orderBy('divisions.name')
            ->orderBy('divisions.code')
            ->orderBy('phase_codes.suffix')
            ->orderBy('phase_codes.id')
            ->get(['phase_codes.*']);

        $user = $request->user();
        PrintLog::query()->create([
            'contest_id' => $contest->id,
            'user_id' => $user?->id,
            'account_name' => $user?->name ?? 'Unknown account',
            'document_type' => 'registration_sheet',
            'contest_status' => $contest->status,
            'generated_at' => now(),
        ]);

        return view('validator.blind-codes', compact('contest', 'phase', 'codes', 'regenerated'));
    }

    private function sortOptions(Contest $contest): array
    {
        return $contest->category->usesStationName()
            ? ['division', 'registration', 'entry', 'school', 'coach', 'station', 'code']
            : ['division', 'registration', 'entry', 'school', 'coach', 'paper', 'school_head', 'code'];
    }

    private function ensureRegistrarAssigned(Contest $contest): void
    {
        $user = Auth::user();

        if (
            $user
            && $user->hasRole('registrar')
            && ! $user->hasAnyRole(['super_admin', 'RTWG_admin'])
            && ! $contest->registrars()->where('users.id', $user->id)->exists()
        ) {
            throw ValidationException::withMessages([
                'contest' => 'This registrar is not assigned to the contest.',
            ]);
        }
    }
}
