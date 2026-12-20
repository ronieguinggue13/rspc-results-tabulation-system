<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Academy attendance sheet</title>
    <style>
        @page { size: A4 landscape; margin: 12mm; }
        body { font-family: Georgia, serif; color: #111; }
        .heading { text-align: center; }
        .logos { display: flex; justify-content: center; align-items: center; gap: 20px; }
        .logo { max-width: 100px; max-height: 65px; object-fit: contain; }
        .footer-image { display: block; max-width: 100%; max-height: 65px; margin: 10px auto 0; object-fit: contain; }
        h1 { font-size: 19px; margin: 8px; }
        h2 { font-size: 15px; margin: 8px; }
        p, table { font-size: 12px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #777; padding: 5px; text-align: left; }
        th { background: #eee; }
        tbody tr { height: 32px; }
        .signature { min-width: 95px; }
        .footer-cell { border: 0; padding: 0; }
        @media print { .print-button { display: none; } thead { display: table-header-group; } tfoot { display: table-footer-group; } tr { break-inside: avoid; } }
    </style>
</head>
<body>
    <button class="print-button" type="button" onclick="window.print()">Print</button>
    <header class="heading">
        <div class="logos">
            @foreach (['deped', 'regional', 'journalism', 'academy'] as $asset)
                @if ($branding[$asset])<img class="logo" src="{{ route('academy.branding.show', $asset) }}" alt="{{ \App\Services\AcademyBrandingService::ASSETS[$asset]['label'] }}">@endif
            @endforeach
        </div>
        <h1>Caraga Regional Journalism Academy</h1>
        <h2>Attendance Sheet</h2>
        @isset($activity)
            <p>Activity: {{ $activity->name }} · {{ $activity->venue }}</p>
        @endisset
        <p>Date: {{ \Illuminate\Support\Carbon::parse($date)->format('F j, Y') }}</p>
    </header>
    <p>Source: enhancement cliniquing list, including provisional results, enrolled Academy TWGs and judges as external resource speakers.@isset($activity) Attendees removed from this activity are excluded.@endisset Names without a comma use the last word as the surname; coach employee numbers are unavailable.</p>
    <table>
        <thead><tr><th>Index Number</th><th>LRN / Employee Number</th><th>Complete Name (Last Name, First Name)</th><th>Role and Category Code</th><th>Division Code</th><th>School / Office</th><th>School Paper / Station</th><th>Time In</th><th>Time Out</th><th class="signature">Signature</th></tr></thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $row['number'] ?? '—' }}</td>
                    <td>{{ $row['name'] }}</td>
                    <td>{{ $row['role'] }}@if ($row['category_code']) · {{ $row['category_code'] }}@endif</td>
                    <td>{{ $row['division'] }}</td>
                    <td>{{ $row['school'] }}</td>
                    <td>{{ $row['school_paper'] ?: '—' }}</td>
                    <td></td><td></td><td></td>
                </tr>
            @empty
                <tr><td colspan="10">@isset($activity) No attendees in this activity. @else No learners selected for enhancement cliniquing or TWGs enrolled. @endisset</td></tr>
            @endforelse
        </tbody>
        @if ($branding['footer'])
            <tfoot><tr><td class="footer-cell" colspan="10"><img class="footer-image" src="{{ route('academy.branding.show', 'footer') }}" alt="Academy footer"></td></tr></tfoot>
        @endif
    </table>
</body>
</html>
