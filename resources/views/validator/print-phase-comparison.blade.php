<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Verified Phase Results</title>
    <style>
        @page { size: A4 landscape; margin: 12mm; }
        body { font-family: Georgia, serif; color: #111; margin: 24px; }
        h1, h2 { text-align: center; }
        h1 { font-size: 19px; }
        h2 { font-size: 15px; }
        p { font-size: 12px; }
        .phases { display: flex; gap: 10px; align-items: flex-start; }
        .phase { flex: 1; min-width: 0; }
        .phase h3 { font-size: 14px; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 10px; }
        th, td { border: 1px solid #777; padding: 4px; text-align: left; overflow-wrap: anywhere; }
        th { background: #eee; }
        th:first-child { width: 9%; }
        th:nth-child(2) { width: 13%; }
        th:nth-child(3) { width: 22%; }
        th:nth-child(5) { width: 13%; }
        .signature { margin-top: 40px; text-align: center; }
        .signature span { display: inline-block; border-top: 1px solid #111; padding-top: 5px; }
        @media print {
            body { margin: 0; }
            .print-button { display: none; }
            thead { display: table-header-group; }
            tr { break-inside: avoid; }
            .report-document:not(:last-child) { break-after: page; }
        }
    </style>
</head>
<body>
    <button class="print-button" type="button" onclick="window.print()">Print</button>
    @foreach ($emptyCategories ?? [] as $category)
        <p>No individual contests available for {{ $category->name }}.</p>
    @endforeach
    @php
        $documents = $documents ?? [['contest' => $contest, 'phaseComparison' => $phaseComparison, 'sheetEncoders' => $sheetEncoders]];
    @endphp
    @foreach ($documents as $document)
    @php
        $contest = $document['contest'];
        $phaseComparison = $document['phaseComparison'];
        $sheetEncoders = $document['sheetEncoders'];
    @endphp
    <section class="report-document">
    <h1>Regional Schools Press Conference</h1>
    <h2>{{ $contest->category->name }} · {{ $contest->level }} · {{ $contest->language }}</h2>
    <h2>Verified Phase Results</h2>
    <p>Only verified phase results are included. Phase rankings are not confirmed final results.</p>
    <p>Confidential: do not show to judges during blind judging.</p>
    <div class="phases">
        @foreach ($phaseComparison as $phase)
            <section class="phase">
                <h3>Phase {{ $phase['phase'] }}</h3>
                @if ($phase['verified'])
                    <p>Verified by: {{ $phase['verifier'] ?? 'Unknown validator' }} · {{ $phase['verified_at']->toDayDateTimeString() }}</p>
                    @foreach ($sheetEncoders as $sheet)
                        @if ($sheet['phase'] === $phase['phase'] && $sheet['status'] === 'submitted')
                            <p>{{ $sheet['judge'] }} sheet encoders: {{ $sheet['encoders'] === [] ? 'Not recorded' : implode(', ', $sheet['encoders']) }}</p>
                        @endif
                    @endforeach
                    <table>
                        <thead>
                            <tr>
                                <th>Rank</th>
                                <th>Division</th>
                                <th>Blind Code</th>
                                <th>Contestant</th>
                                <th>Score</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($phase['rows'] as $row)
                                <tr>
                                    <td>{{ $row['rank'] ?? '—' }}</td>
                                    <td>{{ $row['division'] }}</td>
                                    <td>{{ $row['code'] }}</td>
                                    <td>{{ $row['name'] }}</td>
                                    <td>{{ $row['total_score'] !== null ? number_format((float) $row['total_score'], 2) : '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5">No saved results.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                    <p class="signature"><span>{{ $phase['verifier'] ?? 'Validator' }}<br>Validator's signature over printed name</span></p>
                @else
                    <p>Not verified; results are not included.</p>
                @endif
            </section>
        @endforeach
    </div>
    </section>
    @endforeach
</body>
</html>
