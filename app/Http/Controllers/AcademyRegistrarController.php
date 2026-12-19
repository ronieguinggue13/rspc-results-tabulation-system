<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Services\AutomaticLearnerSelectionService;
use App\Services\CliniquingLearnersService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AcademyRegistrarController extends Controller
{
    public function index(): View
    {
        return view('academy.registrar.index');
    }

    public function attendance(Request $request, CliniquingLearnersService $cliniquing, AutomaticLearnerSelectionService $automatic): Response
    {
        $validated = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);

        return response()->view('academy.registrar.attendance', [
            'learners' => $cliniquing->learners($automatic),
            'date' => $validated['date'],
            'hasLogo' => AppSetting::query()->find('academy_logo') !== null,
        ])->header('Cache-Control', 'private, no-store');
    }
}
