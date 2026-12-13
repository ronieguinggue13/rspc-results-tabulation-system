<?php

namespace App\Http\Controllers;

use App\Services\DashboardProgressService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    public function __invoke(DashboardProgressService $dashboardProgress): View
    {
        return view('dashboard', $dashboardProgress->forUser(Auth::user()));
    }
}
