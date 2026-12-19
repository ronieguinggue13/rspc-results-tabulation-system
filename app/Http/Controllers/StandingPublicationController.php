<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\StandingPublication;
use App\Services\EventStandingDashboardService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StandingPublicationController extends Controller
{
    public function update(Request $request, EventStandingDashboardService $dashboard): RedirectResponse
    {
        $validated = $request->validate([
            'dashboard_type' => ['required', Rule::in(array_keys(EventStandingDashboardService::TYPES))],
            'lens' => ['required', Rule::in(array_keys(EventStandingDashboardService::LENSES + EventStandingDashboardService::PHASE_LENSES))],
            'action' => ['required', Rule::in(['publish', 'unpublish', 'open', 'close'])],
            'confirmed' => ['required', 'accepted'],
        ]);
        $isPhase = isset(EventStandingDashboardService::PHASE_LENSES[$validated['lens']]);
        if ($isPhase && $validated['dashboard_type'] !== 'individual') {
            throw ValidationException::withMessages(['lens' => 'Phase standings are available only for individual events.']);
        }

        DB::transaction(function () use ($request, $dashboard, $validated, $isPhase): void {
            $action = $validated['action'];
            $snapshot = $action === 'publish'
                ? ($isPhase
                    ? $dashboard->phasePublicationData((int) substr($validated['lens'], -1))
                    : $dashboard->publicationData($validated['dashboard_type'], $validated['lens']))
                : null;
            $publication = StandingPublication::query()
                ->where('dashboard_type', $validated['dashboard_type'])
                ->where('lens', $validated['lens'])
                ->lockForUpdate()
                ->first();

            if ($action === 'publish') {
                if ($publication) {
                    throw ValidationException::withMessages(['standings' => 'This table is already published. Refresh and try again.']);
                }
                if ($snapshot['entries'] === []) {
                    throw ValidationException::withMessages(['standings' => $isPhase
                        ? 'There are no verified phase standings to publish.'
                        : 'There are no eligible standings from locked contests to publish.']);
                }
                $publication = StandingPublication::create([
                    'dashboard_type' => $validated['dashboard_type'],
                    'lens' => $validated['lens'],
                    'entries' => $snapshot['entries'],
                    'public_access' => false,
                ]);
                $publication->contests()->attach($snapshot['contest_ids']);
            } else {
                if (! $publication) {
                    throw ValidationException::withMessages(['standings' => 'This table is not published. Refresh and try again.']);
                }
                if ($action === 'unpublish') {
                    $publication->delete();
                } else {
                    $open = $action === 'open';
                    if ($publication->public_access === $open) {
                        throw ValidationException::withMessages(['standings' => 'Public access is already in the requested state. Refresh and try again.']);
                    }
                    $publication->update(['public_access' => $open]);
                }
            }

            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => "standing_publication_{$action}",
                'model' => StandingPublication::class,
                'model_id' => (string) $publication->id,
                'old' => null,
                'new' => ['dashboard_type' => $validated['dashboard_type'], 'lens' => $validated['lens']],
                'ip' => (string) $request->ip(),
            ]);
        });

        return back()->with('status', match ($validated['action']) {
            'publish' => 'Standings published to presenters. Public access remains closed.',
            'unpublish' => 'Standings unpublished.',
            'open' => 'Standings are now public.',
            'close' => 'Public access to the standings is closed.',
        });
    }
}
