<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>NSPC 2027 - List of Delegates</title>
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
    <h1>NATIONAL SCHOOLS<br>PRESS CONFERENCE (NSPC) 2027</h1>
    <h2>LIST OF DELEGATES</h2>
    <p>Includes all rank 1 results, including ties. Unpublished results are provisional.</p>
    @foreach (['individual' => 'A. List of Participants for Individual Contests', 'group' => 'B. List of Participants for Group Contests'] as $type => $heading)
        <section>
            <h2>{{ $heading }}</h2>
            @forelse ($contests->where('category.type', $type) as $contest)
                @php
                    $results = $contest->finalResults->where('final_rank', 1);
                    $rows = [];

                    if ($type === 'group') {
                        foreach ($results as $result) {
                            $entry = $result->contestant;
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
                        }
                    }

                    $rowspans = array_fill(0, count($rows), []);
                    foreach (['rank', 'school', 'division', 'coach'] as $column) {
                        $start = 0;
                        while ($start < count($rows)) {
                            $value = mb_strtolower(trim((string) ($rows[$start][$column] ?? '')));
                            $end = $start + 1;
                            if ($value !== '') {
                                while ($end < count($rows) && mb_strtolower(trim((string) ($rows[$end][$column] ?? ''))) === $value) {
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
                <h3>{{ $contest->category->name }} · {{ $contest->level }} · {{ $contest->language }} ({{ ucfirst($contest->status) }})</h3>
                <table>
                    <thead>
                        @if ($type === 'individual')
                            <tr>
                                <th>Rank</th><th>Complete Name</th><th>Gender</th><th>School</th>
                                <th>Division</th><th>Coach</th><th>School Paper</th>
                            </tr>
                        @else
                            <tr>
                                <th>Rank</th><th>Complete Name</th><th>Role/Task</th><th>Gender</th>
                                <th>School</th><th>Division</th><th>Coach</th>
                            </tr>
                        @endif
                    </thead>
                    <tbody>
                        @if ($type === 'individual')
                            @foreach ($results as $result)
                                @php
                                    $entry = $result->contestant;
                                @endphp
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
                        @else
                            @forelse ($rows as $rowIndex => $row)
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
                            @empty
                                <tr><td colspan="7">No team members registered for this result.</td></tr>
                            @endforelse
                        @endif
                    </tbody>
                </table>
            @empty
                <p>No rank 1 results available.</p>
            @endforelse
        </section>
    @endforeach
</body>
</html>
