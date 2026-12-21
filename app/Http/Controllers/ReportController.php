<?php

namespace App\Http\Controllers;

use App\Exports\CertificatesExport;
use App\Exports\CliniquingExport;
use App\Exports\DivisionResultsExport;
use App\Exports\JudgeScoreSheetExport;
use App\Exports\OfficialResultsExport;
use App\Exports\OverallStandingsExport;
use App\Models\AcademyTwg;
use App\Models\AcademyLearnerFlag;
use App\Models\AnnouncedRankOverride;
use App\Models\AuditLog;
use App\Models\CoachEntryIdentity;
use App\Models\CoachSchool;
use App\Models\Contest;
use App\Models\Contestant;
use App\Models\ContestCategory;
use App\Models\Division;
use App\Models\Judge;
use App\Models\LearnerContestant;
use App\Models\PrintLog;
use App\Models\RoleTaskOption;
use App\Models\SchoolOfficeOption;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\AutomaticLearnerSelectionService;
use App\Services\AcademyAttendanceService;
use App\Services\CliniquingLearnersService;
use App\Services\Reports\ReportDataService;
use App\Support\CoachList;
use App\Support\RoleTaskList;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportController extends Controller
{
    public function __construct(
        private readonly CliniquingLearnersService $cliniquing,
        private readonly AcademyAttendanceService $academyAttendance,
    ) {}

    public function topFive(AutomaticLearnerSelectionService $automaticSelections): View
    {
        $rankedContests = $this->rankedContests();
        $selections = $automaticSelections->forContests($rankedContests);
        $contests = $rankedContests
            ->filter(fn (Contest $contest): bool => $contest->finalResults->contains(fn ($result): bool => $result->final_rank <= 5));

        return view('reports.top-five', [
            'contests' => $contests,
            'automaticSelections' => $selections,
            'automaticQualifiers' => $selections['qualifiers'],
        ]);
    }

    public function memoReady(Request $request, AutomaticLearnerSelectionService $automaticSelections): View
    {
        $validated = $request->validate([
            'range' => ['nullable', Rule::in(['top1', 'top3-5', 'top5'])],
            'sort' => ['nullable', Rule::in(['category', 'level-medium'])],
        ]);
        $range = $validated['range'] ?? 'top1';
        $sort = $validated['sort'] ?? 'level-medium';
        $limits = match ($range) {
            'top1' => ['individual' => 1, 'group' => 1],
            'top3-5' => ['individual' => 3, 'group' => 5],
            'top5' => ['individual' => 5, 'group' => 5],
        };
        $rankedContests = $this->rankedContests();
        $automatic = $automaticSelections->forContests($rankedContests);
        $contests = $rankedContests
            ->filter(fn (Contest $contest): bool => in_array($contest->category->type, ['individual', 'group'], true)
                && $contest->finalResults->contains(fn ($result): bool => $result->final_rank <= $limits[$contest->category->type]))
            ->sortBy($sort === 'category'
                ? [['category.name', 'asc'], ['level', 'asc'], ['language', 'asc'], ['id', 'asc']]
                : [['level', 'asc'], ['language', 'asc'], ['category.name', 'asc'], ['id', 'asc']]);

        return view('reports.memo-ready', compact('contests', 'limits', 'automatic', 'range', 'sort'));
    }

    public function nationalQualifiers(AutomaticLearnerSelectionService $automaticSelections): View
    {
        $contests = $this->rankedContests();
        $automatic = $automaticSelections->forContests($contests);
        $learners = collect();
        foreach ($automatic['qualifiers'] as $row) {
            $learner = $row['learner'];
            $row['contestant']->loadMissing(['division', 'announcedRankOverride', 'finalResult']);
            $key = ($learner instanceof TeamMember ? 'member-' : 'contestant-').$learner->id;
            $learners->put($key, [
                'contest' => $row['contest'], 'entry' => $row['contestant'],
                'learner' => $learner, 'result' => $row['contestant']->finalResult,
            ]);
        }
        foreach ($contests as $contest) {
            foreach ($contest->finalResults as $result) {
                $entry = $result->contestant;
                if ($contest->category->type === 'individual' && ! $entry->is_excluded_from_national_qualifiers && $entry->is_national_qualifier) {
                    $learners->put('contestant-'.$entry->id, compact('contest', 'entry', 'result') + ['learner' => $entry]);
                } elseif ($contest->category->type === 'group') {
                    foreach ($entry->teamMembers->where('is_national_qualifier', true)->where('is_excluded_from_national_qualifiers', false) as $member) {
                        $learners->put('member-'.$member->id, compact('contest', 'entry', 'result') + ['learner' => $member]);
                    }
                }
            }
        }

        $excluded = collect();
        if (auth()->user()->hasRole('super_admin')) {
            $individuals = Contestant::query()->where('is_excluded_from_national_qualifiers', true)
                ->whereHas('contest.category', fn ($query) => $query->where('type', 'individual'))
                ->with(['contest.category', 'division'])->get();
            foreach ($individuals as $entry) {
                $excluded->push(['contest' => $entry->contest, 'entry' => $entry, 'learner' => $entry]);
            }
            $members = TeamMember::query()->where('is_excluded_from_national_qualifiers', true)
                ->whereHas('contestant.contest.category', fn ($query) => $query->where('type', 'group'))
                ->with(['contestant.contest.category', 'contestant.division'])->get();
            foreach ($members as $member) {
                $excluded->push(['contest' => $member->contestant->contest, 'entry' => $member->contestant, 'learner' => $member]);
            }
        }

        return view('reports.national-qualifiers', ['learners' => $learners->values(), 'excluded' => $excluded]);
    }

    public function updateQualifierExclusion(Request $request, Contest $contest, Contestant $contestant, AutomaticLearnerSelectionService $automaticSelections, ?TeamMember $teamMember = null): RedirectResponse|Response
    {
        abort_unless($contestant->contest_id === $contest->id, 404);
        abort_unless(
            ($contest->category->type === 'individual' && $teamMember === null)
            || ($contest->category->type === 'group' && $teamMember !== null && $teamMember->contestant_id === $contestant->id),
            404
        );
        $validated = $request->validate(['is_excluded_from_national_qualifiers' => ['required', 'boolean']]);
        $learner = $teamMember ?? $contestant;
        if ((bool) $validated['is_excluded_from_national_qualifiers'] && ! $learner->is_excluded_from_national_qualifiers) {
            $automatic = $automaticSelections->forContest($contest);
            $isAutomatic = $teamMember
                ? isset($automatic['team_members'][$contest->id][$teamMember->id])
                : isset($automatic['contestants'][$contest->id][$contestant->id]);
            $isManual = $learner->is_national_qualifier && $contestant->full_name !== 'NO ENTRY'
                && $contestant->finalResult()->where('is_disqualified', false)->where('final_rank', '>', 0)->exists();
            abort_unless($isAutomatic || $isManual, 422, 'Only current national qualifiers can be removed.');
        }
        DB::transaction(function () use ($request, $learner, $validated): void {
            $old = $learner->is_excluded_from_national_qualifiers;
            $learner->update($validated);
            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'updated_national_qualifier_exclusion',
                'model' => $learner::class,
                'model_id' => $learner->id,
                'old' => ['is_excluded_from_national_qualifiers' => $old],
                'new' => ['is_excluded_from_national_qualifiers' => $learner->is_excluded_from_national_qualifiers],
                'ip' => (string) $request->ip(),
            ]);
        });

        if ($request->header('X-Batch-Checkbox-Save') === '1') {
            return response()->noContent();
        }

        return to_route('admin.reports.national-qualifiers')->with('status', $learner->is_excluded_from_national_qualifiers
            ? 'Learner removed from the national qualifier and cliniquing lists.'
            : 'Removal cleared. The learner will appear again when eligible or selected.');
    }

    public function cliniquing(Request $request, AutomaticLearnerSelectionService $automaticSelections): View
    {
        return view('reports.cliniquing', [
            'learners' => $this->cliniquingLearners($automaticSelections),
            'attendance' => $request->boolean('attendance'),
        ]);
    }

    public function cliniquingExcel(Request $request, AutomaticLearnerSelectionService $automaticSelections): BinaryFileResponse
    {
        $attendance = $request->boolean('attendance');

        return Excel::download(
            new CliniquingExport($this->cliniquingLearners($automaticSelections), $attendance),
            $attendance ? 'cliniquing-attendance.xlsx' : 'cliniquing-list.xlsx',
            null,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        );
    }

    private function cliniquingLearners(AutomaticLearnerSelectionService $automaticSelections): Collection
    {
        return $this->cliniquing->learners($automaticSelections);
    }

    private function rankedContests(): Collection
    {
        return $this->cliniquing->rankedContests();
    }

    public function index(ReportDataService $reports): View
    {
        return view('admin.reports.index', [
            'contests' => Contest::query()->with(['category'])->orderBy('category_id')->get(),
            'divisions' => Division::query()->orderBy('code')->get(),
            'schoolReport' => $reports->schoolReport(),
            'printLogs' => PrintLog::query()
                ->with(['contest.category', 'user'])
                ->latest('generated_at')
                ->limit(100)
                ->get(),
        ]);
    }

    public function masterlists(Request $request, ReportDataService $reports): View
    {
        $validated = $request->validate([
            'role_category_id' => ['nullable', 'integer', Rule::exists('contest_categories', 'id')->where('type', 'group')],
        ]);
        $roleCategoryId = isset($validated['role_category_id']) ? (int) $validated['role_category_id'] : null;

        return view('admin.reports.masterlists', [
            'masterlists' => $reports->editableMasterlists($roleCategoryId),
            'roleCategories' => ContestCategory::query()->where('type', 'group')->orderBy('name')->get(),
            'roleCategoryId' => $roleCategoryId,
            'unusedLearners' => LearnerContestant::query()->doesntHave('contestants')->doesntHave('teamMembers')
                ->doesntHave('eventHistories')->orderBy('full_name')->get(),
        ]);
    }

    public function mergeRoles(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'roles' => ['required', 'array', 'min:2', 'max:100'],
            'roles.*' => ['required', 'string', 'max:255', 'not_regex:/,/', 'distinct:ignore_case'],
            'canonical_name' => ['required', 'string', 'max:255', 'not_regex:/,/'],
            'role_category_id' => ['nullable', 'integer', Rule::exists('contest_categories', 'id')->where('type', 'group')],
        ]);
        $selected = array_map('trim', $validated['roles']);
        if (count(array_unique(array_map('strtolower', $selected))) < 2) {
            throw ValidationException::withMessages(['roles' => 'Select at least two differently named roles to merge.']);
        }
        $canonical = trim($validated['canonical_name']);

        $affected = DB::transaction(function () use ($request, $selected, $canonical): int {
            $members = TeamMember::query()
                ->whereHas('contestant.contest.category', fn ($query) => $query->where('type', 'group'))
                ->lockForUpdate()
                ->get(['id', 'role']);
            $options = RoleTaskOption::query()->whereIn('normalized_name', array_map(RoleTaskOption::key(...), $selected))->lockForUpdate()->get();
            foreach ($selected as $role) {
                if (! $options->contains('normalized_name', RoleTaskOption::key($role))
                    && ! $members->contains(fn (TeamMember $member): bool => RoleTaskList::contains($member->role, $role))) {
                    throw ValidationException::withMessages(['roles' => 'One or more selected roles are no longer available.']);
                }
            }
            $matching = $members->filter(fn (TeamMember $member): bool => collect($selected)
                ->contains(fn (string $role): bool => RoleTaskList::contains($member->role, $role)));
            foreach ($matching as $member) {
                $roles = (string) $member->role;
                foreach ($selected as $role) {
                    $roles = RoleTaskList::rename($roles, $role, $canonical);
                }
                if (mb_strlen($roles) > 255) {
                    throw ValidationException::withMessages(['canonical_name' => 'The merged team role list must not exceed 255 characters.']);
                }
                $member->update(['role' => $roles]);
            }
            if ($options->isNotEmpty()) {
                RoleTaskOption::query()->whereKey($options->modelKeys())->delete();
                RoleTaskOption::query()->firstOrCreate(
                    ['normalized_name' => RoleTaskOption::key($canonical)],
                    ['name' => $canonical],
                );
            }
            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'merged_role_masterlist_entries',
                'model' => TeamMember::class,
                'model_id' => $canonical,
                'old' => ['roles' => $selected],
                'new' => ['role' => $canonical, 'updated_entries' => $matching->count()],
                'ip' => (string) $request->ip(),
            ]);

            return $matching->count();
        });

        return $this->masterlistRoleRedirect($validated['role_category_id'] ?? null)
            ->with('status', $affected.' team member record(s) merged under '.$canonical.'.');
    }

    public function mergeSchools(Request $request, ReportDataService $reports): RedirectResponse
    {
        $validated = $request->validate([
            'schools' => ['required', 'array', 'min:2', 'max:100'],
            'schools.*' => ['required', 'string', 'max:255', 'distinct:ignore_case'],
            'canonical_name' => ['required', 'string', 'max:255'],
        ]);
        $selectedSchoolNames = array_map('trim', $validated['schools']);
        $selectedSchools = array_values(array_unique(array_map('strtolower', $selectedSchoolNames)));

        if (count($selectedSchools) < 2) {
            throw ValidationException::withMessages([
                'schools' => 'Select at least two differently named schools to merge.',
            ]);
        }

        $availableSchools = collect($reports->editableMasterlists()['schools'])
            ->pluck('name')
            ->map(static fn (string $school): string => strtolower(trim($school)))
            ->all();

        if (array_diff($selectedSchools, $availableSchools) !== []) {
            throw ValidationException::withMessages([
                'schools' => 'One or more selected schools are no longer available.',
            ]);
        }

        $canonicalName = trim($validated['canonical_name']);
        $affected = DB::transaction(function () use ($request, $selectedSchoolNames, $canonicalName): int {
            $matchingSchools = static function ($query) use ($selectedSchoolNames): void {
                foreach ($selectedSchoolNames as $name) {
                    $query->orWhereRaw('LOWER(TRIM(school)) = LOWER(?)', [$name]);
                }
            };
            $contestants = Contestant::query()->where($matchingSchools);
            $teamMembers = TeamMember::query()
                ->whereHas('contestant.contest.category', fn ($category) => $category->where('type', 'group'))
                ->where($matchingSchools);
            $twgs = AcademyTwg::query()->where(function ($query) use ($selectedSchoolNames): void {
                foreach ($selectedSchoolNames as $name) {
                    $query->orWhereRaw('LOWER(TRIM(school_office)) = LOWER(?)', [$name]);
                }
            });
            $options = SchoolOfficeOption::query()->where(function ($query) use ($selectedSchoolNames): void {
                foreach ($selectedSchoolNames as $name) {
                    $query->orWhereRaw('LOWER(TRIM(name)) = LOWER(?)', [$name]);
                }
            });
            $coachSchools = CoachSchool::query()->where(function ($query) use ($selectedSchoolNames): void {
                foreach ($selectedSchoolNames as $name) {
                    $query->orWhereRaw('LOWER(TRIM(school)) = LOWER(?)', [$name]);
                }
            });
            $entryCount = $contestants->count() + $teamMembers->count() + $twgs->count() + $coachSchools->count();

            if ($entryCount === 0 && ! $options->exists()) {
                throw ValidationException::withMessages([
                    'schools' => 'The selected schools have no matching records to merge.',
                ]);
            }

            $contestants->update(['school' => $canonicalName]);
            $teamMembers->update(['school' => $canonicalName]);
            $twgs->update(['school_office' => $canonicalName]);
            $coachSchools->update(['school' => $canonicalName]);
            $options->delete();
            if (! SchoolOfficeOption::query()->whereRaw('LOWER(TRIM(name)) = LOWER(?)', [$canonicalName])->exists()) {
                SchoolOfficeOption::create(['name' => $canonicalName]);
            }
            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'merged_school_masterlist_entries',
                'model' => Contestant::class.' / '.TeamMember::class.' / '.AcademyTwg::class.' / '.SchoolOfficeOption::class,
                'model_id' => $canonicalName,
                'old' => ['schools' => $selectedSchoolNames],
                'new' => ['school' => $canonicalName, 'updated_entries' => $entryCount],
                'ip' => (string) $request->ip(),
            ]);

            return $entryCount;
        });

        return to_route('admin.reports.masterlists')
            ->with('status', $affected.' participant or entry record(s) merged under '.$canonicalName.'.');
    }

    public function updateMasterlist(Request $request, string $kind): RedirectResponse
    {
        $rules = match ($kind) {
            'school' => [
                'old_name' => ['required', 'string', 'max:255'],
                'new_name' => ['required', 'string', 'max:255', 'different:old_name'],
            ],
            'school-paper' => [
                'school' => ['required', 'string', 'max:255'],
                'old_name' => ['required', 'string', 'max:255'],
                'new_name' => ['required', 'string', 'max:255', 'different:old_name'],
            ],
            'learner' => [
                'old_name' => ['required', 'string', 'max:255'],
                'new_name' => ['required', 'string', 'max:255', 'different:old_name'],
            ],
            'coach' => [
                'old_name' => ['required', 'string', 'max:255'],
                'new_name' => ['required', 'string', 'max:255', 'different:old_name'],
            ],
            'role' => [
                'old_name' => ['required', 'string', 'max:255'],
                'new_name' => ['required', 'string', 'max:255', 'not_regex:/,/', 'different:old_name'],
                'role_category_id' => ['nullable', 'integer', Rule::exists('contest_categories', 'id')->where('type', 'group')],
            ],
            default => abort(404),
        };
        $validated = $request->validate($rules);
        $oldName = trim($validated['old_name']);
        $newName = $kind === 'learner'
            ? Str::upper(trim($validated['new_name']))
            : trim($validated['new_name']);

        $affected = DB::transaction(function () use ($request, $kind, $validated, $oldName, $newName): int {
            if ($kind === 'learner') {
                $contestants = Contestant::query()
                    ->whereRaw('LOWER(TRIM(full_name)) = LOWER(?)', [$oldName])
                    ->whereHas('contest.category', fn ($category) => $category->where('type', '!=', 'group'));
                $teamMembers = TeamMember::query()
                    ->whereRaw('LOWER(TRIM(name)) = LOWER(?)', [$oldName])
                    ->whereHas('contestant.contest.category', fn ($category) => $category->where('type', 'group'));
                $affected = $contestants->count() + $teamMembers->count();
            } elseif ($kind === 'coach') {
                $oldProfile = CoachSchool::query()->where('normalized_name', CoachSchool::key($oldName))->lockForUpdate()->first();
                $matchingCoachEntries = Contestant::query()
                    ->get(['id', 'coach'])
                    ->filter(fn (Contestant $entry): bool => collect(CoachList::parse($entry->coach))
                        ->contains(fn (string $coach): bool => strcasecmp($coach, $oldName) === 0));
                $affected = $matchingCoachEntries->count() + (int) ($oldProfile !== null);
            } elseif ($kind === 'role') {
                $roleOption = RoleTaskOption::query()->where('normalized_name', RoleTaskOption::key($oldName))->lockForUpdate()->first();
                $matchingTeamMembers = TeamMember::query()
                    ->whereHas('contestant.contest.category', fn ($category) => $category->where('type', 'group'))
                    ->get(['id', 'role'])
                    ->filter(fn (TeamMember $member): bool => RoleTaskList::contains($member->role, $oldName));
                $affected = $matchingTeamMembers->count() + (int) ($roleOption !== null);
            } else {
                $contestants = Contestant::query();

                if ($kind === 'school') {
                    $contestants->whereRaw('LOWER(TRIM(school)) = LOWER(?)', [$oldName]);
                    $teamMembers = TeamMember::query()
                        ->whereHas('contestant.contest.category', fn ($category) => $category->where('type', 'group'))
                        ->whereRaw('LOWER(TRIM(school)) = LOWER(?)', [$oldName]);
                    $twgs = AcademyTwg::query()->whereRaw('LOWER(TRIM(school_office)) = LOWER(?)', [$oldName]);
                    $options = SchoolOfficeOption::query()->whereRaw('LOWER(TRIM(name)) = LOWER(?)', [$oldName]);
                    $coachSchools = CoachSchool::query()->whereRaw('LOWER(TRIM(school)) = LOWER(?)', [$oldName]);
                } elseif ($kind === 'school-paper') {
                    $school = trim($validated['school']);
                    $contestants
                        ->where(function ($query) use ($school): void {
                            $query->whereRaw('LOWER(TRIM(school)) = LOWER(?)', [$school])
                                ->orWhere(function ($group) use ($school): void {
                                    $group->whereHas('contest.category', fn ($category) => $category->where('type', 'group'))
                                        ->whereHas('teamMembers', fn ($members) => $members->whereRaw('LOWER(TRIM(school)) = LOWER(?)', [$school]));
                                });
                        })
                        ->whereRaw('LOWER(TRIM(school_paper_name)) = LOWER(?)', [$oldName]);
                }

                $affected = $contestants->count() + ($kind === 'school' ? $teamMembers->count() + $twgs->count() + $options->count() + $coachSchools->count() : 0);
            }

            if ($affected === 0) {
                throw ValidationException::withMessages([
                    'old_name' => 'This masterlist entry is no longer available.',
                ]);
            }

            if ($kind === 'learner') {
                $contestants->update(['full_name' => $newName]);
                $teamMembers->update(['name' => $newName]);
                $model = Contestant::class.' / '.TeamMember::class;
            } elseif ($kind === 'coach') {
                if (CoachSchool::key($oldName) !== CoachSchool::key($newName)) {
                    $oldIdentities = CoachEntryIdentity::query()->where('normalized_name', CoachSchool::key($oldName))->lockForUpdate()->get();
                    if (CoachEntryIdentity::query()->where('normalized_name', CoachSchool::key($newName))
                        ->whereIn('contestant_id', $oldIdentities->pluck('contestant_id'))->exists()) {
                        throw ValidationException::withMessages(['new_name' => 'Both coach names have Academy identities on the same entry and cannot be combined automatically.']);
                    }
                    CoachEntryIdentity::query()->whereKey($oldIdentities->modelKeys())->update(['normalized_name' => CoachSchool::key($newName)]);
                }
                $newProfile = CoachSchool::query()->where('normalized_name', CoachSchool::key($newName))->lockForUpdate()->first();
                if ($oldProfile && $newProfile && $oldProfile->id !== $newProfile->id) {
                    if ($oldProfile->school !== null && $newProfile->school !== null && strcasecmp($oldProfile->school, $newProfile->school) !== 0) {
                        throw ValidationException::withMessages(['new_name' => 'These coaches have different schools. Resolve the schools before combining their names.']);
                    }
                    if ($newProfile->school === null && $oldProfile->school !== null) {
                        $newProfile->update(['school' => $oldProfile->school]);
                    }
                    $oldProfile->delete();
                } elseif ($oldProfile) {
                    $oldProfile->update(['normalized_name' => CoachSchool::key($newName), 'name' => $newName]);
                }
                foreach ($matchingCoachEntries as $coachEntry) {
                    $renamedCoaches = CoachList::rename((string) $coachEntry->coach, $oldName, $newName);
                    if (mb_strlen($renamedCoaches) > 255) {
                        throw ValidationException::withMessages([
                            'new_name' => 'The renamed team coach list must not exceed 255 characters.',
                        ]);
                    }

                    $coachEntry->update(['coach' => $renamedCoaches]);
                }

                $model = Contestant::class;
            } elseif ($kind === 'role') {
                if ($roleOption) {
                    $existingOption = RoleTaskOption::query()->where('normalized_name', RoleTaskOption::key($newName))->lockForUpdate()->first();
                    if ($existingOption && $existingOption->id !== $roleOption->id) {
                        $roleOption->delete();
                    } else {
                        $roleOption->update(['name' => $newName, 'normalized_name' => RoleTaskOption::key($newName)]);
                    }
                }
                foreach ($matchingTeamMembers as $member) {
                    $renamedRoles = RoleTaskList::rename((string) $member->role, $oldName, $newName);
                    if (mb_strlen($renamedRoles) > 255) {
                        throw ValidationException::withMessages(['new_name' => 'The renamed team role list must not exceed 255 characters.']);
                    }
                    $member->update([
                        'role' => $renamedRoles,
                    ]);
                }

                $model = TeamMember::class;
            } else {
                $column = match ($kind) {
                    'school' => 'school',
                    'school-paper' => 'school_paper_name',
                };
                $contestants->update([$column => $newName]);
                if ($kind === 'school') {
                    $teamMembers->update(['school' => $newName]);
                    $twgs->update(['school_office' => $newName]);
                    $coachSchools->update(['school' => $newName]);
                    $options->delete();
                    if (! SchoolOfficeOption::query()->whereRaw('LOWER(TRIM(name)) = LOWER(?)', [$newName])->exists()) {
                        SchoolOfficeOption::create(['name' => $newName]);
                    }
                }
                $model = $kind === 'school' ? Contestant::class.' / '.TeamMember::class.' / '.AcademyTwg::class.' / '.SchoolOfficeOption::class : Contestant::class;
            }

            $oldValues = ['name' => $oldName];
            if ($kind === 'school-paper') {
                $oldValues['school'] = trim($validated['school']);
            }

            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'updated_'.$kind.'_masterlist_entry',
                'model' => $model,
                'model_id' => $oldName,
                'old' => $oldValues,
                'new' => ['name' => $newName, 'updated_entries' => $affected],
                'ip' => (string) $request->ip(),
            ]);

            return $affected;
        });

        return ($kind === 'role' ? $this->masterlistRoleRedirect($validated['role_category_id'] ?? null) : to_route('admin.reports.masterlists'))
            ->with('status', $kind === 'school' ? $affected.' record(s) updated.' : $affected.' registration(s) updated.');
    }

    private function masterlistRoleRedirect(int|string|null $categoryId): RedirectResponse
    {
        if ($categoryId === null) {
            return to_route('admin.reports.masterlists');
        }

        return redirect()->to(route('admin.reports.masterlists', ['role_category_id' => $categoryId]).'#group-roles');
    }

    public function contestPdf(ReportDataService $reports, Contest $contest): Response
    {
        $generatedAt = now();
        $printedBy = Auth::user();
        $printedByName = $printedBy?->name ?? 'Unknown account';
        $printStatus = $contest->status;
        $pdf = Pdf::loadView('reports.official-results', [
            ...$reports->officialReportResults($contest),
            'generatedAt' => $generatedAt,
            'printedBy' => $printedByName,
            'printStatus' => $printStatus,
        ])
            ->setPaper('A4', 'portrait');
        $content = $pdf->output();

        PrintLog::query()->create([
            'contest_id' => $contest->id,
            'user_id' => $printedBy?->id,
            'account_name' => $printedByName,
            'document_type' => 'official_results',
            'contest_status' => $printStatus,
            'generated_at' => $generatedAt,
        ]);

        return response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename=official-results-contest-'.$contest->id.'.pdf',
        ]);
    }

    public function contestPreview(ReportDataService $reports, Contest $contest): View
    {
        return view('admin.reports.contest-preview', $reports->officialReportResults($contest));
    }

    public function updateAnnouncedRank(Request $request, Contest $contest, Contestant $contestant): RedirectResponse
    {
        abort_unless($contestant->contest_id === $contest->id, 404);
        abort_unless($contestant->full_name !== 'NO ENTRY' && $contestant->finalResult()
            ->where('is_disqualified', false)->where('final_rank', '>', 0)->exists(), 422, 'Only eligible ranked entries can have an announced rank.');
        $validated = $request->validate(['announced_rank' => ['present', 'nullable', 'integer', 'min:1', 'max:100000']]);
        $rank = isset($validated['announced_rank']) ? (int) $validated['announced_rank'] : null;

        DB::transaction(function () use ($request, $contestant, $rank): void {
            $contestant = Contestant::query()->lockForUpdate()->findOrFail($contestant->id);
            $old = $contestant->announcedRankOverride?->rank;
            if ($rank === null) {
                $contestant->announcedRankOverride()->delete();
            } else {
                $contestant->announcedRankOverride()->updateOrCreate([], ['rank' => $rank]);
            }
            AuditLog::create([
                'user_id' => $request->user()->id, 'action' => 'updated_announced_rank',
                'model' => AnnouncedRankOverride::class, 'model_id' => (string) $contestant->id,
                'old' => ['rank' => $old], 'new' => ['rank' => $rank], 'ip' => (string) $request->ip(),
            ]);
        });

        return back()->with('status', 'Announced rank saved. Calculated rankings and qualification are unchanged.');
    }

    public function updateQualifierRole(Request $request, Contest $contest, Contestant $contestant, TeamMember $teamMember): RedirectResponse
    {
        abort_unless($contestant->contest_id === $contest->id && $teamMember->contestant_id === $contestant->id
            && $contest->category->type === 'group', 404);
        $validated = $request->validate(['role' => ['required', 'string', 'max:255']]);
        DB::transaction(function () use ($request, $teamMember, $validated): void {
            $member = TeamMember::query()->lockForUpdate()->findOrFail($teamMember->id);
            $old = $member->role;
            $member->update(['role' => trim($validated['role'])]);
            AuditLog::create([
                'user_id' => $request->user()->id, 'action' => 'updated_qualifier_role',
                'model' => TeamMember::class, 'model_id' => (string) $member->id,
                'old' => ['role' => $old], 'new' => ['role' => $member->role], 'ip' => (string) $request->ip(),
            ]);
        });

        return back()->with('status', 'Team roster role updated. Special-award eligibility may change.');
    }

    public function contestExcel(Contest $contest): BinaryFileResponse
    {
        return Excel::download(
            new OfficialResultsExport($contest),
            "official-results-contest-{$contest->id}.xlsx"
        );
    }

    public function judgeSheetPdf(Contest $contest, Judge $judge, ?int $phase = null): Response
    {
        $criteria = $contest->criteria()->orderBy('sort')->get();

        if ($criteria->isEmpty()) {
            $criteria = $contest->category->criteria()->orderBy('sort')->get();
        }

        $contestants = $contest->contestants()
            ->when(in_array($contest->category->type, ['individual', 'group'], true), fn ($query) => $query->where('full_name', '!=', 'NO ENTRY'))
            ->with(['division'])->orderBy('id')->get();

        $pdf = Pdf::loadView('reports.judge-score-sheet', [
            'contest' => $contest,
            'judge' => $judge,
            'phase' => $phase,
            'criteria' => $criteria,
            'contestants' => $contestants,
        ])->setPaper('A4', 'portrait');

        $phaseLabel = $phase === null ? 'open' : "phase-{$phase}";

        return $pdf->download("judge-score-sheet-{$contest->id}-{$judge->id}-{$phaseLabel}.pdf");
    }

    public function judgeSheetExcel(Contest $contest, Judge $judge, ?int $phase = null): BinaryFileResponse
    {
        $phaseLabel = $phase === null ? 'open' : "phase-{$phase}";

        return Excel::download(
            new JudgeScoreSheetExport($contest, $judge, $phase),
            "judge-score-sheet-{$contest->id}-{$judge->id}-{$phaseLabel}.xlsx"
        );
    }

    public function divisionPdf(ReportDataService $reports, Division $division): Response
    {
        $pdf = Pdf::loadView('reports.division-results', $reports->divisionResults($division))
            ->setPaper('A4', 'portrait');

        return $pdf->download("division-results-{$division->code}.pdf");
    }

    public function divisionExcel(Division $division): BinaryFileResponse
    {
        return Excel::download(
            new DivisionResultsExport($division),
            "division-results-{$division->code}.xlsx"
        );
    }

    public function standingsPdf(ReportDataService $reports): Response
    {
        $standings = $reports->standings();
        $pdf = Pdf::loadView('reports.overall-standings', ['standings' => $standings])
            ->setPaper('A4', 'portrait');

        return $pdf->download('overall-standings.pdf');
    }

    public function standingsExcel(ReportDataService $reports): BinaryFileResponse
    {
        return Excel::download(
            new OverallStandingsExport($reports->standings()),
            'overall-standings.xlsx'
        );
    }

    public function certificatesPdf(ReportDataService $reports): Response
    {
        $pdf = Pdf::loadView('reports.certificates', [
            'winners' => $reports->certificates(),
        ])->setPaper('A4', 'portrait');

        return $pdf->download('winner-certificates-list.pdf');
    }

    public function certificatesExcel(ReportDataService $reports): BinaryFileResponse
    {
        return Excel::download(
            new CertificatesExport($reports->certificates()),
            'winner-certificates-list.xlsx'
        );
    }

    public function idCards(Request $request): View
    {
        $roleLabels = [
            'learner_contestant' => 'Learner-Contestant',
            'coach' => 'Coach',
            'proctor' => 'Proctor (assigned judges)',
            'RTWG_admin' => 'RTWG Admin',
            'delegation_official' => 'Delegation Official',
            'super_admin' => 'Super Admin',
            'tabulator' => 'Tabulator',
            'validator' => 'Validator',
            'registrar' => 'Registrar',
        ];
        $filters = $request->validate([
            'division_id' => ['nullable', 'integer', Rule::exists('divisions', 'id')],
            'contest_id' => ['nullable', 'integer', Rule::exists('contests', 'id')],
            'contest_type' => ['nullable', Rule::in(array_keys(ContestCategory::majorContestGroups()))],
            'role' => ['nullable', Rule::in(array_keys($roleLabels))],
        ]);
        $divisionId = isset($filters['division_id']) ? (int) $filters['division_id'] : null;
        $contestId = isset($filters['contest_id']) ? (int) $filters['contest_id'] : null;
        $contestType = $filters['contest_type'] ?? null;
        $selectedRole = $filters['role'] ?? null;
        $cards = [];

        if (in_array($selectedRole, [null, 'learner_contestant', 'coach'], true)) {
            $coachSchools = CoachSchool::query()->get()->keyBy('normalized_name');
            $contestantsQuery = Contestant::query()
                ->with(['division', 'contest.category', 'learnerContestant', 'teamMembers.learnerContestant', 'coachIdentities'])
                ->where('full_name', '!=', 'NO ENTRY')
                ->orderBy('full_name');

            if ($divisionId !== null) {
                $contestantsQuery->where('division_id', $divisionId);
            }
            if ($contestId !== null) {
                $contestantsQuery->where('contest_id', $contestId);
            }
            if ($contestType !== null) {
                $contestantsQuery->whereHas('contest.category', fn ($query) => $query->where('type', $contestType));
            }

            $contestants = $contestantsQuery->get();
            $coaches = [];

            if (in_array($selectedRole, [null, 'learner_contestant'], true)) {
                foreach ($contestants as $contestant) {
                    array_push($cards, ...$this->learnerCards($contestant));
                }
            }

            if (in_array($selectedRole, [null, 'coach'], true)) {
                foreach ($contestants as $contestant) {
                    foreach ($this->coachAssignments($contestant, $coachSchools) as $assignment) {
                        $key = $assignment['participant_key'].'|'.$contestant->contest_id;
                        $coaches[$key] ??= [
                            'contestant' => $contestant,
                            ...$assignment,
                        ];
                    }
                }
                foreach ($coaches as $coach) {
                    $contestant = $coach['contestant'];
                    $identifier = 'COACH-'.strtoupper(substr(hash('sha256', $coach['name'].'|'.$coach['school']), 0, 8));
                    $cards[] = [
                        'kind' => 'Coach',
                        'participant_key' => $coach['participant_key'],
                        'flag_inputs' => $coach['flag_inputs'],
                        'name' => $coach['name'],
                        'identifier' => $identifier,
                        'detail' => $coach['school'],
                        'secondary' => $contestant->division->code.' · '.$contestant->division->name,
                        'event' => $contestant->contest->category->name.' · '.$contestant->contest->level.' · '.$contestant->contest->language,
                        'payload' => json_encode([
                            'type' => 'Coach',
                            'id' => $identifier,
                            'name' => $coach['name'],
                            'school' => $coach['school'],
                            'contest' => $contestant->contest->category->name,
                        ], JSON_UNESCAPED_SLASHES),
                    ];
                }
            }
        }

        if (in_array($selectedRole, [null, 'proctor'], true) && $divisionId === null) {
            $judgesQuery = Judge::query()
                ->with(['contests.category'])
                ->orderBy('name');

            if ($contestId !== null) {
                $judgesQuery->whereHas('contests', fn ($query) => $query->where('contests.id', $contestId));
            }

            foreach ($judgesQuery->get() as $judge) {
                foreach ($judge->contests as $contest) {
                    if ($contestId !== null && $contest->id !== $contestId) {
                        continue;
                    }
                    if ($contestType !== null && $contest->category->type !== $contestType) {
                        continue;
                    }

                    $phase = $contest->pivot->phase;
                    $eventLabel = $contest->category->name.' · '.$contest->level.' · '.$contest->language
                        .($phase ? ' · Phase '.$phase : '');
                    $identifier = 'PROCTOR-'.str_pad((string) $judge->id, 4, '0', STR_PAD_LEFT)
                        .'-'.$contest->id.'-'.($phase ?? '0');
                    $cards[] = [
                        'kind' => 'Proctor',
                        'name' => $judge->name,
                        'identifier' => $identifier,
                        'detail' => $eventLabel,
                        'secondary' => 'Per-Event Official',
                        'event' => '',
                        'payload' => json_encode([
                            'type' => 'Proctor',
                            'id' => $identifier,
                            'name' => $judge->name,
                            'contest_id' => $contest->id,
                            'contest' => $contest->category->name,
                            'phase' => $phase,
                        ], JSON_UNESCAPED_SLASHES),
                    ];
                }
            }
        }

        $staffRoles = ['super_admin', 'RTWG_admin', 'tabulator', 'validator', 'registrar', 'delegation_official'];
        $canIncludeGeneralStaff = $divisionId === null && $contestId === null && $contestType === null
            && ($selectedRole === null || in_array($selectedRole, $staffRoles, true));

        if ($canIncludeGeneralStaff) {
            $rolesToInclude = $selectedRole === null ? $staffRoles : [$selectedRole];
            $staff = User::query()
                ->with('roles')
                ->whereHas('roles', fn ($query) => $query->whereIn('name', $rolesToInclude))
                ->orderBy('name')
                ->get();

            foreach ($staff as $user) {
                $matchingRoles = $user->getRoleNames()->filter(
                    fn (string $role): bool => in_array($role, $rolesToInclude, true)
                );
                $identifier = 'RSPC-'.str_pad((string) $user->id, 6, '0', STR_PAD_LEFT);
                $cards[] = [
                    'kind' => $matchingRoles->map(fn (string $role): string => $roleLabels[$role] ?? $role)->implode(' · '),
                    'name' => $user->name,
                    'identifier' => $identifier,
                    'detail' => 'Regional Schools Press Conference',
                    'secondary' => 'Official',
                    'event' => '',
                    'payload' => json_encode([
                        'type' => 'Official',
                        'id' => $identifier,
                        'name' => $user->name,
                        'roles' => $matchingRoles->values()->all(),
                    ], JSON_UNESCAPED_SLASHES),
                ];
            }
        }

        if (in_array($selectedRole, [null, 'proctor'], true) && $divisionId === null && $contestId === null && $contestType === null) {
            $proctors = User::query()
                ->with('roles')
                ->whereHas('roles', fn ($query) => $query->where('name', 'proctor'))
                ->orderBy('name')
                ->get();

            foreach ($proctors as $user) {
                $identifier = 'PROCTOR-'.str_pad((string) $user->id, 6, '0', STR_PAD_LEFT);
                $cards[] = [
                    'kind' => 'Proctor',
                    'name' => $user->name,
                    'identifier' => $identifier,
                    'detail' => 'Regional Schools Press Conference',
                    'secondary' => 'Official',
                    'event' => '',
                    'payload' => json_encode(['type' => 'Proctor', 'id' => $identifier, 'name' => $user->name], JSON_UNESCAPED_SLASHES),
                ];
            }
        }

        return view('reports.id-cards', [
            'title' => 'ID Card Printing',
            'cards' => $this->withCardFlags($cards),
            'contest' => null,
            'filters' => $filters,
            'divisions' => Division::query()->orderBy('code')->get(),
            'contests' => Contest::query()->with('category')->orderBy('category_id')->orderBy('level')->orderBy('language')->get(),
            'roleOptions' => $roleLabels,
        ]);
    }

    public function learnerCoachCards(Contest $contest): View
    {
        $contest->load(['category']);
        $contestants = $contest->contestants()
            ->with(['division', 'teamMembers', 'contest.category', 'coachIdentities'])
            ->where('full_name', '!=', 'NO ENTRY')
            ->orderBy('full_name')
            ->get();
        $cards = [];

        foreach ($contestants as $contestant) {
            array_push($cards, ...$this->learnerCards($contestant));
        }

        $coaches = [];
        $coachSchools = CoachSchool::query()->get()->keyBy('normalized_name');
        foreach ($contestants as $contestant) {
            foreach ($this->coachAssignments($contestant, $coachSchools) as $assignment) {
                $key = $assignment['participant_key'];
                $coaches[$key] ??= $assignment;
            }
        }

        foreach ($coaches as $coach) {
            $identifier = 'COACH-'.strtoupper(substr(hash('sha256', $coach['name'].'|'.$coach['school']), 0, 8));
            $cards[] = [
                'kind' => 'Coach',
                'participant_key' => $coach['participant_key'],
                'flag_inputs' => $coach['flag_inputs'],
                'name' => $coach['name'],
                'identifier' => $identifier,
                'detail' => $coach['school'],
                'secondary' => $contest->category->name,
                'event' => $contest->level.' · '.$contest->language,
                'payload' => json_encode([
                    'type' => 'Coach',
                    'id' => $identifier,
                    'name' => $coach['name'],
                    'school' => $coach['school'],
                    'contest' => $contest->category->name,
                ], JSON_UNESCAPED_SLASHES),
            ];
        }

        return view('reports.id-cards', [
            'title' => 'Learner-Contestant & Coach ID Cards',
            'cards' => $this->withCardFlags($cards),
            'contest' => $contest,
        ]);
    }

    public function officialCards(): View
    {
        $cards = [];

        $rtwgAndOfficials = User::query()
            ->with('roles')
            ->role(['super_admin', 'RTWG_admin', 'tabulator', 'validator', 'registrar', 'delegation_official'])
            ->orderBy('name')
            ->get();

        foreach ($rtwgAndOfficials as $user) {
            $roles = $user->getRoleNames()->map(static fn (string $role): string => str_replace('_', ' ', ucfirst($role)));
            $identifier = 'RSPC-'.str_pad((string) $user->id, 6, '0', STR_PAD_LEFT);
            $cards[] = [
                'kind' => $roles->implode(' · '),
                'name' => $user->name,
                'identifier' => $identifier,
                'detail' => 'Regional Schools Press Conference',
                'secondary' => 'Official',
                'event' => '',
                'payload' => json_encode([
                    'type' => 'Official',
                    'id' => $identifier,
                    'name' => $user->name,
                    'roles' => $user->getRoleNames()->all(),
                ], JSON_UNESCAPED_SLASHES),
            ];
        }

        $judges = Judge::query()
            ->with(['user', 'contests.category'])
            ->orderBy('name')
            ->get();

        foreach ($judges as $judge) {
            foreach ($judge->contests as $contest) {
                $phase = $contest->pivot->phase;
                $eventLabel = $contest->category->name.' · '.$contest->level.' · '.$contest->language
                    .($phase ? ' · Phase '.$phase : '');
                $identifier = 'PROCTOR-'.str_pad((string) $judge->id, 4, '0', STR_PAD_LEFT)
                    .'-'.$contest->id.'-'.($phase ?? '0');
                $cards[] = [
                    'kind' => 'Proctor',
                    'name' => $judge->name,
                    'identifier' => $identifier,
                    'detail' => $eventLabel,
                    'secondary' => 'Per-Event Official',
                    'event' => $eventLabel,
                    'payload' => json_encode([
                        'type' => 'Proctor',
                        'id' => $identifier,
                        'name' => $judge->name,
                        'contest_id' => $contest->id,
                        'contest' => $contest->category->name,
                        'phase' => $phase,
                    ], JSON_UNESCAPED_SLASHES),
                ];
            }

        }

        $explicitProctors = User::query()
            ->with('roles')
            ->role('proctor')
            ->orderBy('name')
            ->get();

        foreach ($explicitProctors as $user) {
            $identifier = 'PROCTOR-'.str_pad((string) $user->id, 6, '0', STR_PAD_LEFT);
            $cards[] = [
                'kind' => 'Proctor',
                'name' => $user->name,
                'identifier' => $identifier,
                'detail' => 'Regional Schools Press Conference',
                'secondary' => 'Official',
                'event' => '',
                'payload' => json_encode([
                    'type' => 'Proctor',
                    'id' => $identifier,
                    'name' => $user->name,
                ], JSON_UNESCAPED_SLASHES),
            ];
        }

        return view('reports.id-cards', [
            'title' => 'RTWG, Proctor & Officials ID Cards',
            'cards' => $cards,
            'contest' => null,
        ]);
    }

    private function learnerCards(Contestant $contestant): array
    {
        $contest = $contestant->contest;
        $event = $contest->category->name.' · '.$contest->level.' · '.$contest->language;

        if ($contest->category->type === 'group') {
            return $contestant->teamMembers->map(fn (TeamMember $member): array => [
                'kind' => 'Learner-Contestant',
                'participant_key' => AcademyAttendanceService::learnerKey($member),
                'flag_inputs' => ['participant_type' => 'learner', 'contestant_id' => $contestant->id, 'team_member_id' => $member->id],
                'name' => $member->name,
                'identifier' => $contestant->registration_id,
                'detail' => $contestant->division->code.' · '.$contestant->division->name.' · '.$member->role,
                'secondary' => $member->school ?: $contestant->school,
                'event' => $event,
                'payload' => json_encode([
                    'type' => 'Learner-Contestant',
                    'registration_id' => $contestant->registration_id,
                    'team_member_id' => $member->id,
                    'name' => $member->name,
                    'contest' => $contest->category->name,
                    'level' => $contest->level,
                    'medium' => $contest->language,
                ], JSON_UNESCAPED_SLASHES),
            ])->all();
        }

        return [[
            'kind' => 'Learner-Contestant',
            ...($contest->category->type === 'individual' ? [
                'participant_key' => AcademyAttendanceService::learnerKey($contestant),
                'flag_inputs' => ['participant_type' => 'learner', 'contestant_id' => $contestant->id],
            ] : []),
            'name' => $contestant->full_name,
            'identifier' => $contestant->registration_id,
            'detail' => $contestant->division->code.' · '.$contestant->division->name,
            'secondary' => $contestant->school,
            'event' => $event,
            'payload' => json_encode([
                'type' => 'Learner-Contestant',
                'registration_id' => $contestant->registration_id,
                'name' => $contestant->full_name,
                'contest' => $contest->category->name,
                'level' => $contest->level,
                'medium' => $contest->language,
            ], JSON_UNESCAPED_SLASHES),
        ]];
    }

    private function coachAssignments(Contestant $contestant, Collection $coachSchools): array
    {
        $assignments = [];

        foreach (CoachList::parse($contestant->coach) as $name) {
            $school = $coachSchools->get(CoachSchool::key($name))?->school ?? '—';
            $assignments[strtolower($name.'|'.$school)] = [
                'name' => $name,
                'school' => $school,
                'participant_key' => $this->academyAttendance->coachKeyForEntry($contestant, $name),
                'flag_inputs' => ['participant_type' => 'coach', 'contestant_id' => $contestant->id, 'coach_name' => $name],
            ];
        }

        return array_values($assignments);
    }

    private function withCardFlags(array $cards): array
    {
        $keys = array_column($cards, 'participant_key');
        $flags = AcademyLearnerFlag::query()->whereIn('participant_key', $keys)->get()->keyBy('participant_key');
        foreach ($cards as &$card) {
            if (isset($card['participant_key'])) {
                $card['flag'] = $flags->get($card['participant_key']);
                $card['stars'] = AcademyLearnerFlag::starsFor($card['flag']);
            }
        }

        return $cards;
    }
}
