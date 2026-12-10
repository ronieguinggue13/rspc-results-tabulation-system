<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTimeAndDisqualificationRequest;
use App\Models\Contest;
use App\Models\Contestant;
use App\Services\ContestantPenaltyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

class ContestantPenaltyController extends Controller
{
    public function update(
        StoreTimeAndDisqualificationRequest $request,
        ContestantPenaltyService $service,
        Contest $contest,
        Contestant $contestant
    ): RedirectResponse {
        abort_unless($contestant->contest_id === $contest->id, 404);

        try {
            $service->save(
                $contest,
                $contestant,
                $request->validated(),
                (int) $request->user()->id,
                (string) $request->ip()
            );
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors())->withInput();
        }

        return back()->with('status', 'Time and disqualification details saved.');
    }
}
