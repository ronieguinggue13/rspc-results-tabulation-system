<?php

namespace App\Http\Controllers;

use App\Models\ContestCategory;
use App\Services\DashboardProgressService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class DashboardController extends Controller
{
    public function __invoke(Request $request, DashboardProgressService $dashboardProgress): View
    {
        $validated = $request->validate([
            'group' => ['sometimes', 'nullable', Rule::in(['all', ...array_keys(ContestCategory::majorContestGroups())])],
        ]);
        $groupFilter = $validated['group'] ?? 'all';

        return view('dashboard', [
            ...$dashboardProgress->forUser(Auth::user(), $groupFilter),
            'groupFilter' => $groupFilter,
        ]);
    }
}
