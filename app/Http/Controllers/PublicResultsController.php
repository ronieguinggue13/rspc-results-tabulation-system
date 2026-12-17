<?php

namespace App\Http\Controllers;

use App\Models\Contest;
use App\Services\Reports\ReportDataService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class PublicResultsController extends Controller
{
    public function index(Request $request, ReportDataService $reports): View
    {
        $isPresenter = $request->user()?->hasRole('presenter') ?? false;
        $contests = Contest::query()
            ->with(['category'])
            ->where('status', 'published')
            ->when(! $isPresenter, fn ($query) => $query->where('public_results_open', true))
            ->orderBy('level')
            ->orderBy('category_id')
            ->get();

        return view('public.results.index', [
            'contests' => $contests,
            'standings' => $reports->standings(publicOnly: ! $isPresenter),
            'isPresenter' => $isPresenter,
        ]);
    }

    public function show(Request $request, ReportDataService $reports, Contest $contest): View
    {
        abort_unless(
            $contest->status === 'published'
                && ($contest->public_results_open || ($request->user()?->hasRole('presenter') ?? false)),
            404
        );

        return view('public.results.show', $reports->officialResults($contest));
    }

    public function presentation(): View
    {
        $contests = Contest::query()
            ->where('status', 'published')
            ->with([
                'category',
                'finalResults' => fn ($query) => $query
                    ->where('is_disqualified', false)
                    ->whereBetween('final_rank', [1, 3])
                    ->whereHas('contestant', fn ($contestant) => $contestant->where('full_name', '!=', 'NO ENTRY'))
                    ->orderBy('final_rank')
                    ->orderBy('id'),
                'finalResults.contestant.division',
                'finalResults.contestant.teamMembers',
            ])
            ->orderBy('category_id')
            ->orderBy('level')
            ->orderBy('language')
            ->get()
            ->filter(fn (Contest $contest): bool => $contest->finalResults->isNotEmpty())
            ->values();

        return view('public.results.presentation', compact('contests'));
    }
}
