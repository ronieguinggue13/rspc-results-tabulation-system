<?php

namespace App\Http\Controllers;

use App\Models\AcademyActivity;
use App\Services\AcademyActivityRosterService;
use App\Services\AcademyBrandingService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class AcademyCertificateController extends Controller
{
    private const ROLES = [
        'Learner',
        'Coach',
        'Resource Speaker (Internal)',
        'Resource Speaker (External)',
        'Academy TWG',
    ];

    public function create(): View
    {
        return view('academy.certificates.create', [
            'roles' => self::ROLES,
            'activities' => AcademyActivity::query()->orderByDesc('start_date')->orderByDesc('id')->get(),
        ]);
    }

    public function activity(AcademyActivity $activity, AcademyActivityRosterService $roster): Response
    {
        return response()->view('academy.certificates.activity', [
            'activity' => $activity,
            'participants' => $roster->eligible($activity),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function printActivity(Request $request, AcademyActivity $activity, AcademyActivityRosterService $roster, AcademyBrandingService $branding): Response
    {
        $data = $request->validate([
            'wording' => ['required', 'string', 'max:1000'],
            'signatory_name' => ['required', 'string', 'max:150'],
            'signatory_title' => ['required', 'string', 'max:150'],
            'second_signatory_name' => ['nullable', 'required_with:second_signatory_title', 'string', 'max:150'],
            'second_signatory_title' => ['nullable', 'required_with:second_signatory_name', 'string', 'max:150'],
        ]);
        $participants = DB::transaction(function () use ($activity, $roster): array {
            $activity = AcademyActivity::query()->lockForUpdate()->findOrFail($activity->id);
            $participants = $roster->eligible($activity)->map(fn (array $row): array => [
                'name' => $row['name'],
                'role' => match ($row['participant_type']) {
                    'learner' => 'Learner',
                    'coach' => 'Coach',
                    'twg' => 'Academy TWG',
                    'speaker_external' => 'Resource Speaker (External)',
                },
            ])->all();
            Validator::make(['participants' => $participants], [
                'participants' => ['required', 'array', 'min:1'],
            ], ['participants.required' => 'No included attendee is marked present on every activity day.'])->validate();

            return $participants;
        });

        return response()->view('academy.certificates.print', [
            'details' => $data + [
                'activity' => $activity->name,
                'venue' => $activity->venue,
                'start_date' => $activity->start_date->toDateString(),
                'end_date' => $activity->end_date->toDateString(),
            ],
            'participants' => $participants,
            'branding' => $branding->available(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function print(Request $request, AcademyBrandingService $branding): Response
    {
        $data = $request->validate([
            'participants' => ['required', 'string', 'max:15000'],
            'role' => ['required', 'in:'.implode(',', self::ROLES)],
            'activity' => ['required', 'string', 'max:200'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'venue' => ['required', 'string', 'max:200'],
            'wording' => ['required', 'string', 'max:1000'],
            'signatory_name' => ['required', 'string', 'max:150'],
            'signatory_title' => ['required', 'string', 'max:150'],
            'second_signatory_name' => ['nullable', 'required_with:second_signatory_title', 'string', 'max:150'],
            'second_signatory_title' => ['nullable', 'required_with:second_signatory_name', 'string', 'max:150'],
        ]);
        $participants = collect(preg_split('/\R/u', $data['participants']))
            ->map(fn (string $name): string => trim($name))
            ->filter(fn (string $name): bool => $name !== '')
            ->values()
            ->all();
        Validator::make(['participants' => $participants], [
            'participants' => ['required', 'array', 'min:1', 'max:100'],
            'participants.*' => ['required', 'string', 'max:150'],
        ])->validate();

        return response()->view('academy.certificates.print', [
            'details' => $data,
            'participants' => $participants,
            'branding' => $branding->available(),
        ])->header('Cache-Control', 'private, no-store');
    }
}
