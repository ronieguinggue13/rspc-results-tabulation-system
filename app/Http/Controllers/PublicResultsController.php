<?php

namespace App\Http\Controllers;

use App\Models\Contest;
use App\Services\Reports\ReportDataService;
use Illuminate\Contracts\View\View;

class PublicResultsController extends Controller
{
    public function index(ReportDataService $reports): View
    {
        $contests = Contest::query()
            ->with(['category'])
            ->where('status', 'published')
            ->orderBy('level')
            ->orderBy('category_id')
            ->get();

        return view('public.results.index', [
            'contests' => $contests,
            'standings' => $reports->standings(),
        ]);
    }

    public function show(ReportDataService $reports, Contest $contest): View
    {
        abort_unless($contest->status === 'published', 404);

        return view('public.results.show', $reports->officialResults($contest));
    }
}
