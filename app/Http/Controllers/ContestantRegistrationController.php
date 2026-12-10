<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreContestantRequest;
use App\Http\Requests\StoreEnclosure1AImportRequest;
use App\Imports\Enclosure1AContestantImport;
use App\Models\Contest;
use App\Models\Division;
use App\Services\ContestantRegistrationService;
use App\Services\Enclosure1AContestantImportService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Maatwebsite\Excel\Facades\Excel;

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

    public function import(
        StoreEnclosure1AImportRequest $request,
        Enclosure1AContestantImportService $importService
    ): RedirectResponse {
        $import = new Enclosure1AContestantImport($importService);
        Excel::import($import, $request->file('file'));

        return to_route('admin.registrations.index')
            ->with('import_report', $import->report());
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
        ContestantRegistrationService $registrationService
    ): RedirectResponse {
        $contestant = $registrationService->register($contest, $request->validated());

        return to_route('admin.registrations.show', $contest)
            ->with('status', 'Registration saved. Blind code: '.$contestant->pen_name);
    }
}
