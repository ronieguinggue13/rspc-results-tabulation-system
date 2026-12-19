<?php

namespace App\Http\Controllers;

use App\Exports\EventStandingDashboardExport;
use App\Models\StandingPublication;
use App\Services\DashboardFilters;
use App\Services\EventStandingDashboardService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class EventStandingDashboardController extends Controller
{
    public function individual(Request $request, EventStandingDashboardService $dashboard): View
    {
        $filters = DashboardFilters::fromRequest($request);
        $data = $dashboard->forIndividual($filters);

        return view('dashboard.event-standing', [
            'title' => 'Individual Events Dashboard',
            'event_label' => '3-Phase Individual Events',
            'reportType' => 'individual',
            'publications' => StandingPublication::where('dashboard_type', 'individual')->get()->keyBy('lens'),
            'filters' => $filters,
            'filterOptions' => DashboardFilters::options(['individual']),
            ...$data,
            'phaseStandings' => $dashboard->individualPhaseStandings($data['contests'], $filters),
        ]);
    }

    public function group(Request $request, EventStandingDashboardService $dashboard): View
    {
        $filters = DashboardFilters::fromRequest($request);

        return view('dashboard.event-standing', [
            'title' => 'Group Events Dashboard',
            'event_label' => '1-Phase Group Events',
            'reportType' => 'group',
            'publications' => StandingPublication::where('dashboard_type', 'group')->get()->keyBy('lens'),
            'filters' => $filters,
            'filterOptions' => DashboardFilters::options(['group']),
            ...$dashboard->forGroup($filters),
        ]);
    }

    public function combined(Request $request, EventStandingDashboardService $dashboard): View
    {
        $filters = DashboardFilters::fromRequest($request);

        return view('dashboard.event-standing', [
            'title' => 'Combined Individual & Group Overall Standings',
            'event_label' => 'Combined Overall Standings — School Paper Excluded',
            'reportType' => 'combined',
            'publications' => StandingPublication::where('dashboard_type', 'combined')->get()->keyBy('lens'),
            'filters' => $filters,
            'filterOptions' => DashboardFilters::options(['individual', 'group']),
            ...$dashboard->forCombined($filters),
        ]);
    }

    public function report(Request $request, string $type, EventStandingDashboardService $dashboard): View
    {
        $filters = DashboardFilters::fromRequest($request);
        [$title, $data] = match ($type) {
            'individual' => ['Individual Events Standings', $dashboard->forIndividual($filters)],
            'group' => ['Group Events Standings', $dashboard->forGroup($filters)],
            'combined' => ['Combined Individual & Group Standings', $dashboard->forCombined($filters)],
            default => abort(404),
        };

        return view('dashboard.event-standing-report', [
            ...$data,
            'title' => $title,
            'generatedAt' => now(),
            'filterDescription' => DashboardFilters::describe($filters),
        ]);
    }

    public function export(Request $request, string $type, EventStandingDashboardService $dashboard): BinaryFileResponse
    {
        $filters = DashboardFilters::fromRequest($request);
        $data = match ($type) {
            'individual' => $dashboard->forIndividual($filters),
            'group' => $dashboard->forGroup($filters),
            'combined' => $dashboard->forCombined($filters),
            default => abort(404),
        };
        $data['filterDescription'] = DashboardFilters::describe($filters);

        return Excel::download(new EventStandingDashboardExport($data), $type.'-standings.xlsx');
    }
}
