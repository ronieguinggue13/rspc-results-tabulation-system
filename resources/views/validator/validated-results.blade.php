<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ ($preliminary ?? false) ? 'Preliminary Final Ranking' : 'Validated Results' }}</title>
    <style>
        body { font-family: Georgia, serif; color: #111; margin: 24px; }
        h1, h2 { text-align: center; }
        h1 { font-size: 19px; }
        h2 { font-size: 15px; }
        p { font-size: 12px; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; font-size: 12px; }
        th, td { border: 1px solid #777; padding: 7px; text-align: left; }
        th { background: #eee; }
        .signature { margin-top: 55px; text-align: center; }
        .signature span { display: inline-block; min-width: 260px; border-top: 1px solid #111; padding-top: 5px; }
        @media print { .print-button { display: none; } .report-document:not(:last-child) { break-after: page; } }
    </style>
</head>
<body>
    <button class="print-button" type="button" onclick="window.print()">Print</button>
    @foreach ($emptyCategories ?? [] as $category)
        <p>No confirmed results available for {{ $category->name }}.</p>
    @endforeach
    @php
        $documents = $documents ?? [['contest' => $contest, 'phase' => $phase, 'results' => $results, 'validator' => $validator, 'validatedAt' => $validatedAt, 'sheetEncoders' => $sheetEncoders, 'preliminary' => $preliminary ?? false]];
    @endphp
    @foreach ($documents as $document)
    @php
        $contest = $document['contest'];
        $phase = $document['phase'];
        $results = $document['results'];
        $validator = $document['validator'];
        $validatedAt = $document['validatedAt'];
        $sheetEncoders = $document['sheetEncoders'];
        $preliminary = $document['preliminary'] ?? false;
    @endphp
    <section class="report-document">
    <h1>Regional Schools Press Conference</h1>
    <h2>{{ $contest->category->name }} · {{ $contest->level }} · {{ $contest->language }}</h2>
    <h2>{{ ($preliminary ?? false) ? 'Preliminary Final Ranking' : ($phase !== null ? "Validated Phase {$phase} Results" : 'Confirmed Final Results') }}</h2>
    @if ($preliminary ?? false)
        <p><strong>Unconfirmed: this is the last saved ranking and may be outdated. It does not recompute scores or confirm results.</strong></p>
    @else
        <p>Validated by: {{ $validator?->name ?? 'Unknown validator' }} · {{ $validatedAt->toDayDateTimeString() }}</p>
    @endif
    @foreach ($sheetEncoders as $sheet)
        <p>{{ $sheet['judge'] }}@if ($sheet['phase'] !== null) · Phase {{ $sheet['phase'] }}@endif sheet encoders: {{ $sheet['encoders'] === [] ? 'Not recorded' : implode(', ', $sheet['encoders']) }}</p>
    @endforeach
    <p>Confidential: do not show to judges during blind judging.</p>
    @php($additionalPhases = $contest->category->type === 'individual' ? array_slice($contest->individualPhases(), 1) : [])
    <table>
        <thead>
            <tr>
                <th>Rank</th>
                @if ($phase !== null)
                    <th>Blind Code</th>
                    <th>Total Score</th>
                @else
                    <th>Division</th>
                    <th>Blind Code</th>
                    @foreach ($additionalPhases as $additionalPhase)
                        <th>Phase {{ $additionalPhase }} Blind Code</th>
                    @endforeach
                    <th>Contestant / Team</th>
                    <th>Rank Sum / Score</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @forelse ($results as $result)
                <tr>
                    @if ($phase !== null)
                        <td>{{ $result->rank ?? '—' }}</td>
                        <td>{{ $result->contestant->phaseCodes->first()?->code ?? $result->contestant->pen_name }}</td>
                        <td>{{ $result->total_score !== null ? number_format((float) $result->total_score, 2) : '—' }}</td>
                    @else
                        <td>{{ $result->is_disqualified ? 'DQ' : ($result->needs_committee_decision ? 'Awaiting tie-breaker' : ($result->final_rank ?? '—')) }}</td>
                        <td>{{ $result->contestant->division?->code ?? '—' }}</td>
                        <td>{{ $result->contestant->pen_name }}</td>
                        @foreach ($additionalPhases as $additionalPhase)
                            <td>{{ $result->contestant->phaseCodes->firstWhere('phase', $additionalPhase)?->code ?? '—' }}</td>
                        @endforeach
                        <td>{{ $result->contestant->full_name }}</td>
                        <td>{{ $result->rank_sum ?? '—' }}</td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ $phase !== null ? 3 : (5 + count($additionalPhases)) }}">No saved results.@if ($preliminary ?? false) Ask an administrator to recompute the contest tabulation.@endif</td></tr>
            @endforelse
        </tbody>
    </table>
    @unless ($preliminary ?? false)
        <p class="signature"><span>{{ $validator?->name ?? 'Validator' }}<br>Validator's signature over printed name</span></p>
    @endunless
    </section>
    @endforeach
</body>
</html>
