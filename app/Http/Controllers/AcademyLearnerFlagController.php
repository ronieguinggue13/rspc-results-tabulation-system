<?php

namespace App\Http\Controllers;

use App\Models\AcademyLearnerFlag;
use App\Models\AuditLog;
use App\Services\AcademyAttendanceService;
use App\Services\AutomaticLearnerSelectionService;
use App\Services\CliniquingLearnersService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class AcademyLearnerFlagController extends Controller
{
    public function update(Request $request, CliniquingLearnersService $cliniquing, AutomaticLearnerSelectionService $automatic): RedirectResponse|Response
    {
        $validated = $request->validate([
            'participant_key' => ['required', 'string', 'max:255'],
            'is_nspc_placer' => ['required', 'boolean'],
            'is_academy_alumnus' => ['required', 'boolean'],
        ]);
        $included = $cliniquing->learners($automatic)->contains(
            fn (array $row): bool => AcademyAttendanceService::learnerKey($row['learner']) === $validated['participant_key']
        );
        abort_unless($included, 404);

        DB::transaction(function () use ($validated, $request): void {
            $flag = AcademyLearnerFlag::query()->firstOrNew(['participant_key' => $validated['participant_key']]);
            $old = $flag->exists ? $flag->only('is_nspc_placer', 'is_academy_alumnus') : null;
            $flag->fill($validated)->save();
            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'updated_academy_learner_flags',
                'model' => AcademyLearnerFlag::class,
                'model_id' => $flag->id,
                'old' => $old,
                'new' => $flag->only('is_nspc_placer', 'is_academy_alumnus'),
                'ip' => (string) $request->ip(),
            ]);
        });

        return $request->header('X-Batch-Checkbox-Save') === '1'
            ? response()->noContent()
            : back()->with('status', 'Learner markers saved.');
    }
}
