<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreContestantRequest;
use App\Http\Requests\StoreEnclosure1AImportRequest;
use App\Imports\Enclosure1AContestantImport;
use App\Models\Contest;
use App\Models\ContestCategory;
use App\Models\Contestant;
use App\Models\Division;
use App\Services\ContestantRegistrationService;
use App\Services\Enclosure1AContestantImportService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;

class ContestantRegistrationController extends Controller
{
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'sort' => ['sometimes', Rule::in(['category', 'level', 'language', 'entries'])],
            'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
        ]);
        $search = trim((string) ($validated['search'] ?? ''));
        $sort = $validated['sort'] ?? 'category';
        $direction = $validated['direction'] ?? 'asc';

        $query = Contest::query()
            ->with('category')
            ->withCount('contestants');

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

        return view('admin.registrations.index', compact('contests', 'search', 'sort', 'direction'));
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
            $query->where(function ($candidate) use ($search): void {
                $candidate->where('full_name', 'like', '%'.$search.'%')
                    ->orWhere('school', 'like', '%'.$search.'%')
                    ->orWhere('school_paper_name', 'like', '%'.$search.'%')
                    ->orWhere('station_name', 'like', '%'.$search.'%')
                    ->orWhere('pen_name', 'like', '%'.$search.'%')
                    ->orWhereHas('division', fn ($division) => $division
                        ->where('name', 'like', '%'.$search.'%')
                        ->orWhere('code', 'like', '%'.$search.'%'));
            });
        }

        $contestants = $query->paginate(25)->withQueryString();

        return view('admin.registrations.show', compact('contest', 'contestants', 'sort', 'direction', 'search'));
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

        return view('admin.registrations.print', compact('contest', 'contestants'));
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
        $teamMembers = [['name' => '', 'role' => '']];

        return view('admin.registrations.create', compact('contest', 'divisions', 'teamMembers'));
    }

    public function edit(Contest $contest, Contestant $contestant): View|RedirectResponse
    {
        $contest->load('category');

        if (in_array($contest->status, ['locked', 'published'], true)) {
            return redirect()
                ->route('admin.registrations.show', $contest)
                ->with('error', 'Registration is closed for locked or published contests.');
        }

        $contestant = $contest->contestants()
            ->with('teamMembers')
            ->findOrFail($contestant->id);
        $divisions = Division::query()->orderBy('code')->get();
        $teamMembers = $contestant->teamMembers
            ->map(fn ($member): array => ['name' => $member->name, 'role' => $member->role])
            ->all();

        if ($teamMembers === [] && $contest->category->type === 'group') {
            $teamMembers = [['name' => '', 'role' => '']];
        }

        return view('admin.registrations.create', compact('contest', 'contestant', 'divisions', 'teamMembers'));
    }

    public function store(
        StoreContestantRequest $request,
        Contest $contest,
        ContestantRegistrationService $registrationService
    ): RedirectResponse {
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

    public function destroy(
        Contest $contest,
        Contestant $contestant,
        ContestantRegistrationService $registrationService
    ): RedirectResponse {
        $registrationService->delete($contest, $contestant);

        return to_route('admin.registrations.show', $contest)
            ->with('status', 'Registration entry removed.');
    }

    private function registrationListQuery(Contest $contest, string $sort, string $direction)
    {
        $query = $contest->contestants()->with(['division', 'teamMembers']);

        if ($sort === 'division') {
            $query->orderBy(
                Division::query()
                    ->select('name')
                    ->whereColumn('divisions.id', 'contestants.division_id'),
                $direction
            );
        } else {
            $column = match ($sort) {
                'entry' => 'full_name',
                'school' => 'school',
                'paper' => 'school_paper_name',
                'station' => 'station_name',
                'code' => 'pen_name',
            };
            $query->orderBy($column, $direction);
        }

        return $query->orderBy('contestants.id');
    }

    private function sortOptions(Contest $contest): array
    {
        return $contest->category->usesStationName()
            ? ['division', 'entry', 'school', 'station', 'code']
            : ['division', 'entry', 'school', 'paper', 'code'];
    }
}
