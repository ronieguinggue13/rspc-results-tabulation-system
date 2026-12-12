<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Overall Division Standings</title>
    <style>
        body { font-family: "Bookman Old Style", "URW Bookman", serif; font-size: 12px; }
        h1 { font-size: 18px; text-align: center; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        th, td { border: 1px solid #777; padding: 7px; }
        th { background: #eee; }
    </style>
</head>
<body>
    <h1>Overall Division Standings</h1>
    <table>
        <thead><tr><th>Rank</th><th>Division</th><th>Total Points</th></tr></thead>
        <tbody>
            @foreach ($standings as $division)
                <tr>
                    <td>{{ $division['rank'] }}</td>
                    <td>{{ $division['division_code'] }} · {{ $division['division_name'] }}</td>
                    <td>{{ number_format($division['total_points'], 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
