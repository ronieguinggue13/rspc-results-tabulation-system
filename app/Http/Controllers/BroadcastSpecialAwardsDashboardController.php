<?php

namespace App\Http\Controllers;

use App\Services\BroadcastSpecialAwardsDashboardService;
use App\Services\DashboardFilters;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class BroadcastSpecialAwardsDashboardController extends Controller
{
    public function __invoke(Request $request, BroadcastSpecialAwardsDashboardService $dashboard): View
    {
        $filters = DashboardFilters::fromRequest($request);

        return view('dashboard.broadcast-special-awards', [
            ...$dashboard->dashboard($filters),
            'filters' => $filters,
            'filterOptions' => DashboardFilters::options(['group'], BroadcastSpecialAwardsDashboardService::BROADCAST_CATEGORIES),
        ]);
    }

    public function publishing(Request $request, BroadcastSpecialAwardsDashboardService $dashboard): View
    {
        $filters = DashboardFilters::fromRequest($request);

        return view('dashboard.broadcast-special-awards', [
            ...$dashboard->publishing($filters),
            'filters' => $filters,
            'filterOptions' => DashboardFilters::options(['group'], BroadcastSpecialAwardsDashboardService::PUBLISHING_CATEGORIES),
            'publishing' => true,
        ]);
    }

    public function printBroadcast(Request $request, BroadcastSpecialAwardsDashboardService $dashboard): View
    {
        $filters = DashboardFilters::fromRequest($request);

        return view('dashboard.special-awards-report', [
            ...$dashboard->dashboard($filters),
            'filterDescription' => DashboardFilters::describe($filters),
            'title' => 'Broadcast Special Awards',
        ]);
    }

    public function printPublishing(Request $request, BroadcastSpecialAwardsDashboardService $dashboard): View
    {
        $filters = DashboardFilters::fromRequest($request);

        return view('dashboard.special-awards-report', [
            ...$dashboard->publishing($filters),
            'filterDescription' => DashboardFilters::describe($filters),
            'title' => 'Publishing Special Awards',
        ]);
    }
}
