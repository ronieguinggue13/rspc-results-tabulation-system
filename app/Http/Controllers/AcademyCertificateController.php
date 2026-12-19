<?php

namespace App\Http\Controllers;

use App\Services\AcademyBrandingService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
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
        return view('academy.certificates.create', ['roles' => self::ROLES]);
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
