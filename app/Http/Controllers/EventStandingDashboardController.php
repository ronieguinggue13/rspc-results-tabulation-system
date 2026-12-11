<?php

namespace App\Http\Controllers;

use App\Services\EventStandingDashboardService;
use Illuminate\Contracts\View\View;

class EventStandingDashboardController extends Controller
{
    public function individual(EventStandingDashboardService $dashboard): View
    {
        return view('dashboard.event-standing', [
            'title' => 'Individual Events Dashboard',
            'event_label' => '3-Phase Individual Events',
            ...$dashboard->forIndividual(),
        ]);
    }

    public function group(EventStandingDashboardService $dashboard): View
    {
        return view('dashboard.event-standing', [
            'title' => 'Group Events Dashboard',
            'event_label' => '1-Phase Group Events',
            ...$dashboard->forGroup(),
        ]);
    }

    public function combined(EventStandingDashboardService $dashboard): View
    {
        return view('dashboard.event-standing', [
            'title' => 'Combined Individual & Group Overall Standings',
            'event_label' => 'Combined Overall Standings — School Paper Excluded',
            ...$dashboard->forCombined(),
        ]);
    }
}
