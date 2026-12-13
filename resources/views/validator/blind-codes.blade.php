<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Phase {{ $phase }} Blind Codes</title>
    <style>
        body { font-family: "Bookman Old Style", "URW Bookman", serif; margin: 24px; color: #111; }
        h1, h2 { margin: 0; text-align: center; }
        h1 { font-size: 20px; }
        h2 { margin-top: 6px; font-size: 14px; }
        table { width: 100%; border-collapse: collapse; margin-top: 24px; }
        th, td { border: 1px solid #777; padding: 10px; text-align: center; }
        th { background: #eee; }
        td strong { font-size: 20pt; }
        .print-button { margin: 16px auto; display: block; }
        @media print { .print-button { display: none; } }
    </style>
</head>
<body>
    <button type="button" class="print-button" onclick="window.print()">Print</button>
    <h1>Phase {{ $phase }} Blind Codes</h1>
    <h2>{{ $contest->category->name }} · {{ $contest->level }} · {{ $contest->language }}</h2>
    <table>
        <thead>
            <tr>
                <th>Sequence</th>
                <th>Blind Code</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($codes as $index => $code)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td><strong>{{ $code->code }}</strong></td>
                </tr>
            @empty
                <tr>
                    <td colspan="2">No blind codes are available for this phase.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
