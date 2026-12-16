<?php

namespace App\Http\Controllers;

use App\Services\SchoolPaperDashboardService;
use Illuminate\Contracts\View\View;

class SchoolPaperDashboardController extends Controller
{
    public function __invoke(SchoolPaperDashboardService $dashboard): View
    {
        return view('dashboard.school-paper', $dashboard->get());
    }

    public function report(SchoolPaperDashboardService $dashboard): View
    {
        return view('dashboard.school-paper-report', [
            ...$dashboard->get(),
            'generatedAt' => now(),
        ]);
    }
}
