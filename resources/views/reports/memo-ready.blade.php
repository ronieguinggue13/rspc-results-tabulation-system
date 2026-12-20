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
        nav.print-button { display: inline-flex; align-items: center; gap: 8px; margin: 8px; }
        nav.print-button a { display: inline-block; padding: 6px 10px; border: 1px solid #3730a3; border-radius: 4px; color: #3730a3; text-decoration: none; }
        nav.print-button a[aria-current] { background: #3730a3; color: white; }
        @media print {
            .print-button { display: none; }
            thead { display: table-header-group; }
            tr { break-inside: avoid; }
        }
    </style>
</head>
<body>
    <button class="print-button" type="button" onclick="window.print()">Print</button>
    <nav class="print-button" aria-label="Sort memo-ready results">
        <span>Sort by:</span>
        <a href="{{ route('admin.reports.memo-ready', ['range' => $range, 'sort' => 'category']) }}" @if ($sort === 'category') aria-current="true" @endif>Event category</a>
        <a href="{{ route('admin.reports.memo-ready', ['range' => $range, 'sort' => 'level-medium']) }}" @if ($sort === 'level-medium') aria-current="true" @endif>Level and medium</a>
    </nav>
    <h1>NATIONAL SCHOOLS<br>PRESS CONFERENCE (NSPC) 2027</h1>
    <h2>LIST OF DELEGATES</h2>
    <p>Individual: top {{ $limits['individual'] }} · Group: top {{ $limits['group'] }}. National qualifier marks include automatic and manually selected qualifiers, excluding removed learners.</p>
    @foreach (['individual' => 'A. List of Participants for Individual Contests', 'group' => 'B. List of Participants for Group Contests'] as $type => $heading)
        <section>
            <h2>{{ $heading }}</h2>
            @forelse ($contests->where('category.type', $type) as $contest)
                @php
                    $results = $contest->finalResults->where('final_rank', '<=', $limits[$type]);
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
                                    'division' => $entry->division?->name ?? '—',
                                    'coach' => $entry->coach,
                                    'school_paper' => $entry->schoolPaperOrStation($contest->category),
                                    'qualifier' => ! $member->is_excluded_from_national_qualifiers
                                        && ($member->is_national_qualifier || isset($automatic['team_members'][$contest->id][$member->id])),
                                ];
                            }
                        }
                    }

                    $rowspans = array_fill(0, count($rows), []);
                    foreach (['rank', 'school', 'division', 'coach', 'school_paper'] as $column) {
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
                <h3>{{ $contest->level }} · {{ $contest->language }} · {{ $contest->category->name }}</h3>
                <table>
                    <thead>
                        @if ($type === 'individual')
                            <tr>
                                <th>Rank</th><th>Complete Name</th><th>Gender</th><th>School</th>
                                <th>Division</th><th>Coach</th><th>School Paper</th><th>National Qualifier</th>
                            </tr>
                        @else
                            <tr>
                                <th>Rank</th><th>Complete Name</th><th>Role/Task</th><th>Gender</th>
                                <th>School</th><th>Division</th><th>Coach</th><th>School Paper / Station</th><th>National Qualifier</th>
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
                                    <td>{{ $entry->division->name }}</td>
                                    <td>{{ $entry->coach }}</td>
                                    <td>{{ $entry->school_paper_name }}</td>
                                    <td>{{ ! $entry->is_excluded_from_national_qualifiers && ($entry->is_national_qualifier || isset($automatic['contestants'][$contest->id][$entry->id])) ? 'Yes' : '—' }}</td>
                                </tr>
                            @endforeach
                        @else
                            @forelse ($rows as $rowIndex => $row)
                                @php
                                    $rankSpan = $rowspans[$rowIndex]['rank'] ?? 1;
                                    $schoolSpan = $rowspans[$rowIndex]['school'] ?? 1;
                                    $divisionSpan = $rowspans[$rowIndex]['division'] ?? 1;
                                    $coachSpan = $rowspans[$rowIndex]['coach'] ?? 1;
                                    $paperSpan = $rowspans[$rowIndex]['school_paper'] ?? 1;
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
                                    @if ($paperSpan !== 0)
                                        <td @if ($paperSpan > 1) rowspan="{{ $paperSpan }}" @endif>{{ $row['school_paper'] }}</td>
                                    @endif
                                    <td>{{ $row['qualifier'] ? 'Yes' : '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="9">No team members registered for this result.</td></tr>
                            @endforelse
                        @endif
                    </tbody>
                </table>
            @empty
                <p>No @if ($limits[$type] === 1) rank 1 @else top {{ $limits[$type] }} @endif results available.</p>
            @endforelse
        </section>
    @endforeach
</body>
</html>
