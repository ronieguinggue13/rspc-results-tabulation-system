<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Academy attendance sheet</title>
    <style>
        @page { size: A4 landscape; margin: 12mm; }
        body { font-family: Georgia, serif; color: #111; }
        .heading { text-align: center; }
        .logo { max-width: 90px; max-height: 75px; object-fit: contain; }
        h1 { font-size: 19px; margin: 8px; }
        h2 { font-size: 15px; margin: 8px; }
        p, table { font-size: 12px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #777; padding: 5px; text-align: left; }
        th { background: #eee; }
        tbody tr { height: 32px; }
        .signature { min-width: 95px; }
        @media print { .print-button { display: none; } thead { display: table-header-group; } tr { break-inside: avoid; } }
    </style>
</head>
<body>
    <button class="print-button" type="button" onclick="window.print()">Print</button>
    <header class="heading">
        @if ($hasLogo)<img class="logo" src="{{ route('academy.logo') }}" alt="Academy logo">@endif
        <h1>Caraga Regional Journalism Academy</h1>
        <h2>Attendance Sheet</h2>
        <p>Date: {{ \Illuminate\Support\Carbon::parse($date)->format('F j, Y') }}</p>
    </header>
    <p>Source: enhancement cliniquing list, including provisional results. Names are shown as recorded.</p>
    <table>
        <thead><tr><th>Index Number</th><th>LRN / Employee Number</th><th>Complete Name (Last Name, First Name)</th><th>Role and Category Code</th><th>Division Code</th><th>School</th><th>Time</th><th class="signature">Signature</th></tr></thead>
        <tbody>
            @forelse ($learners as $row)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $row['learner']->learnerContestant?->lrn ?? '—' }}</td>
                    <td>{{ $row['learner']->name ?? $row['learner']->full_name }}</td>
                    <td>Learner · {{ $row['contest']->category->eventCode() }}</td>
                    <td>{{ $row['entry']->division->code }}</td>
                    <td>{{ $row['learner']->school ?: $row['entry']->school }}</td>
                    <td></td><td></td>
                </tr>
            @empty
                <tr><td colspan="8">No learners selected for enhancement cliniquing.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
