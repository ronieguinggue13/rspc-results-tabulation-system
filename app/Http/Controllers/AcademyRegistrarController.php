<?php

namespace App\Http\Controllers;

use App\Models\AcademyDocumentChecklist;
use App\Models\AcademyTwg;
use App\Models\AuditLog;
use App\Models\Division;
use App\Services\AcademyAttendanceService;
use App\Services\AcademyBrandingService;
use App\Services\AutomaticLearnerSelectionService;
use App\Services\CliniquingLearnersService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AcademyRegistrarController extends Controller
{
    public function index(AcademyBrandingService $branding, CliniquingLearnersService $cliniquing, AutomaticLearnerSelectionService $automatic, AcademyAttendanceService $attendance): Response
    {
        return response()->view('academy.registrar.index', [
            'assets' => AcademyBrandingService::ASSETS,
            'branding' => $branding->available(),
            'divisions' => Division::query()->orderBy('name')->get(),
            'twgs' => AcademyTwg::query()->with('division')->orderBy('name')->orderBy('id')->get(),
            'participants' => $this->attendanceRows($cliniquing, $automatic, $attendance)->unique('participant_key'),
            'checklists' => AcademyDocumentChecklist::query()->get()->keyBy('participant_key'),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function storeTwg(Request $request): RedirectResponse
    {
        $validated = $this->validateTwg($request);
        DB::transaction(function () use ($validated, $request): void {
            $twg = AcademyTwg::create($validated);
            $this->auditTwg($request, $twg, 'enrolled_academy_twg');
        });

        return redirect()->route('academy.registrar.index')->with('status', 'TWG enrolled.');
    }

    public function updateTwg(Request $request, AcademyTwg $twg): RedirectResponse
    {
        $validated = $this->validateTwg($request);
        DB::transaction(function () use ($validated, $request, $twg): void {
            $twg->update($validated);
            $this->auditTwg($request, $twg, 'updated_academy_twg');
        });

        return redirect()->route('academy.registrar.index')->with('status', 'TWG enrollment updated.');
    }

    public function destroyTwg(Request $request, AcademyTwg $twg): RedirectResponse
    {
        DB::transaction(function () use ($request, $twg): void {
            $this->auditTwg($request, $twg, 'removed_academy_twg');
            AcademyDocumentChecklist::query()->where('participant_key', 'twg:'.$twg->id)->delete();
            $twg->delete();
        });

        return redirect()->route('academy.registrar.index')->with('status', 'TWG enrollment removed.');
    }

    public function updateChecklist(Request $request, CliniquingLearnersService $cliniquing, AutomaticLearnerSelectionService $automatic, AcademyAttendanceService $attendance): RedirectResponse
    {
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

        return redirect()->route('academy.registrar.index')->with('status', 'Document checklist saved.');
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

    private function attendanceRows(CliniquingLearnersService $cliniquing, AutomaticLearnerSelectionService $automatic, AcademyAttendanceService $attendance): Collection
    {
        return $attendance->rows($cliniquing->learners($automatic), AcademyTwg::query()->with('division')->get());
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
