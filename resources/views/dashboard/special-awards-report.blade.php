<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { size: A4 landscape; margin: 12mm; }
        body { font-family: Georgia, serif; color: #111; }
        h1, h2 { text-align: center; } h1 { font-size: 19px; } h2, h3 { font-size: 15px; } h4 { margin-bottom: 6px; }
        p, table { font-size: 12px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 18px; }
        th, td { border: 1px solid #777; padding: 5px; text-align: left; }
        th { background: #eee; }
        @media print { .print-button { display: none; } thead { display: table-header-group; } tr { break-inside: avoid; } }
    </style>
</head>
<body>
    <button class="print-button" type="button" onclick="window.print()">Print</button>
    <h1>Regional Schools Press Conference</h1>
    <h2>{{ $title }}</h2>
    <p>Generated: {{ now()->format('M j, Y g:i A T') }}. Current results include unlocked contests and may change; printing does not verify or lock results.</p>
    <p>Filters: {{ $filterDescription }}</p>
    @forelse ($contestAwards as $contestAward)
        @php($contest = $contestAward['contest'])
        <section>
            <h3>{{ $contest->category->name }} · {{ $contest->level }} · {{ $contest->language }} ({{ ucfirst($contest->status) }})</h3>
            @foreach ($contestAward['awards'] as $award)
                <h4>{{ $award['display_title'] ?? $award['title'] }} — {{ $award['scope'] }} · {{ $award['metric_label'] }}</h4>
                @if ($award['provisional'] ?? false)
                    <p>Provisional: some assigned judges have not submitted or some candidates have incomplete scores. Only candidates scored by all submitted judges are ranked.</p>
                @endif
                @if (! $award['configured'])
                    <p>Matching rubric criterion or group not configured.@if ($award['criterion_name']) Required: {{ $award['criterion_name'] }}.@endif</p>
                @else
                    <table>
                        <thead><tr><th>Rank</th><th>Blind code</th><th>{{ $award['scope'] === 'Team' ? 'Team' : 'Learner-contestant' }}</th><th>Team / Role</th><th>School</th><th>Division</th><th>{{ $award['metric_label'] }}</th></tr></thead>
                        <tbody>
                            @forelse ($award['entries'] as $entry)
                                <tr>
                                    <td>{{ $entry['award_rank'] }}@if ($entry['announced_override'] ?? false) (announced)@endif</td><td>{{ $entry['blind_code'] }}</td><td>{{ $entry['name'] }}</td>
                                    <td>{{ $award['scope'] === 'Team' ? '—' : $entry['team_name'].' / '.$entry['role'] }}</td>
                                    <td>{{ $entry['school'] ?: '—' }}</td>
                                    <td>
                                        {{ $entry['division'] }}
                                        @if ($entry['team_schools'] !== [])
                                            <div>Composite schools: {{ implode(', ', $entry['team_schools']) }}</div>
                                        @endif
                                    </td>
                                    <td>{{ $entry['metric_value'] === null ? '—' : (in_array($award['metric_label'], ['Final team rank', 'Rank sum'], true) ? (int) $entry['metric_value'] : number_format((float) $entry['metric_value'], 2)) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="7">No matching eligible entries.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                @endif
            @endforeach
        </section>
    @empty
        <p>No contest configurations available.</p>
    @endforelse
    <p>____________________________<br>Validator's signature over printed name</p>
</body>
</html>
