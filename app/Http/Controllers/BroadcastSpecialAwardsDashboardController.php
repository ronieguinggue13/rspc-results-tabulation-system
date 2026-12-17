<?php

namespace App\Http\Controllers;

use App\Services\BroadcastSpecialAwardsDashboardService;
use Illuminate\Contracts\View\View;

class BroadcastSpecialAwardsDashboardController extends Controller
{
    public function __invoke(BroadcastSpecialAwardsDashboardService $dashboard): View
    {
        return view('dashboard.broadcast-special-awards', [
            'contestAwards' => $dashboard->dashboard()['contestAwards'],
        ]);
    }

    public function publishing(BroadcastSpecialAwardsDashboardService $dashboard): View
    {
        return view('dashboard.broadcast-special-awards', [
            ...$dashboard->publishing(),
            'publishing' => true,
        ]);
    }

    public function printBroadcast(BroadcastSpecialAwardsDashboardService $dashboard): View
    {
        return view('dashboard.special-awards-report', [
            ...$dashboard->dashboard(),
            'title' => 'Broadcast Special Awards',
        ]);
    }

    public function printPublishing(BroadcastSpecialAwardsDashboardService $dashboard): View
    {
        return view('dashboard.special-awards-report', [
            ...$dashboard->publishing(),
            'title' => 'Publishing Special Awards',
        ]);
    }
}
