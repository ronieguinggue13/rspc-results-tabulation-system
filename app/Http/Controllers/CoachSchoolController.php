<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CoachSchool;
use App\Models\Contest;
use App\Models\Contestant;
use App\Support\CoachList;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CoachSchoolController extends Controller
{
    public function edit(Request $request, Contest $contest, Contestant $contestant): View
    {
        $this->authorizeTeam($request, $contest, $contestant);
        $names = CoachList::parse($contestant->coach);
        $schools = CoachSchool::query()->whereIn('normalized_name', array_map(CoachSchool::key(...), $names))->get()->keyBy('normalized_name');

        return view('admin.registrations.coach-schools', compact('contest', 'contestant', 'names', 'schools'));
    }

    public function updateTeam(Request $request, Contest $contest, Contestant $contestant): RedirectResponse
    {
        $validated = $this->validateSchool($request);
        DB::transaction(function () use ($request, $contest, $contestant, $validated): void {
            $contest = Contest::query()->lockForUpdate()->findOrFail($contest->id);
            $contestant = $contest->contestants()->lockForUpdate()->findOrFail($contestant->id);
            $this->authorizeTeam($request, $contest, $contestant);
            abort_unless(collect(CoachList::parse($contestant->coach))->contains(
                fn (string $name): bool => CoachSchool::key($name) === CoachSchool::key($validated['name'])
            ), 404);
            $this->saveSchool($request, $validated);
        });

        return to_route('admin.registrations.coach-schools.edit', [$contest, $contestant])->with('status', 'Coach school updated across registrations.');
    }

    public function updateMasterlist(Request $request): RedirectResponse
    {
        $this->saveSchool($request, $this->validateSchool($request));

        return to_route('admin.reports.masterlists')->with('status', 'Coach school updated across registrations.');
    }

    private function validateSchool(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'school' => ['nullable', 'string', 'max:255', 'not_regex:/[;\r\n]/'],
            'expected_school' => ['present', 'nullable', 'string', 'max:255'],
        ]);
    }

    private function saveSchool(Request $request, array $data): void
    {
        DB::transaction(function () use ($request, $data): void {
            $coach = CoachSchool::query()->where('normalized_name', CoachSchool::key($data['name']))->lockForUpdate()->firstOrFail();
            $old = $coach->school;
            if (($data['expected_school'] ?? null) !== $old) {
                throw ValidationException::withMessages(['school' => 'This coach’s school was changed by another user. Reload and try again.']);
            }
            $school = trim((string) ($data['school'] ?? ''));
            $coach->update(['school' => $school === '' ? null : $school]);
            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'updated_coach_school',
                'model' => CoachSchool::class,
                'model_id' => (string) $coach->id,
                'old' => ['school' => $old],
                'new' => ['school' => $coach->school],
                'ip' => (string) $request->ip(),
            ]);
        });
    }

    private function authorizeTeam(Request $request, Contest $contest, Contestant $contestant): void
    {
        $contest->loadMissing('category');
        abort_unless($contestant->contest_id === $contest->id && $contest->category->type === 'group' && $contestant->full_name !== 'NO ENTRY', 404);
        if ($request->user()->hasRole('registrar') && ! $request->user()->hasAnyRole(['super_admin', 'RTWG_admin'])) {
            abort_unless($contest->registrars()->where('users.id', $request->user()->id)->exists(), 404);
            abort_if(in_array($contest->status, ['locked', 'published'], true), 403);
        }
    }
}
