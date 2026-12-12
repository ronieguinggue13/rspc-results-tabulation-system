<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Certificates of Winners</title>
    <style>
        body { font-family: "Bookman Old Style", "URW Bookman", serif; font-size: 12px; }
        h1 { font-size: 18px; text-align: center; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        th, td { border: 1px solid #777; padding: 7px; }
        th { background: #eee; }
    </style>
</head>
<body>
    <h1>Certificates of Winners</h1>
    <table>
        <thead><tr><th>Rank</th><th>Division</th><th>Contest</th><th>Contestant</th><th>Blind Code</th></tr></thead>
        <tbody>
            @foreach ($winners as $winner)
                <tr>
                    <td>{{ $winner['rank'] }}</td>
                    <td>{{ $winner['division_code'] }}</td>
                    <td>{{ $winner['contest_name'] }}</td>
                    <td>{{ $winner['contestant_name'] }}</td>
                    <td>{{ $winner['pen_name'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
