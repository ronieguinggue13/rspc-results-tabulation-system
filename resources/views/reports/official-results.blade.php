<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Official Results</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #111; }
        h1 { font-size: 18px; text-align: center; }
        h2 { font-size: 14px; text-align: center; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        th, td { border: 1px solid #777; padding: 7px; text-align: left; }
        th { background: #eee; }
        .rank { width: 45px; text-align: center; }
    </style>
</head>
<body>
    <h1>Regional Schools Press Conference</h1>
    <h2>{{ $contest->category->name }} · {{ $contest->level }} · {{ $contest->language }}</h2>
    <table>
        <thead>
            <tr>
                <th class="rank">Rank</th>
                <th>Division</th>
                <th>Blind Code</th>
                <th>Contestant / Entry</th>
                <th>Rank Sum / Score</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($results as $result)
                <tr>
                    <td class="rank">{{ $result->final_rank }}</td>
                    <td>{{ $result->contestant->division->code }}</td>
                    <td>{{ $result->contestant->pen_name }}</td>
                    <td>{{ $result->contestant->full_name }}</td>
                    <td>{{ $result->rank_sum }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
