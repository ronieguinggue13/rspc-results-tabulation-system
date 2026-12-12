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
}
