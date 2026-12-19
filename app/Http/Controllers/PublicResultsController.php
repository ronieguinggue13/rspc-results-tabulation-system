<?php

namespace App\Http\Controllers;

use App\Models\Contest;
use App\Models\SpecialAwardPublication;
use App\Models\StandingPublication;
use App\Services\EventStandingDashboardService;
use App\Services\Reports\ReportDataService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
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
            'specialAwards' => $this->specialAwards($isPresenter),
            'publishedStandings' => $this->publishedStandings($isPresenter)->load('contests.category'),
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
                    ->where('final_rank', '>', 0)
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

        $specialAwards = $this->specialAwards(true);
        $publishedStandings = $this->publishedStandings(true);

        return view('public.results.presentation', compact('contests', 'specialAwards', 'publishedStandings'));
    }

    private function specialAwards(bool $isPresenter): Collection
    {
        return SpecialAwardPublication::query()
            ->whereHas('contest', fn ($query) => $query->whereIn('status', ['locked', 'published']))
            ->when(! $isPresenter, fn ($query) => $query->where('public_access', true))
            ->with('contest.category')
            ->orderBy('contest_id')
            ->orderBy('award_title')
            ->get();
    }

    private function publishedStandings(bool $isPresenter): Collection
    {
        return StandingPublication::query()
            ->where(fn ($query) => $query
                ->where(fn ($phase) => $phase->where('dashboard_type', 'individual')
                    ->whereIn('lens', array_keys(EventStandingDashboardService::PHASE_LENSES)))
                ->orWhereDoesntHave('contests', fn ($contest) => $contest->whereNotIn('status', ['locked', 'published'])))
            ->when(! $isPresenter, fn ($query) => $query->where('public_access', true))
            ->orderBy('dashboard_type')
            ->orderBy('lens')
            ->get();
    }
}
