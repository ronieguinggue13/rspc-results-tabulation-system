<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSchoolPaperOffenseRequest;
use App\Models\Contestant;
use App\Services\SchoolPaperOffenseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

class SchoolPaperOffenseController extends Controller
{
    public function store(
        StoreSchoolPaperOffenseRequest $request,
        SchoolPaperOffenseService $service,
        Contestant $contestant
    ): RedirectResponse {
        try {
            $offense = $service->record(
                $contestant,
                (int) $request->user()->id,
                (string) $request->ip(),
                $request->validated('note')
            );
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        return back()->with(
            'status',
            "School-paper offense {$offense->offense_count} recorded: {$offense->action}."
        );
    }
}
