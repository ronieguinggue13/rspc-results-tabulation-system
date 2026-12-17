<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Contest;
use App\Models\SpecialAwardPublication;
use App\Services\BroadcastSpecialAwardsDashboardService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SpecialAwardPublicationController extends Controller
{
    public function update(Request $request, Contest $contest, BroadcastSpecialAwardsDashboardService $dashboard): RedirectResponse
    {
        $validated = $request->validate([
            'award_title' => ['required', 'string', 'max:255'],
            'action' => ['required', 'in:publish,unpublish,open,close'],
            'confirmed' => ['required', 'accepted'],
        ]);

        DB::transaction(function () use ($request, $contest, $dashboard, $validated): void {
            $contest = Contest::query()->lockForUpdate()->findOrFail($contest->id);
            if (! in_array($contest->status, ['locked', 'published'], true)) {
                throw ValidationException::withMessages(['award' => 'The contest must be locked before managing published awards.']);
            }

            $publication = $contest->specialAwardPublications()->where('award_title', $validated['award_title'])->first();
            $action = $validated['action'];
            if ($action === 'publish') {
                if ($publication) {
                    throw ValidationException::withMessages(['award' => 'This award is already published. Refresh and try again.']);
                }
                $award = collect($dashboard->awardsForContest($contest))->firstWhere('title', $validated['award_title']);
                if (! $award || ! $award['configured'] || $award['entries'] === []) {
                    throw ValidationException::withMessages(['award' => 'Only configured awards with eligible entries can be published.']);
                }
                $publication = $contest->specialAwardPublications()->create([
                    'award_title' => $award['title'],
                    'award_data' => $award,
                    'public_access' => false,
                ]);
            } else {
                if (! $publication) {
                    throw ValidationException::withMessages(['award' => 'This award is not published. Refresh and try again.']);
                }
                if ($action === 'unpublish') {
                    $publication->delete();
                } else {
                    $open = $action === 'open';
                    if ($publication->public_access === $open) {
                        throw ValidationException::withMessages(['award' => 'Public access is already in the requested state. Refresh and try again.']);
                    }
                    $publication->update(['public_access' => $open]);
                }
            }

            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => "special_award_{$action}",
                'model' => SpecialAwardPublication::class,
                'model_id' => (string) $publication->id,
                'old' => null,
                'new' => ['contest_id' => $contest->id, 'award_title' => $validated['award_title']],
                'ip' => (string) $request->ip(),
            ]);
        });

        return back()->with('status', match ($validated['action']) {
            'publish' => 'Special award published to presenters. Public access remains closed.',
            'unpublish' => 'Special award unpublished.',
            'open' => 'Special award is now public.',
            'close' => 'Public access to the special award is closed.',
        });
    }
}
