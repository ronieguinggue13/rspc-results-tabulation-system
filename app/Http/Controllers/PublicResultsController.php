<?php

namespace App\Http\Controllers;

use App\Models\Contest;
use App\Models\ContestCategory;
use App\Services\Reports\ReportDataService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PublicResultsController extends Controller
{
    public function index(Request $request, ReportDataService $reports): View
    {
        $validated = $request->validate([
            'group' => ['sometimes', 'nullable', Rule::in(['all', ...array_keys(ContestCategory::majorContestGroups())])],
        ]);
        $groupFilter = $validated['group'] ?? 'all';
        $query = Contest::query()
            ->with(['category'])
            ->where('status', 'published')
            ->orderBy('level')
            ->orderBy('category_id');

        if ($groupFilter !== 'all') {
            $query->whereHas('category', fn ($category) => $category->where('type', $groupFilter));
        }

        $contests = $query->get();

        return view('public.results.index', [
            'contests' => $contests,
            'standings' => $reports->standings(),
            'groupFilter' => $groupFilter,
        ]);
    }

    public function show(ReportDataService $reports, Contest $contest): View
    {
        abort_unless($contest->status === 'published', 404);

        return view('public.results.show', $reports->officialResults($contest));
    }
}
