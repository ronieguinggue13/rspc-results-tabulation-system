<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { size: A4 portrait; margin: 14mm; }
        body { font-family: Georgia, serif; color: #111; }
        h1, h2 { text-align: center; }
        h1 { font-size: 19px; } h2 { font-size: 15px; } h3 { font-size: 14px; }
        p, table { font-size: 12px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        th, td { border: 1px solid #777; padding: 6px; text-align: left; }
        th { background: #eee; }
        .signature { margin-top: 40px; text-align: right; }
        @media print { .print-button { display: none; } thead { display: table-header-group; } tr { break-inside: avoid; } }
    </style>
</head>
<body>
    <button class="print-button" type="button" onclick="window.print()">Print</button>
    <h1>Regional Schools Press Conference</h1>
    <h2>{{ $title }}</h2>
    <p>Generated: {{ $generatedAt->format('M j, Y g:i A T') }}</p>
    <p>Filters: {{ $filterDescription }}</p>
    <p>Includes current ranked results from all contest statuses; unlocked results may change. Printing does not verify or lock results.</p>
    <h3>Overall Division Standings</h3>
    <table>
        <thead><tr><th>Rank</th><th>Division</th><th>Points</th></tr></thead>
        <tbody>
            @forelse ($standings as $division)
                <tr><td>{{ $division['rank'] }}</td><td>{{ $division['division_code'] }} · {{ $division['division_name'] }}</td><td>{{ number_format($division['total_points'], 2) }}</td></tr>
            @empty
                <tr><td colspan="3">No standings available.</td></tr>
            @endforelse
        </tbody>
    </table>
    <p>Top-five standings are ranked by top-five placement count, then lowest rank sum, then best rank.</p>
    @foreach ([
        'elementary_english' => 'Elementary English',
        'elementary_filipino' => 'Elementary Filipino',
        'elementary' => 'Elementary',
        'secondary_english' => 'Secondary English',
        'secondary_filipino' => 'Secondary Filipino',
        'secondary' => 'Secondary',
    ] as $lens => $label)
        <h3>Top 5 Performing Divisions — {{ $label }}</h3>
        <table>
            <thead><tr><th>Rank</th><th>Division</th><th>Top 5</th><th>Rank Sum</th><th>Best</th></tr></thead>
            <tbody>
                @forelse ($topFiveStandings[$lens] as $division)
                    <tr><td>{{ $division['standing_rank'] }}</td><td>{{ $division['division_code'] }} · {{ $division['division_name'] }}</td><td>{{ $division['top_five_count'] }}</td><td>{{ $division['rank_sum'] }}</td><td>{{ $division['best_rank'] }}</td></tr>
                @empty
                    <tr><td colspan="5">No top-five placements available.</td></tr>
                @endforelse
            </tbody>
        </table>
    @endforeach
    <p class="signature">____________________________<br>Validator's signature over printed name</p>
</body>
</html>
