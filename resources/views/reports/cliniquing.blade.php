<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Enhancement Cliniquing {{ $attendance ? 'Attendance Sheet' : 'List' }}</title>
    <style>
        @page { size: A4 landscape; margin: 12mm; }
        body { font-family: Georgia, serif; color: #111; }
        h1, h2 { text-align: center; }
        h1 { font-size: 19px; }
        h2 { font-size: 15px; }
        p, table { font-size: 12px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #777; padding: 5px; text-align: left; }
        th { background: #eee; }
        .signature { min-width: 90px; }
        .attendance-row { height: 30px; }
        @media print { .print-button { display: none; } thead { display: table-header-group; } tr { break-inside: avoid; } }
    </style>
</head>
<body>
    <button class="print-button" type="button" onclick="window.print()">Print</button>
    @if ($attendance)
        <a class="print-button" href="{{ route('admin.reports.cliniquing') }}">Back to list</a>
    @else
        <a class="print-button" href="{{ route('admin.reports.cliniquing', ['attendance' => 1]) }}">Convert to attendance sheet</a>
    @endif
    <a class="print-button" href="{{ route('admin.reports.cliniquing.xlsx', $attendance ? ['attendance' => 1] : []) }}">Export to Excel</a>
    <h1>Regional Schools Press Conference</h1>
    <h2>{{ $attendance ? 'Enhancement Cliniquing Attendance Sheet' : 'List of Learner-Contestants Included in Enhancement Cliniquing' }}</h2>
    <p>Includes selections from all contest statuses. Unpublished results are provisional.</p>
    <p>Confidential: do not show to judges during blind judging.</p>
    <table>
        <thead><tr><th>No.</th><th>Learner-contestant</th><th>LRN</th><th>Gender/Sex</th><th>Division</th><th>School</th><th>School Paper / Station</th><th>Contest</th><th>Level</th><th>Medium</th><th>Rank</th><th>National qualifier</th><th>Status</th>@if ($attendance)<th class="signature">Signature</th>@endif</tr></thead>
        <tbody>
            @forelse ($learners as $row)
                <tr @class(['attendance-row' => $attendance])>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $row['learner']->name ?? $row['learner']->full_name }}</td>
                    <td>{{ $row['learner']->learnerContestant?->lrn }}</td>
                    <td>{{ $row['learner']->gender }}</td>
                    <td>{{ $row['entry']->division->code }}</td>
                    <td>{{ $row['learner']->school ?: $row['entry']->school }}</td>
                    <td>{{ $row['entry']->schoolPaperOrStation($row['contest']->category) }}</td>
                    <td>{{ $row['contest']->category->name }}</td>
                    <td>{{ $row['contest']->level }}</td>
                    <td>{{ $row['contest']->language }}</td>
                    <td>{{ $row['result']?->final_rank ?? '—' }}</td>
                    <td>{{ $row['is_national_qualifier'] ? 'Yes' : 'No' }}</td>
                    <td>{{ ucfirst($row['contest']->status) }}</td>
                    @if ($attendance)<td></td>@endif
                </tr>
            @empty
                <tr><td colspan="{{ $attendance ? 14 : 13 }}">No learners selected for enhancement cliniquing.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
