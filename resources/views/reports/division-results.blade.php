<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Consolidated Division Results</title>
    <style>
        body { font-family: "Bookman Old Style", "URW Bookman", serif; font-size: 12px; }
        h1 { font-size: 18px; text-align: center; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        th, td { border: 1px solid #777; padding: 7px; }
        th { background: #eee; }
    </style>
</head>
<body>
    <h1>Consolidated Results — {{ $division->code }} {{ $division->name }}</h1>
    <table>
        <thead>
            <tr><th>Contest</th><th>Level</th><th>Language</th><th>Blind Code</th><th>Rank</th><th>Status</th></tr>
        </thead>
        <tbody>
            @foreach ($contestants as $contestant)
                <tr>
                    <td>{{ $contestant->contest->category->name }}</td>
                    <td>{{ $contestant->contest->level }}</td>
                    <td>{{ $contestant->contest->language }}</td>
                    <td>{{ $contestant->pen_name }}</td>
                    <td>{{ $contestant->finalResult->final_rank ?? '—' }}</td>
                    <td>{{ $contestant->finalResult->is_disqualified ? 'Disqualified' : 'Eligible' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
