<?php

namespace App\Http\Controllers;

use App\Models\AcademyTwg;
use App\Models\AuditLog;
use App\Models\CoachSchool;
use App\Models\Contestant;
use App\Models\LearnerContestant;
use App\Models\RoleTaskOption;
use App\Models\SchoolOfficeOption;
use App\Models\TeamMember;
use App\Services\AcademyAttendanceService;
use App\Support\CoachList;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MasterlistController extends Controller
{
    public function store(Request $request, string $kind): RedirectResponse
    {
        $validated = $request->validate(match ($kind) {
            'school' => ['name' => ['required', 'string', 'max:255']],
            'coach' => [
                'name' => ['required', 'string', 'max:255', 'not_regex:/;/'],
                'school' => ['nullable', 'string', 'max:255', 'not_regex:/[;\r\n]/'],
            ],
            'role' => ['name' => ['required', 'string', 'max:255', 'not_regex:/,/']],
            'learner' => [
                'name' => ['required', 'string', 'max:255'],
                'lrn' => ['nullable', 'string', 'digits:12', Rule::unique('learner_contestants', 'lrn')],
                'academy_number' => ['nullable', 'string', 'max:255'],
            ],
            default => abort(404),
        });
        $name = trim($validated['name']);
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Enter a name.']);
        }

        DB::transaction(function () use ($request, $kind, $validated, $name): void {
            if ($kind === 'school') {
                if (SchoolOfficeOption::query()->whereRaw('LOWER(TRIM(name)) = LOWER(?)', [$name])->exists()) {
                    throw ValidationException::withMessages(['name' => 'This school or office is already saved.']);
                }
                $record = SchoolOfficeOption::create(['name' => $name]);
            } elseif ($kind === 'coach') {
                if (CoachSchool::query()->where('normalized_name', CoachSchool::key($name))->exists()) {
                    throw ValidationException::withMessages(['name' => 'This coach is already in the masterlist.']);
                }
                $record = CoachSchool::create([
                    'name' => $name, 'normalized_name' => CoachSchool::key($name),
                    'school' => trim((string) ($validated['school'] ?? '')) ?: null,
                ]);
            } elseif ($kind === 'role') {
                if (RoleTaskOption::query()->where('normalized_name', RoleTaskOption::key($name))->exists()) {
                    throw ValidationException::withMessages(['name' => 'This role or task is already saved.']);
                }
                $record = RoleTaskOption::create(['name' => $name, 'normalized_name' => RoleTaskOption::key($name)]);
            } else {
                $record = LearnerContestant::create([
                    'full_name' => mb_strtoupper($name),
                    'lrn' => $validated['lrn'] ?? null,
                    'academy_number' => trim((string) ($validated['academy_number'] ?? '')) ?: null,
                ]);
            }
            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'created_'.$kind.'_masterlist_entry',
                'model' => $record::class,
                'model_id' => (string) $record->id,
                'old' => null,
                'new' => ['name' => $name],
                'ip' => (string) $request->ip(),
            ]);
        });

        return to_route('admin.reports.masterlists')->with('status', ucfirst($kind).' added to the masterlist.');
    }

    public function updateLearner(Request $request, Contestant $contestant, ?TeamMember $teamMember = null): RedirectResponse
    {
        $validated = $request->validate([
            'lrn' => ['nullable', 'string', 'digits:12'],
            'academy_number' => ['nullable', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($request, $contestant, $teamMember, $validated): void {
            $contestant = Contestant::query()->with('contest.category')->lockForUpdate()->findOrFail($contestant->id);
            if ($teamMember) {
                abort_unless($contestant->contest->category->type === 'group', 404);
                $participant = $contestant->teamMembers()->lockForUpdate()->findOrFail($teamMember->id);
            } else {
                abort_unless($contestant->contest->category->type === 'individual' && $contestant->full_name !== 'NO ENTRY', 404);
                $participant = $contestant;
            }

            $learner = $participant->learner_contestant_id
                ? LearnerContestant::query()->lockForUpdate()->findOrFail($participant->learner_contestant_id)
                : null;
            $lrn = array_key_exists('lrn', $validated) ? (trim((string) $validated['lrn']) ?: null) : $learner?->lrn;
            $academyNumber = array_key_exists('academy_number', $validated)
                ? (trim((string) $validated['academy_number']) ?: null)
                : $learner?->academy_number;
            validator(['lrn' => $lrn], [
                'lrn' => ['nullable', Rule::unique('learner_contestants', 'lrn')->ignore($learner?->id)],
            ], ['lrn.unique' => 'This LRN belongs to another learner. It cannot be merged automatically.'])->validate();

            if ($learner === null) {
                if ($lrn === null && $academyNumber === null) {
                    throw ValidationException::withMessages(['lrn' => 'Enter an LRN or Academy number.']);
                }
                $learner = LearnerContestant::create([
                    'full_name' => $teamMember ? $participant->name : $participant->full_name,
                    'academy_participant_key' => AcademyAttendanceService::learnerKey($participant),
                ]);
                $participant->update(['learner_contestant_id' => $learner->id]);
            }

            $learner->update(['lrn' => $lrn, 'academy_number' => $academyNumber]);
            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'updated_learner_masterlist_details',
                'model' => LearnerContestant::class,
                'model_id' => (string) $learner->id,
                'old' => null,
                'new' => ['fields' => ['lrn', 'academy_number']],
                'ip' => (string) $request->ip(),
            ]);
        });

        return to_route('admin.reports.masterlists')->with('status', 'Learner details updated.');
    }

    public function removeSchool(Request $request): RedirectResponse
    {
        $name = trim($request->validate(['name' => ['required', 'string', 'max:255']])['name']);
        DB::transaction(function () use ($request, $name): void {
            $options = SchoolOfficeOption::query()->whereRaw('LOWER(TRIM(name)) = LOWER(?)', [$name])->lockForUpdate()->get();
            if ($options->isEmpty()) {
                throw ValidationException::withMessages(['name' => 'This school or office is no longer available.']);
            }
            if (Contestant::query()->whereRaw('LOWER(TRIM(school)) = LOWER(?)', [$name])->exists()
                || TeamMember::query()->whereRaw('LOWER(TRIM(school)) = LOWER(?)', [$name])->exists()
                || AcademyTwg::query()->whereRaw('LOWER(TRIM(school_office)) = LOWER(?)', [$name])->exists()
                || CoachSchool::query()->whereRaw('LOWER(TRIM(school)) = LOWER(?)', [$name])->exists()) {
                throw ValidationException::withMessages(['name' => 'This school or office is still used by a registration, coach, or Academy TWG.']);
            }
            foreach ($options as $option) {
                $option->delete();
            }
            AuditLog::create([
                'user_id' => $request->user()->id, 'action' => 'removed_unused_school_masterlist_entry',
                'model' => SchoolOfficeOption::class, 'model_id' => $name, 'old' => ['name' => $name],
                'new' => null, 'ip' => (string) $request->ip(),
            ]);
        });

        return to_route('admin.reports.masterlists')->with('status', 'Unused school or office removed.');
    }

    public function updateUnusedLearner(Request $request, LearnerContestant $learner): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'lrn' => ['nullable', 'string', 'digits:12', Rule::unique('learner_contestants', 'lrn')->ignore($learner->id)],
            'academy_number' => ['nullable', 'string', 'max:255'],
        ]);
        DB::transaction(function () use ($request, $learner, $validated): void {
            $learner = LearnerContestant::query()->lockForUpdate()->findOrFail($learner->id);
            if ($learner->contestants()->exists() || $learner->teamMembers()->exists() || $learner->eventHistories()->exists()) {
                throw ValidationException::withMessages(['learner' => 'This learner now has registrations or history. Edit the linked learner instead.']);
            }
            $learner->update([
                'full_name' => mb_strtoupper(trim($validated['name'])),
                'lrn' => $validated['lrn'] ?? null,
                'academy_number' => trim((string) ($validated['academy_number'] ?? '')) ?: null,
            ]);
            AuditLog::create([
                'user_id' => $request->user()->id, 'action' => 'updated_unused_learner_masterlist_entry',
                'model' => LearnerContestant::class, 'model_id' => (string) $learner->id,
                'old' => null, 'new' => ['fields' => ['name', 'lrn', 'academy_number']], 'ip' => (string) $request->ip(),
            ]);
        });

        return to_route('admin.reports.masterlists')->with('status', 'Learner details updated.');
    }

    public function removeCoach(Request $request): RedirectResponse
    {
        $name = trim($request->validate(['name' => ['required', 'string', 'max:255']])['name']);
        DB::transaction(function () use ($request, $name): void {
            $key = CoachSchool::key($name);
            $coach = CoachSchool::query()->where('normalized_name', $key)->lockForUpdate()->first();
            if ($coach === null) {
                throw ValidationException::withMessages(['name' => 'This coach is no longer available.']);
            }
            $inUse = Contestant::query()->get(['id', 'coach'])->contains(
                fn (Contestant $entry): bool => collect(CoachList::parse($entry->coach))
                    ->contains(fn (string $entryCoach): bool => CoachSchool::key($entryCoach) === $key)
            );
            if ($inUse) {
                throw ValidationException::withMessages(['name' => 'This coach is still used by a registration.']);
            }
            AuditLog::create([
                'user_id' => $request->user()->id, 'action' => 'removed_unused_coach_masterlist_entry',
                'model' => CoachSchool::class, 'model_id' => (string) $coach->id,
                'old' => ['name' => $coach->name], 'new' => null, 'ip' => (string) $request->ip(),
            ]);
            $coach->delete();
        });

        return to_route('admin.reports.masterlists')->with('status', 'Unused coach removed.');
    }

    public function removeLearner(Request $request, LearnerContestant $learner): RedirectResponse
    {
        DB::transaction(function () use ($request, $learner): void {
            $learner = LearnerContestant::query()->lockForUpdate()->findOrFail($learner->id);
            if ($learner->contestants()->exists() || $learner->teamMembers()->exists() || $learner->eventHistories()->exists()
                || $learner->academy_participant_key !== null
                || DB::table('academy_activity_attendances')->where('participant_key', 'learner:'.$learner->id)->exists()
                || DB::table('academy_activity_exclusions')->where('participant_key', 'learner:'.$learner->id)->exists()
                || DB::table('academy_document_checklists')->where('participant_key', 'learner:'.$learner->id)->exists()
                || DB::table('academy_learner_flags')->where('participant_key', 'learner:'.$learner->id)->exists()) {
                throw ValidationException::withMessages(['learner' => 'This learner has linked registrations, history, or Academy records and cannot be removed here.']);
            }
            AuditLog::create([
                'user_id' => $request->user()->id, 'action' => 'removed_unused_learner_masterlist_entry',
                'model' => LearnerContestant::class, 'model_id' => (string) $learner->id,
                'old' => ['name' => $learner->full_name], 'new' => null, 'ip' => (string) $request->ip(),
            ]);
            $learner->delete();
        });

        return to_route('admin.reports.masterlists')->with('status', 'Unused learner removed.');
    }
}
