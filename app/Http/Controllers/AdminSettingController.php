<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdatePlacementPointsRequest;
use App\Models\AuditLog;
use App\Services\PlacementPointsService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class AdminSettingController extends Controller
{
    public function index(): View
    {
        $points = app(PlacementPointsService::class)->get();
        $logs = AuditLog::query()
            ->with('user')
            ->latest()
            ->paginate(30);

        return view('admin.settings.index', [
            'points' => $points,
            'logs' => $logs,
        ]);
    }

    public function updatePlacementPoints(
        UpdatePlacementPointsRequest $request,
        PlacementPointsService $service
    ): RedirectResponse {
        $service->update(
            $request->validated(),
            (int) $request->user()->id,
            (string) $request->ip()
        );

        return back()->with('status', 'Placement points updated.');
    }
}
