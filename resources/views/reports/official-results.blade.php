<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Official Results</title>
    <style>
        body { font-family: "Bookman Old Style", "URW Bookman", serif; font-size: 12px; color: #111; }
        h1 { font-size: 18px; text-align: center; }
        h2 { font-size: 14px; text-align: center; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        th, td { border: 1px solid #777; padding: 7px; text-align: left; }
        th { background: #eee; }
        .rank { width: 45px; text-align: center; }
        .confidentiality { text-align: center; font-size: 11px; font-weight: bold; text-transform: uppercase; margin: 10px 0 0; }
        .metadata { text-align: center; font-size: 10px; margin-top: 8px; }
    </style>
</head>
<body>
    <h1>Regional Schools Press Conference</h1>
    <h2>{{ $contest->category->name }} · {{ $contest->level }} · {{ $contest->language }}</h2>
    <p class="metadata">Contest status: {{ $printStatus }} · Generated: {{ $generatedAt->format('Y-m-d H:i:s T') }} · Account: {{ $printedBy }}</p>
    <p class="confidentiality">Treat this document with highest confidentiality. Do not show to judges to ensure blind judging and abstraction.</p>
    <table>
        <thead>
            <tr>
                <th class="rank">Rank</th>
                <th>Division</th>
                <th>Blind Code</th>
                <th>Complete Name</th>
                <th>Rank Sum / Score</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($results as $result)
                <tr>
                    <td class="rank">{{ $result->contestant->announcedRankOverride?->rank ?? $result->final_rank }}</td>
                    <td>{{ $result->contestant->division->code }}</td>
                    <td>{{ $contest->category->type === 'group' ? ($result->contestant->phaseCodes->firstWhere('phase', 1)?->code ?? $result->contestant->pen_name) : $result->contestant->pen_name }}</td>
                    <td>
                        {{ $result->contestant->full_name }}
                        @if ($contest->category->type === 'group')
                            @foreach ($result->contestant->teamMembers as $member)
                                <div>{{ $member->name }}@if ($member->role) — {{ $member->role }}@endif</div>
                            @empty
                                <tr><td colspan="5">No eligible results in the top five.</td></tr>
                            @endforelse
                        @endif
                    </td>
                    <td>{{ $result->rank_sum }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
