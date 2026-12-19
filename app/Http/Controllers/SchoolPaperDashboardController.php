<?php

namespace App\Http\Controllers;

use App\Services\DashboardFilters;
use App\Services\SchoolPaperDashboardService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class SchoolPaperDashboardController extends Controller
{
    public function __invoke(Request $request, SchoolPaperDashboardService $dashboard): View
    {
        $filters = DashboardFilters::fromRequest($request);

        return view('dashboard.school-paper', [
            ...$dashboard->get($filters),
            'filters' => $filters,
            'filterOptions' => DashboardFilters::options(['school_paper']),
        ]);
    }

    public function report(Request $request, SchoolPaperDashboardService $dashboard): View
    {
        $filters = DashboardFilters::fromRequest($request);

        return view('dashboard.school-paper-report', [
            ...$dashboard->get($filters),
            'filterDescription' => DashboardFilters::describe($filters),
            'generatedAt' => now(),
        ]);
    }
}
