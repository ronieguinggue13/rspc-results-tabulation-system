<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Contest Registration List</title>
    <style>
        body { font-family: "Bookman Old Style", "URW Bookman", serif; margin: 24px; color: #111; }
        h1, h2, p { margin: 0; text-align: center; }
        h1 { font-size: 19px; text-transform: uppercase; }
        h2 { margin-top: 6px; font-size: 15px; text-transform: uppercase; }
        p { margin-top: 5px; font-size: 12px; }
        table { width: 100%; border-collapse: collapse; margin-top: 22px; }
        th, td { border: 1px solid #444; padding: 8px; text-align: left; font-size: 11px; }
        th { background: #eee; text-transform: uppercase; }
        .entry { text-transform: uppercase; }
        .signature { min-width: 150px; height: 38px; }
        .print-button { margin: 0 auto 18px; display: block; padding: 8px 18px; }
        .footer { margin-top: 12px; text-align: right; }
        .confidentiality { margin: 12px auto 0; max-width: 800px; text-align: center; font-size: 11px; font-weight: bold; text-transform: uppercase; }
        @media print {
            body { margin: 12mm; }
            .print-button { display: none; }
            th { background: #eee !important; print-color-adjust: exact; }
        }
    </style>
</head>
<body>
    <button type="button" class="print-button" onclick="window.print()">Print registration list</button>
    <h1>Regional Schools Press Conference</h1>
    <h2>{{ $contest->category->name }}</h2>
    <p>{{ $contest->level }} · {{ $contest->language }} · Registration List</p>
    <p class="confidentiality">Treat this document with highest confidentiality. Do not show to judges to ensure blind judging and abstraction.</p>

    <table>
        <thead>
            <tr>
                <th>No.</th>
                <th>Division</th>
                <th>Complete Name</th>
                <th>Registration ID</th>
                <th>School</th>
                @if ($contest->category->usesStationName())
                    <th>Station</th>
                @else
                    <th>School paper</th>
                @endif
                <th>Blind code</th>
                <th>Signature</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($contestants as $index => $contestant)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td>{{ $contestant->division->code }} · {{ $contestant->division->name }}</td>
                    <td class="entry">{{ $contestant->full_name }}</td>
                    <td>{{ $contestant->registration_id }}</td>
                    <td>{{ $contestant->school }}</td>
                    @if ($contest->category->usesStationName())
                        <td>{{ $contestant->station_name }}</td>
                    @else
                        <td>{{ $contestant->school_paper_name }}</td>
                    @endif
                    <td>{{ $contestant->full_name === 'NO ENTRY' ? '—' : $contestant->pen_name }}</td>
                    <td class="signature"></td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" style="text-align: center">No entries are registered for this contest.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
    <p class="footer">Total entries: {{ $contestants->count() }}</p>
</body>
</html>
