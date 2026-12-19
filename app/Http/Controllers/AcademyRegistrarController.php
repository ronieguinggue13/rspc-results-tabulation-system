<?php

namespace App\Http\Controllers;

use App\Models\AcademyDocumentChecklist;
use App\Models\AcademyTwg;
use App\Models\AuditLog;
use App\Models\Division;
use App\Services\AcademyAttendanceService;
use App\Services\AcademyBrandingService;
use App\Services\AcademyRosterFilters;
use App\Services\AutomaticLearnerSelectionService;
use App\Services\CliniquingLearnersService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class AcademyRegistrarController extends Controller
{
    public function index(Request $request, AcademyBrandingService $branding, CliniquingLearnersService $cliniquing, AutomaticLearnerSelectionService $automatic, AcademyAttendanceService $attendance, AcademyRosterFilters $rosterFilters): Response
    {
        $filters = $rosterFilters->validate($request);
        $checklists = AcademyDocumentChecklist::query()->get()->keyBy('participant_key');
        $rows = $rosterFilters->apply($this->attendanceRows($cliniquing, $automatic, $attendance), $filters, $checklists);
        $twgKeys = $rows->where('participant_type', 'twg')->pluck('participant_key')->all();

        return response()->view('academy.registrar.index', [
            'assets' => AcademyBrandingService::ASSETS,
            'branding' => $branding->available(),
            'divisions' => Division::query()->orderBy('name')->get(),
            'categories' => $rosterFilters->categories(),
            'filters' => $filters,
            'twgs' => AcademyTwg::query()->with('division')->orderBy('name')->orderBy('id')->get()
                ->filter(fn (AcademyTwg $twg): bool => in_array('twg:'.$twg->id, $twgKeys, true)),
            'participants' => $rows->unique('participant_key'),
            'checklists' => $checklists,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function storeTwg(Request $request, AcademyRosterFilters $rosterFilters): RedirectResponse
    {
        $filters = $rosterFilters->validate($request);
        $validated = $this->validateTwg($request);
        DB::transaction(function () use ($validated, $request): void {
            $twg = AcademyTwg::create($validated);
            $this->auditTwg($request, $twg, 'enrolled_academy_twg');
        });

        return $this->registrarRedirect($filters)->with('status', 'TWG enrolled.');
    }

    public function updateTwg(Request $request, AcademyTwg $twg, AcademyRosterFilters $rosterFilters): RedirectResponse
    {
        $filters = $rosterFilters->validate($request);
        $validated = $this->validateTwg($request);
        DB::transaction(function () use ($validated, $request, $twg): void {
            $twg->update($validated);
            $this->auditTwg($request, $twg, 'updated_academy_twg');
        });

        return $this->registrarRedirect($filters)->with('status', 'TWG enrollment updated.');
    }

    public function destroyTwg(Request $request, AcademyTwg $twg, AcademyRosterFilters $rosterFilters): RedirectResponse
    {
        $filters = $rosterFilters->validate($request);
        DB::transaction(function () use ($request, $twg): void {
            $this->auditTwg($request, $twg, 'removed_academy_twg');
            AcademyDocumentChecklist::query()->where('participant_key', 'twg:'.$twg->id)->delete();
            $twg->delete();
        });

        return $this->registrarRedirect($filters)->with('status', 'TWG enrollment removed.');
    }

    public function updateChecklist(Request $request, CliniquingLearnersService $cliniquing, AutomaticLearnerSelectionService $automatic, AcademyAttendanceService $attendance, AcademyRosterFilters $rosterFilters): RedirectResponse
    {
        $filters = $rosterFilters->validate($request);
        $validated = $request->validate([
            'participant_key' => ['required', 'string', 'max:255'],
            'authority_to_travel' => ['required', 'boolean'],
            'legal_basis' => ['required', 'boolean'],
        ]);
        abort_unless($this->attendanceRows($cliniquing, $automatic, $attendance)->contains('participant_key', $validated['participant_key']), 404);
        DB::transaction(function () use ($validated, $request): void {
            $checklist = AcademyDocumentChecklist::query()->updateOrCreate(
                ['participant_key' => $validated['participant_key']],
                ['authority_to_travel' => $validated['authority_to_travel'], 'legal_basis' => $validated['legal_basis']],
            );
            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'updated_academy_document_checklist',
                'model' => AcademyDocumentChecklist::class,
                'model_id' => $checklist->id,
                'old' => null,
                'new' => ['authority_to_travel' => (bool) $validated['authority_to_travel'], 'legal_basis' => (bool) $validated['legal_basis']],
                'ip' => (string) $request->ip(),
            ]);
        });

        return $this->registrarRedirect($filters)->with('status', 'Document checklist saved.');
    }

    public function attendance(Request $request, CliniquingLearnersService $cliniquing, AutomaticLearnerSelectionService $automatic, AcademyAttendanceService $attendance, AcademyBrandingService $branding): Response
    {
        $validated = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);

        return response()->view('academy.registrar.attendance', [
            'rows' => $this->attendanceRows($cliniquing, $automatic, $attendance),
            'date' => $validated['date'],
            'branding' => $branding->available(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function idCards(Request $request, CliniquingLearnersService $cliniquing, AutomaticLearnerSelectionService $automatic, AcademyAttendanceService $attendance, AcademyBrandingService $branding, AcademyRosterFilters $rosterFilters): Response
    {
        $filters = $rosterFilters->validate($request);
        $input = $request->validate([
            'internal_speakers' => ['nullable', 'string', 'max:20000'],
            'external_speakers' => ['nullable', 'string', 'max:20000'],
        ]);
        $speakers = [];
        foreach (['internal_speakers' => 'speaker_internal', 'external_speakers' => 'speaker_external'] as $field => $type) {
            foreach (preg_split('/\r\n|\r|\n/', $input[$field] ?? '') as $name) {
                if (trim($name) !== '') {
                    $speakers[] = ['name' => trim($name), 'type' => $type];
                }
            }
        }
        Validator::make(['speakers' => $speakers], [
            'speakers' => ['array', 'max:100'],
            'speakers.*.name' => ['required', 'string', 'max:255'],
        ], [
            'speakers.max' => 'Enter at most 100 resource speakers per batch.',
            'speakers.*.name.max' => 'Each resource speaker name must not exceed 255 characters.',
        ])->validate();

        $checklists = AcademyDocumentChecklist::query()->get()->keyBy('participant_key');
        $rows = $rosterFilters->apply($this->attendanceRows($cliniquing, $automatic, $attendance), $filters, $checklists);
        $cards = $rows->groupBy('participant_key')->map(function (Collection $group, string $key): array {
            $row = $group->first();
            $codes = $group->pluck('category_code')->filter()->flatMap(fn (string $code): array => explode(', ', $code))->unique()->values()->all();
            $identifier = 'CRJA-'.strtoupper(substr(hash('sha256', $key), 0, 16));

            return [
                'name' => $row['name'],
                'role' => match ($row['participant_type']) {
                    'learner' => 'Learner-contestant',
                    'coach' => 'Coach',
                    'twg' => 'TWG',
                },
                'division' => $row['division'],
                'school' => $row['school'],
                'codes' => implode(', ', $codes),
                'identifier' => $identifier,
            ];
        })->values();

        foreach ($speakers as $index => $speaker) {
            if (($filters['category_id'] ?? null) || ($filters['division_id'] ?? null) || ($filters['document_status'] ?? null)
                || (($filters['participant_type'] ?? null) && $filters['participant_type'] !== $speaker['type'])
                || ! $rosterFilters->matchesName($speaker['name'], $filters['name'] ?? null)) {
                continue;
            }
            $cards->push([
                'name' => $attendance->formatName($speaker['name']),
                'role' => $speaker['type'] === 'speaker_internal' ? 'Resource Speaker (Internal)' : 'Resource Speaker (External)',
                'division' => '—',
                'school' => '—',
                'codes' => '',
                'identifier' => 'CRJA-TEMP-'.strtoupper(substr(hash('sha256', $speaker['type'].'|'.$speaker['name'].'|'.$index), 0, 16)),
            ]);
        }

        return response()->view('academy.registrar.id-cards', [
            'cards' => $cards,
            'filters' => $filters,
            'categories' => $rosterFilters->categories(),
            'divisions' => Division::query()->orderBy('name')->get(),
            'branding' => $branding->available(),
            'internalSpeakers' => $input['internal_speakers'] ?? old('internal_speakers', ''),
            'externalSpeakers' => $input['external_speakers'] ?? old('external_speakers', ''),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function attendanceRows(CliniquingLearnersService $cliniquing, AutomaticLearnerSelectionService $automatic, AcademyAttendanceService $attendance): Collection
    {
        return $attendance->rows($cliniquing->learners($automatic), AcademyTwg::query()->with('division')->get());
    }

    private function registrarRedirect(array $filters): RedirectResponse
    {
        return redirect()->route('academy.registrar.index', $filters === [] ? [] : ['filters' => $filters]);
    }

    private function validateTwg(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'employee_number' => ['nullable', 'string', 'max:50'],
            'division_id' => ['nullable', 'integer', 'exists:divisions,id'],
            'school_office' => ['nullable', 'string', 'max:255'],
        ]);
    }

    private function auditTwg(Request $request, AcademyTwg $twg, string $action): void
    {
        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => $action,
            'model' => AcademyTwg::class,
            'model_id' => $twg->id,
            'old' => null,
            'new' => null,
            'ip' => (string) $request->ip(),
        ]);
    }
}
