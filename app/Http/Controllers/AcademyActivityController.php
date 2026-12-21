<?php

namespace App\Http\Controllers;

use App\Models\AcademyActivity;
use App\Models\AcademyActivityAttendance;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Services\AcademyActivityRosterService;
use App\Services\AcademyBrandingService;
use App\Support\AcademyAttendanceColumns;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AcademyActivityController extends Controller
{
    public function index(): Response
    {
        $currentId = AppSetting::query()->findOrFail('academy_current_activity')->value['activity_id'];

        return response()->view('academy.activities.index', [
            'activities' => AcademyActivity::query()->orderByDesc('start_date')->orderByDesc('id')->get(),
            'currentId' => $currentId,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'venue' => ['required', 'string', 'max:200'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ]);
        $activity = DB::transaction(function () use ($data, $request): AcademyActivity {
            $setting = AppSetting::query()->whereKey('academy_current_activity')->lockForUpdate()->firstOrFail();
            $activity = AcademyActivity::create($data);
            $setting->update(['value' => ['activity_id' => $activity->id]]);
            $this->audit($request, $activity, 'created_academy_activity', $data);

            return $activity;
        });

        return to_route('academy.activities.show', $activity)->with('status', 'Activity created and set as current.');
    }

    public function setCurrent(Request $request, AcademyActivity $activity): RedirectResponse
    {
        DB::transaction(function () use ($request, $activity): void {
            $setting = AppSetting::query()->whereKey('academy_current_activity')->lockForUpdate()->firstOrFail();
            $setting->update(['value' => ['activity_id' => $activity->id]]);
            $this->audit($request, $activity, 'set_current_academy_activity', ['activity_id' => $activity->id]);
        });

        return to_route('academy.activities.show', $activity)->with('status', 'Current activity updated.');
    }

    public function show(Request $request, AcademyActivity $activity, AcademyActivityRosterService $roster): Response
    {
        $data = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.$activity->start_date->toDateString(), 'before_or_equal:'.$activity->end_date->toDateString()],
        ]);
        $today = now()->toDateString();
        $date = $data['date'] ?? max($activity->start_date->toDateString(), min($today, $activity->end_date->toDateString()));
        $rows = $roster->included($activity);

        return response()->view('academy.activities.show', [
            'activity' => $activity,
            'currentId' => AppSetting::query()->findOrFail('academy_current_activity')->value['activity_id'],
            'date' => $date,
            'rows' => $rows,
            'fingerprint' => $roster->fingerprint($rows),
            'statuses' => $activity->attendances()->where('date', $date)->get()->keyBy('participant_key'),
            'exclusions' => $activity->exclusions()->orderBy('participant_name')->get(),
            'dailyColumns' => AcademyAttendanceColumns::ALL,
            'mealColumns' => AcademyAttendanceColumns::meal($activity),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function attendance(Request $request, AcademyActivity $activity, AcademyActivityRosterService $roster): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$activity->start_date->toDateString(), 'before_or_equal:'.$activity->end_date->toDateString()],
            'fingerprint' => ['required', 'string', 'size:64'],
            'enhanced' => ['required', 'accepted'],
            'present' => ['required', 'string'],
        ]);
        $present = json_decode($data['present'], true);
        if (! is_array($present) || ! array_is_list($present)) {
            throw ValidationException::withMessages(['present' => 'The attendance selection is invalid. Refresh and try again.']);
        }
        Validator::make(['present' => $present], [
            'present' => ['array'],
            'present.*' => ['required', 'string', 'max:255', 'distinct'],
        ])->validate();

        DB::transaction(function () use ($activity, $roster, $data, $present, $request): void {
            $activity = AcademyActivity::query()->lockForUpdate()->findOrFail($activity->id);
            $rows = $roster->included($activity);
            if ($rows->isEmpty() || ! hash_equals($roster->fingerprint($rows), $data['fingerprint'])
                || array_diff($present, $rows->pluck('participant_key')->all()) !== []) {
                throw ValidationException::withMessages(['attendance' => 'The activity roster changed or the selection is invalid. Refresh and try again.']);
            }
            $presentKeys = array_fill_keys($present, true);
            $now = now();
            $records = $rows->map(fn (array $row): array => [
                'activity_id' => $activity->id,
                'participant_key' => $row['participant_key'],
                'date' => $data['date'],
                'present' => isset($presentKeys[$row['participant_key']]),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            foreach ($records->chunk(100) as $chunk) {
                AcademyActivityAttendance::query()->upsert($chunk->all(), ['activity_id', 'date', 'participant_key'], ['present', 'updated_at']);
            }
            $this->audit($request, $activity, 'saved_academy_attendance', [
                'date' => $data['date'], 'present' => count($present), 'absent' => $rows->count() - count($present),
            ]);
        });

        return to_route('academy.activities.show', ['activity' => $activity, 'date' => $data['date']])->with('status', 'Attendance saved.');
    }

    public function attendanceSheet(Request $request, AcademyActivity $activity, AcademyActivityRosterService $roster, AcademyBrandingService $branding): Response
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$activity->start_date->toDateString(), 'before_or_equal:'.$activity->end_date->toDateString()],
            ...$this->columnRules(AcademyAttendanceColumns::ALL),
        ]);

        return response()->view('academy.registrar.attendance', [
            'activity' => $activity,
            'rows' => $roster->included($activity),
            'date' => $data['date'],
            'branding' => $branding->available(),
            'columns' => $this->selectedColumns(AcademyAttendanceColumns::ALL, $data),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function mealAttendanceSheet(Request $request, AcademyActivity $activity, AcademyActivityRosterService $roster, AcademyBrandingService $branding): Response
    {
        $columns = AcademyAttendanceColumns::meal($activity);
        $rows = $roster->included($activity);
        if ($request->has('participants_json')) {
            $encoded = $request->input('participants_json');
            $participants = is_string($encoded) ? json_decode($encoded, true) : null;
            if ($request->has('participants') || ! is_array($participants) || ! array_is_list($participants)) {
                throw ValidationException::withMessages(['participants' => 'The participant selection is invalid. Refresh and select again.']);
            }
            $request->merge(['participants' => $participants]);
        }
        $data = $request->validate([
            ...$this->columnRules($columns + ['signature' => 'Signature']),
            'participant_count' => ['sometimes', 'required', 'required_with:participants', 'integer', 'min:0', 'max:'.$rows->count()],
            'participants' => ['nullable', 'array'],
            'participants.*' => ['required', 'string', 'max:255', 'distinct'],
        ]);
        if (array_key_exists('participants', $data) && ! array_key_exists('participant_count', $data)) {
            throw ValidationException::withMessages(['participant_count' => 'Enter the number of participants to include.']);
        }
        $selectionApplied = array_key_exists('participant_count', $data);
        if ($selectionApplied) {
            $selected = $data['participants'] ?? [];
            if (count($selected) !== (int) $data['participant_count']) {
                throw ValidationException::withMessages(['participants' => 'Select exactly the number of participants entered.']);
            }
            $selectedKeys = array_fill_keys($selected, true);
            $rows = $rows->filter(fn (array $row): bool => isset($selectedKeys[$row['participant_key']]))->values();
            if ($rows->count() !== count($selected)) {
                throw ValidationException::withMessages(['participants' => 'The activity roster changed or the selection is invalid. Refresh and select again.']);
            }
        }
        if (isset($data['columns']) && in_array('signature', $data['columns'], true)) {
            $data['columns'] = array_merge($data['columns'], array_filter(
                array_keys($columns),
                fn (string $key): bool => str_starts_with($key, 'day_')
            ));
        }

        return response()->view('academy.registrar.meal-attendance', [
            'activity' => $activity,
            'rows' => $rows,
            'selectionApplied' => $selectionApplied,
            'branding' => $branding->available(),
            'columns' => $this->selectedColumns($columns, $data),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function columnRules(array $columns): array
    {
        return [
            'select_columns' => ['nullable', 'boolean'],
            'columns' => ['required_if:select_columns,1', 'array', 'min:1'],
            'columns.*' => ['required', 'string', 'distinct', Rule::in(array_keys($columns))],
        ];
    }

    private function selectedColumns(array $columns, array $data): array
    {
        return isset($data['columns']) ? array_intersect_key($columns, array_flip($data['columns'])) : $columns;
    }

    public function exclude(Request $request, AcademyActivity $activity, AcademyActivityRosterService $roster): RedirectResponse
    {
        $data = $request->validate(['participant_key' => ['required', 'string', 'max:255']]);
        DB::transaction(function () use ($request, $activity, $roster, $data): void {
            $activity = AcademyActivity::query()->lockForUpdate()->findOrFail($activity->id);
            $row = $roster->included($activity)->firstWhere('participant_key', $data['participant_key']);
            abort_unless($row, 404);
            $activity->exclusions()->create(['participant_key' => $data['participant_key'], 'participant_name' => $row['name']]);
            $this->audit($request, $activity, 'excluded_academy_activity_attendee', ['participant_key' => $data['participant_key']]);
        });

        return back()->with('status', 'Attendee removed from this activity. Existing attendance is retained if restored.');
    }

    public function restore(Request $request, AcademyActivity $activity): RedirectResponse
    {
        $data = $request->validate(['participant_key' => ['required', 'string', 'max:255']]);
        DB::transaction(function () use ($request, $activity, $data): void {
            $activity = AcademyActivity::query()->lockForUpdate()->findOrFail($activity->id);
            $exclusion = $activity->exclusions()->where('participant_key', $data['participant_key'])->firstOrFail();
            $exclusion->delete();
            $this->audit($request, $activity, 'restored_academy_activity_attendee', ['participant_key' => $data['participant_key']]);
        });

        return back()->with('status', 'Attendee restored if still on the Academy roster.');
    }

    private function audit(Request $request, AcademyActivity $activity, string $action, array $new): void
    {
        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => $action,
            'model' => AcademyActivity::class,
            'model_id' => (string) $activity->id,
            'old' => null,
            'new' => $new,
            'ip' => (string) $request->ip(),
        ]);
    }
}
