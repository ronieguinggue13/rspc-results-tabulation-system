<?php

namespace App\Http\Controllers;

use App\Services\AcademyAttendanceService;
use App\Services\AcademyBrandingService;
use App\Services\AutomaticLearnerSelectionService;
use App\Services\CliniquingLearnersService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AcademyRegistrarController extends Controller
{
    public function index(AcademyBrandingService $branding): View
    {
        return view('academy.registrar.index', [
            'assets' => AcademyBrandingService::ASSETS,
            'branding' => $branding->available(),
        ]);
    }

    public function attendance(Request $request, CliniquingLearnersService $cliniquing, AutomaticLearnerSelectionService $automatic, AcademyAttendanceService $attendance, AcademyBrandingService $branding): Response
    {
        $validated = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);

        return response()->view('academy.registrar.attendance', [
            'rows' => $attendance->rows($cliniquing->learners($automatic)),
            'date' => $validated['date'],
            'branding' => $branding->available(),
        ])->header('Cache-Control', 'private, no-store');
    }
}
