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
use App\Models\User;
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

    public function learnerCoachCards(Contest $contest): View
    {
        $contest->load(['category']);
        $contestants = $contest->contestants()
            ->with('division')
            ->where('full_name', '!=', 'NO ENTRY')
            ->orderBy('full_name')
            ->get();
        $cards = [];

        foreach ($contestants as $contestant) {
            $cards[] = [
                'kind' => 'Learner-Contestant',
                'name' => $contestant->full_name,
                'identifier' => $contestant->registration_id,
                'detail' => $contestant->division->code.' · '.$contestant->division->name,
                'secondary' => $contestant->school,
                'event' => $contest->category->name.' · '.$contest->level.' · '.$contest->language,
                'payload' => json_encode([
                    'type' => 'Learner-Contestant',
                    'registration_id' => $contestant->registration_id,
                    'name' => $contestant->full_name,
                    'contest' => $contest->category->name,
                    'level' => $contest->level,
                    'medium' => $contest->language,
                ], JSON_UNESCAPED_SLASHES),
            ];
        }

        $coaches = $contestants
            ->filter(fn ($contestant): bool => trim((string) $contestant->coach) !== '')
            ->unique(fn ($contestant): string => strtolower(trim($contestant->coach).'|'.trim($contestant->school)));

        foreach ($coaches as $contestant) {
            $identifier = 'COACH-'.strtoupper(substr(hash('sha256', trim($contestant->coach).'|'.$contestant->school), 0, 8));
            $cards[] = [
                'kind' => 'Coach',
                'name' => $contestant->coach,
                'identifier' => $identifier,
                'detail' => $contestant->school,
                'secondary' => $contest->category->name,
                'event' => $contest->level.' · '.$contest->language,
                'payload' => json_encode([
                    'type' => 'Coach',
                    'id' => $identifier,
                    'name' => $contestant->coach,
                    'school' => $contestant->school,
                    'contest' => $contest->category->name,
                ], JSON_UNESCAPED_SLASHES),
            ];
        }

        return view('reports.id-cards', [
            'title' => 'Learner-Contestant & Coach ID Cards',
            'cards' => $cards,
            'contest' => $contest,
        ]);
    }

    public function officialCards(): View
    {
        $cards = [];

        $rtwgAndOfficials = User::query()
            ->with('roles')
            ->role(['super_admin', 'RTWG_admin', 'tabulator', 'validator', 'registrar', 'delegation_official'])
            ->orderBy('name')
            ->get();

        foreach ($rtwgAndOfficials as $user) {
            $roles = $user->getRoleNames()->map(static fn (string $role): string => str_replace('_', ' ', ucfirst($role)));
            $identifier = 'RSPC-'.str_pad((string) $user->id, 6, '0', STR_PAD_LEFT);
            $cards[] = [
                'kind' => $roles->implode(' · '),
                'name' => $user->name,
                'identifier' => $identifier,
                'detail' => 'Regional Schools Press Conference',
                'secondary' => 'Official',
                'event' => '',
                'payload' => json_encode([
                    'type' => 'Official',
                    'id' => $identifier,
                    'name' => $user->name,
                    'roles' => $user->getRoleNames()->all(),
                ], JSON_UNESCAPED_SLASHES),
            ];
        }

        $judges = Judge::query()
            ->with(['user', 'contests.category'])
            ->orderBy('name')
            ->get();

        foreach ($judges as $judge) {
            foreach ($judge->contests as $contest) {
                $phase = $contest->pivot->phase;
                $eventLabel = $contest->category->name.' · '.$contest->level.' · '.$contest->language
                    .($phase ? ' · Phase '.$phase : '');
                $identifier = 'PROCTOR-'.str_pad((string) $judge->id, 4, '0', STR_PAD_LEFT)
                    .'-'.$contest->id.'-'.($phase ?? '0');
                $cards[] = [
                    'kind' => 'Proctor',
                    'name' => $judge->name,
                    'identifier' => $identifier,
                    'detail' => $eventLabel,
                    'secondary' => 'Per-Event Official',
                    'event' => $eventLabel,
                    'payload' => json_encode([
                        'type' => 'Proctor',
                        'id' => $identifier,
                        'name' => $judge->name,
                        'contest_id' => $contest->id,
                        'contest' => $contest->category->name,
                        'phase' => $phase,
                    ], JSON_UNESCAPED_SLASHES),
                ];
            }
        }

        $explicitProctors = User::query()
            ->with('roles')
            ->role('proctor')
            ->orderBy('name')
            ->get();

        foreach ($explicitProctors as $user) {
            $identifier = 'PROCTOR-'.str_pad((string) $user->id, 6, '0', STR_PAD_LEFT);
            $cards[] = [
                'kind' => 'Proctor',
                'name' => $user->name,
                'identifier' => $identifier,
                'detail' => 'Regional Schools Press Conference',
                'secondary' => 'Official',
                'event' => '',
                'payload' => json_encode([
                    'type' => 'Proctor',
                    'id' => $identifier,
                    'name' => $user->name,
                ], JSON_UNESCAPED_SLASHES),
            ];
        }

        return view('reports.id-cards', [
            'title' => 'RTWG, Proctor & Officials ID Cards',
            'cards' => $cards,
            'contest' => null,
        ]);
    }
}
