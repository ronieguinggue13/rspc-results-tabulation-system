<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Memo-ready Results</title>
    <style>
        @page { size: A4 landscape; margin: 12mm; }
        body { font-family: Georgia, serif; color: #111; }
        h1, h2 { text-align: center; }
        h1 { font-size: 19px; }
        h2, h3 { font-size: 15px; }
        p, table { font-size: 11px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        th, td { border: 1px solid #777; padding: 5px; text-align: left; }
        th { background: #eee; }
        @media print {
            .print-button { display: none; }
            thead { display: table-header-group; }
            tr { break-inside: avoid; }
        }
    </style>
</head>
<body>
    <button class="print-button" type="button" onclick="window.print()">Print</button>
    <h1>Regional Schools Press Conference</h1>
    <h2>Memo-ready Results</h2>
    <p>Top 3 individual, top 5 group, and top 10 school-paper placements are listed for each level and medium. Tied placements are included.</p>
    @forelse ($contests as $contest)
        @php
            $limit = match ($contest->category->type) {
                'individual' => 3,
                'group' => 5,
                'school_paper' => 10,
                default => 0,
            };
            $results = $contest->finalResults->where('final_rank', '<=', $limit);
        @endphp
        @if ($results->isNotEmpty())
            <section>
                <h3>{{ $contest->category->name }} · {{ $contest->level }} · {{ $contest->language }}</h3>
                <table>
                    <thead>
                        @if ($contest->category->type === 'individual')
                            <tr>
                                <th>Rank</th><th>Complete Name</th><th>Gender</th><th>School</th>
                                <th>Division</th><th>Coach</th><th>School Paper</th>
                            </tr>
                        @elseif ($contest->category->type === 'group')
                            <tr>
                                <th>Rank</th><th>Complete Name</th><th>Role/Task</th><th>Gender</th>
                                <th>School</th><th>Division</th><th>Coach</th>
                            </tr>
                        @else
                            <tr>
                                <th>Rank</th><th>School Paper</th><th>School Paper Adviser</th>
                                <th>School</th><th>Division</th><th>School Principal/Head</th>
                            </tr>
                        @endif
                    </thead>
                    <tbody>
                        @foreach ($results as $result)
                            @php $entry = $result->contestant; @endphp
                            @if ($contest->category->type === 'individual')
                                <tr>
                                    <td>{{ $result->final_rank }}</td>
                                    <td>{{ $entry->full_name }}</td>
                                    <td>{{ $entry->gender }}</td>
                                    <td>{{ $entry->school }}</td>
                                    <td>{{ $entry->division->code }}</td>
                                    <td>{{ $entry->coach }}</td>
                                    <td>{{ $entry->school_paper_name }}</td>
                                </tr>
                            @elseif ($contest->category->type === 'group')
                                @foreach ($entry->teamMembers as $member)
                                    <tr>
                                        <td>{{ $result->final_rank }}</td>
                                        <td>{{ $member->name }}</td>
                                        <td>{{ $member->role }}</td>
                                        <td>{{ $member->gender }}</td>
                                        <td>{{ $member->school ?: $entry->school }}</td>
                                        <td>{{ $entry->division->code }}</td>
                                        <td>{{ $entry->coach }}</td>
                                    </tr>
                                @endforeach
                            @else
                                <tr>
                                    <td>{{ $result->final_rank }}</td>
                                    <td>{{ $entry->school_paper_name }}</td>
                                    <td>{{ $entry->coach }}</td>
                                    <td>{{ $entry->school }}</td>
                                    <td>{{ $entry->division->code }}</td>
                                    <td>{{ $entry->school_head }}</td>
                                </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            </section>
        @endif
    @empty
        <p>No ranked results available.</p>
    @endforelse
</body>
</html>
