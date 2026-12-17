<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Official Results</title>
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
    <h2>Official Results</h2>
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
            $rows = [];

            foreach ($results as $result) {
                $entry = $result->contestant;

                if ($contest->category->type === 'group') {
                    foreach ($entry->teamMembers as $member) {
                        $rows[] = [
                            'rank' => $result->final_rank,
                            'name' => $member->name,
                            'role' => $member->role,
                            'gender' => $member->gender,
                            'school' => $member->school ?: $entry->school,
                            'division' => $entry->division?->code ?? '—',
                            'coach' => $entry->coach,
                        ];
                    }
                } elseif ($contest->category->type === 'school_paper') {
                    $rows[] = [
                        'rank' => $result->final_rank,
                        'paper' => $entry->school_paper_name,
                        'adviser' => $entry->coach,
                        'school' => $entry->school,
                        'division' => $entry->division?->code ?? '—',
                        'school_head' => $entry->school_head,
                    ];
                }
            }

            $mergedColumns = match ($contest->category->type) {
                'group' => ['rank', 'school', 'division', 'coach'],
                'school_paper' => ['rank', 'division', 'adviser', 'school'],
                default => [],
            };
            $rowspans = array_fill(0, count($rows), []);

            foreach ($mergedColumns as $column) {
                $start = 0;
                while ($start < count($rows)) {
                    $value = mb_strtolower(trim((string) ($rows[$start][$column] ?? '')));
                    $end = $start + 1;

                    if ($value !== '') {
                        while (
                            $end < count($rows)
                            && mb_strtolower(trim((string) ($rows[$end][$column] ?? ''))) === $value
                        ) {
                            $end++;
                        }
                    }

                    if ($end - $start > 1) {
                        $rowspans[$start][$column] = $end - $start;
                        for ($rowIndex = $start + 1; $rowIndex < $end; $rowIndex++) {
                            $rowspans[$rowIndex][$column] = 0;
                        }
                    }

                    $start = $end;
                }
            }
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
                        @if ($contest->category->type === 'individual')
                            @foreach ($results as $result)
                                @php $entry = $result->contestant; @endphp
                                <tr>
                                    <td>{{ $result->final_rank }}</td>
                                    <td>{{ $entry->full_name }}</td>
                                    <td>{{ $entry->gender }}</td>
                                    <td>{{ $entry->school }}</td>
                                    <td>{{ $entry->division->code }}</td>
                                    <td>{{ $entry->coach }}</td>
                                    <td>{{ $entry->school_paper_name }}</td>
                                </tr>
                            @endforeach
                        @elseif ($contest->category->type === 'group')
                            @foreach ($rows as $rowIndex => $row)
                                @php
                                    $rankSpan = $rowspans[$rowIndex]['rank'] ?? 1;
                                    $schoolSpan = $rowspans[$rowIndex]['school'] ?? 1;
                                    $divisionSpan = $rowspans[$rowIndex]['division'] ?? 1;
                                    $coachSpan = $rowspans[$rowIndex]['coach'] ?? 1;
                                @endphp
                                <tr>
                                    @if ($rankSpan !== 0)
                                        <td @if ($rankSpan > 1) rowspan="{{ $rankSpan }}" @endif>{{ $row['rank'] }}</td>
                                    @endif
                                    <td>{{ $row['name'] }}</td>
                                    <td>{{ $row['role'] }}</td>
                                    <td>{{ $row['gender'] }}</td>
                                    @if ($schoolSpan !== 0)
                                        <td @if ($schoolSpan > 1) rowspan="{{ $schoolSpan }}" @endif>{{ $row['school'] }}</td>
                                    @endif
                                    @if ($divisionSpan !== 0)
                                        <td @if ($divisionSpan > 1) rowspan="{{ $divisionSpan }}" @endif>{{ $row['division'] }}</td>
                                    @endif
                                    @if ($coachSpan !== 0)
                                        <td @if ($coachSpan > 1) rowspan="{{ $coachSpan }}" @endif>{{ $row['coach'] }}</td>
                                    @endif
                                </tr>
                            @endforeach
                        @elseif ($contest->category->type === 'school_paper')
                            @foreach ($rows as $rowIndex => $row)
                                @php
                                    $rankSpan = $rowspans[$rowIndex]['rank'] ?? 1;
                                    $divisionSpan = $rowspans[$rowIndex]['division'] ?? 1;
                                    $adviserSpan = $rowspans[$rowIndex]['adviser'] ?? 1;
                                    $schoolSpan = $rowspans[$rowIndex]['school'] ?? 1;
                                @endphp
                                <tr>
                                    @if ($rankSpan !== 0)
                                        <td @if ($rankSpan > 1) rowspan="{{ $rankSpan }}" @endif>{{ $row['rank'] }}</td>
                                    @endif
                                    <td>{{ $row['paper'] }}</td>
                                    @if ($adviserSpan !== 0)
                                        <td @if ($adviserSpan > 1) rowspan="{{ $adviserSpan }}" @endif>{{ $row['adviser'] }}</td>
                                    @endif
                                    @if ($schoolSpan !== 0)
                                        <td @if ($schoolSpan > 1) rowspan="{{ $schoolSpan }}" @endif>{{ $row['school'] }}</td>
                                    @endif
                                    @if ($divisionSpan !== 0)
                                        <td @if ($divisionSpan > 1) rowspan="{{ $divisionSpan }}" @endif>{{ $row['division'] }}</td>
                                    @endif
                                    <td>{{ $row['school_head'] }}</td>
                                </tr>
                            @endforeach
                        @endif
                    </tbody>
                </table>
            </section>
        @endif
    @empty
        <p>No ranked results available.</p>
    @endforelse
</body>
</html>
