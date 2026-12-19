<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>School Paper Standings Report</title>
    <style>
        @page { size: A4 portrait; margin: 14mm; }
        body { font-family: Georgia, serif; color: #111; margin: 24px; }
        h1, h2 { text-align: center; }
        h1 { font-size: 19px; }
        h2 { font-size: 15px; }
        h3 { font-size: 14px; margin: 20px 0 8px; }
        h4 { font-size: 12px; margin: 15px 0 6px; }
        p { font-size: 12px; }
        table { width: 100%; border-collapse: collapse; font-size: 11px; }
        th, td { border: 1px solid #777; padding: 6px; text-align: left; }
        th { background: #eee; }
        .number { text-align: right; }
        .signature { margin-top: 40px; margin-left: auto; width: 260px; text-align: center; break-inside: avoid; font-size: 12px; }
        .signature-line { height: 28px; border-bottom: 1px solid #111; }
        @media print {
            body { margin: 0; }
            .print-button { display: none; }
            .report-section + .report-section { break-before: page; }
            thead { display: table-header-group; }
            tr { break-inside: avoid; }
        }
    </style>
</head>
<body>
    <button class="print-button" type="button" onclick="window.print()">Print</button>
    <h1>Regional Schools Press Conference</h1>
    <h2>Top Performing Divisions and School Papers</h2>
    <p>Generated: {{ $generatedAt->format('M j, Y g:i A T') }}</p>
    <p>Filters: {{ $filterDescription }}</p>
    <p>Current standings include ranked results from unlocked contests and may change. Signing this report does not verify or lock contests.</p>
    <p>Ranked by top-five event placements, then lowest rank sum, then best rank.</p>
    @if ($unidentifiedPapers > 0)
        <p>{{ $unidentifiedPapers }} ranked result(s) have no school-paper name and are excluded from publication standings.</p>
    @endif

    @foreach ([
        'elementary' => 'Elementary',
        'elementary_english' => 'Elementary English',
        'elementary_filipino' => 'Elementary Filipino',
        'secondary' => 'Secondary',
        'secondary_english' => 'Secondary English',
        'secondary_filipino' => 'Secondary Filipino',
        'overall' => 'Overall',
    ] as $lens => $label)
        <section class="report-section">
            <h3>School Paper Standings — {{ $label }}</h3>
            <h4>Top 5 Performing Divisions</h4>
            <table>
                <thead>
                    <tr><th>Rank</th><th>Division</th><th>Top 5</th><th>Rank Sum</th><th>Best</th></tr>
                </thead>
                <tbody>
                    @forelse ($standings[$lens] as $division)
                        <tr>
                            <td>{{ $division['standing_rank'] }}</td>
                            <td>{{ $division['division_code'] }} · {{ $division['division_name'] }}</td>
                            <td class="number">{{ $division['top_five_count'] }}</td>
                            <td class="number">{{ $division['rank_sum'] }}</td>
                            <td class="number">{{ $division['best_rank'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5">No ranked divisions for this category.</td></tr>
                    @endforelse
                </tbody>
            </table>

            <h4>Top 5 School Papers</h4>
            <table>
                <thead>
                    <tr><th>Rank</th><th>School Paper</th><th>Division</th><th>Top 5</th><th>Rank Sum</th><th>Best</th></tr>
                </thead>
                <tbody>
                    @forelse ($paperStandings[$lens] as $paper)
                        <tr>
                            <td>{{ $paper['standing_rank'] }}</td>
                            <td>{{ $paper['paper_name'] }}</td>
                            <td>{{ implode(', ', $paper['division_codes']) }}</td>
                            <td class="number">{{ $paper['top_five_count'] }}</td>
                            <td class="number">{{ $paper['rank_sum'] }}</td>
                            <td class="number">{{ $paper['best_rank'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6">No ranked school papers for this category.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>
    @endforeach

    <div class="signature">
        <div class="signature-line"></div>
        <div>Validator's signature</div>
        <div class="signature-line"></div>
        <div>Validator's printed name</div>
        <p>Date: ____________________</p>
    </div>
</body>
</html>
