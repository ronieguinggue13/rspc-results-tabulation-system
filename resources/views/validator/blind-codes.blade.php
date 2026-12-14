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
        .print-button { margin: 16px auto; display: block; }
        @media print {
            @page { margin: 12mm; }
            body { margin: 0; }
            .print-button { display: none; }
        }
    </style>
    @include('validator.partials.blind-code-card-styles')
</head>
<body>
    <button type="button" class="print-button" onclick="window.print()">Print</button>
    @if ($regenerated)
        <p style="text-align: center; font-weight: bold;">New blind codes assigned for this phase. Previously printed codes are invalid.</p>
    @endif
    <h1>Phase {{ $phase }} Blind Codes</h1>
    <h2>{{ $contest->category->name }} · {{ $contest->level }} · {{ $contest->language }}</h2>
    @include('validator.partials.blind-code-cards', ['codes' => $codes])
</body>
</html>
