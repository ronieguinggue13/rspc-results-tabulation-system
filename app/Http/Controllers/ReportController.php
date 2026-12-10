<?php

namespace App\Http\Controllers;

use App\Exports\CertificatesExport;
use App\Exports\DivisionResultsExport;
use App\Exports\JudgeScoreSheetExport;
use App\Exports\OfficialResultsExport;
use App\Exports\OverallStandingsExport;
use App\Models\Contest;
use App\Models\Division;
use App\Models\Judge;
use App\Services\Reports\ReportDataService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportController extends Controller
{
    public function index(): View
    {
        return view('admin.reports.index', [
            'contests' => Contest::query()->with(['category'])->orderBy('category_id')->get(),
            'divisions' => Division::query()->orderBy('code')->get(),
        ]);
    }

    public function contestPdf(ReportDataService $reports, Contest $contest): Response
    {
        $pdf = Pdf::loadView('reports.official-results', $reports->officialResults($contest))
            ->setPaper('A4', 'portrait');

        return $pdf->download("official-results-contest-{$contest->id}.pdf");
    }

    public function contestExcel(Contest $contest): BinaryFileResponse
    {
        return Excel::download(
            new OfficialResultsExport($contest),
            "official-results-contest-{$contest->id}.xlsx"
        );
    }

    public function judgeSheetPdf(Contest $contest, Judge $judge, ?int $phase = null): Response
    {
        $criteria = $contest->criteria()->orderBy('sort')->get();

        if ($criteria->isEmpty()) {
            $criteria = $contest->category->criteria()->orderBy('sort')->get();
        }

        $contestants = $contest->contestants()->with(['division'])->orderBy('id')->get();

        $pdf = Pdf::loadView('reports.judge-score-sheet', [
            'contest' => $contest,
            'judge' => $judge,
            'phase' => $phase,
            'criteria' => $criteria,
            'contestants' => $contestants,
        ])->setPaper('A4', 'portrait');

        $phaseLabel = $phase === null ? 'open' : "phase-{$phase}";

        return $pdf->download("judge-score-sheet-{$contest->id}-{$judge->id}-{$phaseLabel}.pdf");
    }

    public function judgeSheetExcel(Contest $contest, Judge $judge, ?int $phase = null): BinaryFileResponse
    {
        $phaseLabel = $phase === null ? 'open' : "phase-{$phase}";

        return Excel::download(
            new JudgeScoreSheetExport($contest, $judge, $phase),
            "judge-score-sheet-{$contest->id}-{$judge->id}-{$phaseLabel}.xlsx"
        );
    }

    public function divisionPdf(ReportDataService $reports, Division $division): Response
    {
        $pdf = Pdf::loadView('reports.division-results', $reports->divisionResults($division))
            ->setPaper('A4', 'portrait');

        return $pdf->download("division-results-{$division->code}.pdf");
    }

    public function divisionExcel(Division $division): BinaryFileResponse
    {
        return Excel::download(
            new DivisionResultsExport($division),
            "division-results-{$division->code}.xlsx"
        );
    }

    public function standingsPdf(ReportDataService $reports): Response
    {
        $standings = $reports->standings();
        $pdf = Pdf::loadView('reports.overall-standings', ['standings' => $standings])
            ->setPaper('A4', 'portrait');

        return $pdf->download('overall-standings.pdf');
    }

    public function standingsExcel(ReportDataService $reports): BinaryFileResponse
    {
        return Excel::download(
            new OverallStandingsExport($reports->standings()),
            'overall-standings.xlsx'
        );
    }

    public function certificatesPdf(ReportDataService $reports): Response
    {
        $pdf = Pdf::loadView('reports.certificates', [
            'winners' => $reports->certificates(),
        ])->setPaper('A4', 'portrait');

        return $pdf->download('winner-certificates-list.pdf');
    }

    public function certificatesExcel(ReportDataService $reports): BinaryFileResponse
    {
        return Excel::download(
            new CertificatesExport($reports->certificates()),
            'winner-certificates-list.xlsx'
        );
    }
}
