<?php

namespace App\Http\Controllers;

use App\Exports\EventStandingDashboardExport;
use App\Models\StandingPublication;
use App\Services\EventStandingDashboardService;
use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class EventStandingDashboardController extends Controller
{
    public function individual(EventStandingDashboardService $dashboard): View
    {
        return view('dashboard.event-standing', [
            'title' => 'Individual Events Dashboard',
            'event_label' => '3-Phase Individual Events',
            'reportType' => 'individual',
            'publications' => StandingPublication::where('dashboard_type', 'individual')->get()->keyBy('lens'),
            ...$dashboard->forIndividual(),
        ]);
    }

    public function group(EventStandingDashboardService $dashboard): View
    {
        return view('dashboard.event-standing', [
            'title' => 'Group Events Dashboard',
            'event_label' => '1-Phase Group Events',
            'reportType' => 'group',
            'publications' => StandingPublication::where('dashboard_type', 'group')->get()->keyBy('lens'),
            ...$dashboard->forGroup(),
        ]);
    }

    public function combined(EventStandingDashboardService $dashboard): View
    {
        return view('dashboard.event-standing', [
            'title' => 'Combined Individual & Group Overall Standings',
            'event_label' => 'Combined Overall Standings — School Paper Excluded',
            'reportType' => 'combined',
            'publications' => StandingPublication::where('dashboard_type', 'combined')->get()->keyBy('lens'),
            ...$dashboard->forCombined(),
        ]);
    }

    public function report(string $type, EventStandingDashboardService $dashboard): View
    {
        [$title, $data] = match ($type) {
            'individual' => ['Individual Events Standings', $dashboard->forIndividual()],
            'group' => ['Group Events Standings', $dashboard->forGroup()],
            'combined' => ['Combined Individual & Group Standings', $dashboard->forCombined()],
            default => abort(404),
        };

        return view('dashboard.event-standing-report', [
            ...$data,
            'title' => $title,
            'generatedAt' => now(),
        ]);
    }

    public function export(string $type, EventStandingDashboardService $dashboard): BinaryFileResponse
    {
        $data = match ($type) {
            'individual' => $dashboard->forIndividual(),
            'group' => $dashboard->forGroup(),
            'combined' => $dashboard->forCombined(),
            default => abort(404),
        };

        return Excel::download(new EventStandingDashboardExport($data), $type.'-standings.xlsx');
    }
}
