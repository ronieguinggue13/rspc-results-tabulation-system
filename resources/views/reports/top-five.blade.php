<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Top 5 Results</title>
    <style>
        @page { size: A4 landscape; margin: 12mm; }
        body { font-family: Georgia, serif; color: #111; }
        h1, h2 { text-align: center; }
        h1 { font-size: 19px; }
        h2, h3 { font-size: 15px; }
        p, table { font-size: 12px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        th, td { border: 1px solid #777; padding: 5px; text-align: left; }
        th { background: #eee; }
        @media print { .print-button { display: none; } thead { display: table-header-group; } tr { break-inside: avoid; } }
    </style>
</head>
<body>
    <button class="print-button" type="button" onclick="window.print()">Print</button>
    <h1>Regional Schools Press Conference</h1>
    <h2>Top 5 Results</h2>
    <p>Includes ranked results from all contest statuses. Unpublished results are provisional. Ties at rank 5 are included.</p>
    <p>Confidential: do not show to judges during blind judging.</p>
    @forelse ($contests as $contest)
        @php $topFive = $contest->finalResults->where('final_rank', '<=', 5); @endphp
        @if ($topFive->isNotEmpty())
            <section>
                <h3>{{ $contest->category->name }} · {{ $contest->level }} · {{ $contest->language }} ({{ ucfirst($contest->status) }})</h3>
                <table>
                    <thead><tr><th>Rank</th><th>Division</th><th>Entry / Learner-contestants</th><th>School</th><th>National qualifier</th><th>Enhancement cliniquing</th></tr></thead>
                    <tbody>
                        @foreach ($topFive as $result)
                            @php
                                $entry = $result->contestant;
                                $automaticContestants = $automaticSelections['contestants'][$contest->id] ?? [];
                                $automaticMembers = $automaticSelections['team_members'][$contest->id] ?? [];
                            @endphp
                            <tr>
                                <td>{{ $result->final_rank }}</td>
                                <td>{{ $entry->division->code }}</td>
                                <td>
                                    {{ $entry->full_name }}
                                    @if ($contest->category->type === 'group')
                                        @foreach ($entry->teamMembers as $member)<div>{{ $member->name }}</div>@endforeach
                                    @endif
                                </td>
                                <td>{{ $entry->school }}</td>
                                <td>
                                    @if ($contest->category->type === 'individual' && ! $entry->is_excluded_from_national_qualifiers && ($entry->is_national_qualifier || isset($automaticContestants[$entry->id]))) Yes
                                    @elseif ($contest->category->type === 'group') {{ $entry->teamMembers->filter(fn ($member) => ! $member->is_excluded_from_national_qualifiers && ($member->is_national_qualifier || isset($automaticMembers[$member->id])))->pluck('name')->implode(', ') ?: '—' }}
                                    @else — @endif
                                </td>
                                <td>
                                    @if ($contest->category->type === 'individual' && ! $entry->is_excluded_from_national_qualifiers && ($entry->is_in_enhancement_cliniquing || isset($automaticContestants[$entry->id]))) Yes
                                    @elseif ($contest->category->type === 'group') {{ $entry->teamMembers->filter(fn ($member) => ! $member->is_excluded_from_national_qualifiers && ($member->is_in_enhancement_cliniquing || isset($automaticMembers[$member->id])))->pluck('name')->implode(', ') ?: '—' }}
                                    @else — @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
        @endif
    @empty
        <p>No ranked results available.</p>
    @endforelse
    @if ($automaticQualifiers !== [])
        <section>
            <h2>Automatic National Qualifiers and Enhancement Cliniquing</h2>
            <p>Includes all rank-one individual contestants, rank-one CDP/OP team members, and the specified top broadcast special-award performers.</p>
            <table>
                <thead><tr><th>Contest</th><th>Level / Medium</th><th>Rank</th><th>Learner-contestant</th><th>Team</th><th>Automatic qualification</th></tr></thead>
                <tbody>
                    @foreach ($automaticQualifiers as $qualifier)
                        <tr>
                            <td>{{ $qualifier['contest']->category->name }}</td>
                            <td>{{ $qualifier['contest']->level }} / {{ $qualifier['contest']->language }}</td>
                            <td>{{ $qualifier['rank'] ?? '—' }}</td>
                            <td>{{ $qualifier['learner']->name ?? $qualifier['learner']->full_name }}</td>
                            <td>{{ $qualifier['contestant']->full_name }}</td>
                            <td>{{ implode(', ', $qualifier['reasons']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @endif
</body>
</html>
