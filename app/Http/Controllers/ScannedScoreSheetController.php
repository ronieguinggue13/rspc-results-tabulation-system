<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Contest;
use App\Models\ScannedScoreSheet;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ScannedScoreSheetController extends Controller
{
    public function index(Request $request, Contest $contest): View
    {
        $isAdmin = $request->user()->hasRole('super_admin');
        $judge = $request->user()->judge;
        $phase = null;
        if (! $isAdmin) {
            $validated = $request->validate(['phase' => ['required', 'integer', 'between:0,3']]);
            $phase = (int) $validated['phase'] ?: null;
            abort_unless($judge, 403);
            $assignment = $contest->judges()->where('judges.id', $judge->id);
            $phase === null ? $assignment->whereNull('contest_judge.phase') : $assignment->where('contest_judge.phase', $phase);
            abort_unless($assignment->exists(), 403);
        }

        return view('admin.assignments.scanned-score-sheets', [
            'contest' => $contest->load(['category', 'judges']),
            'isAdmin' => $isAdmin,
            'scans' => ScannedScoreSheet::query()->where('contest_id', $contest->id)
                ->when(! $isAdmin, fn ($query) => $query->where('judge_id', $judge->id)->where('phase', $phase))
                ->with('judge')->latest()->get(),
        ]);
    }

    public function store(Request $request, Contest $contest): RedirectResponse
    {
        $validated = $request->validate([
            'assignment' => ['required', 'regex:/^\d+:(?:0|[1-3])$/'],
            'scan' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ]);
        [$judgeId, $phaseKey] = array_map('intval', explode(':', $validated['assignment']));
        $phase = $phaseKey === 0 ? null : $phaseKey;
        if (($contest->category->type === 'individual' && ! in_array($phase, $contest->individualPhases(), true))
            || ($contest->category->type !== 'individual' && $phase !== null)) {
            throw ValidationException::withMessages(['assignment' => 'Select an assigned judge and valid phase.']);
        }

        $assignment = $contest->judges()->where('judges.id', $judgeId);
        $phase === null ? $assignment->whereNull('contest_judge.phase') : $assignment->where('contest_judge.phase', $phase);
        if (! $assignment->exists()) {
            throw ValidationException::withMessages(['assignment' => 'Select an assigned judge and valid phase.']);
        }

        $path = $request->file('scan')->store('scanned-score-sheets', 'local');
        if ($path === false) {
            throw ValidationException::withMessages(['scan' => 'The file could not be stored. Please try again.']);
        }

        try {
            DB::transaction(function () use ($contest, $judgeId, $phase, $path, $request): void {
                $scan = ScannedScoreSheet::create([
                    'contest_id' => $contest->id, 'judge_id' => $judgeId, 'phase' => $phase,
                    'uploaded_by' => $request->user()->id, 'path' => $path,
                ]);
                AuditLog::create([
                    'user_id' => $request->user()->id, 'action' => 'uploaded_scanned_score_sheet',
                    'model' => ScannedScoreSheet::class, 'model_id' => (string) $scan->id,
                    'old' => null, 'new' => ['contest_id' => $contest->id, 'judge_id' => $judgeId, 'phase' => $phase],
                    'ip' => (string) $request->ip(),
                ]);
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        return back()->with('status', 'Score sheet uploaded for reference. Scores were not changed.');
    }

    public function download(Request $request, ScannedScoreSheet $scan): BinaryFileResponse
    {
        if (! $request->user()->hasRole('super_admin')) {
            $judge = $request->user()->judge;
            abort_unless($judge && $judge->id === $scan->judge_id, 403);
            $assignment = DB::table('contest_judge')->where('contest_id', $scan->contest_id)->where('judge_id', $judge->id);
            $scan->phase === null ? $assignment->whereNull('phase') : $assignment->where('phase', $scan->phase);
            abort_unless($assignment->exists(), 403);
        }

        abort_unless(Storage::disk('local')->exists($scan->path), 404);

        $response = response()->download(Storage::disk('local')->path($scan->path), 'score-sheet-'.$scan->id.'.'.pathinfo($scan->path, PATHINFO_EXTENSION), [
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }
}
