<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ ucfirst($contestType) }} Contest Phase {{ $phase }} Blind Codes</title>
    <style>
        body { font-family: "Bookman Old Style", "URW Bookman", serif; margin: 24px; color: #111; }
        h1, h2, p { margin: 0; text-align: center; }
        h1 { font-size: 20px; text-transform: uppercase; }
        h2 { margin-top: 6px; font-size: 14px; text-transform: uppercase; }
        p { margin-top: 5px; font-size: 12px; }
        .print-button { margin: 16px auto; display: block; padding: 8px 18px; }
        .notice { max-width: 800px; margin: 16px auto; padding: 12px; border: 1px solid #a16207; background: #fef9c3; }
        .blind-code-sheet + .blind-code-sheet { break-before: page; page-break-before: always; margin-top: 48px; }
        @media print {
            @page { margin: 12mm; }
            body { margin: 0; }
            .print-button, .notice { display: none; }
            .blind-code-sheet + .blind-code-sheet { margin-top: 0; }
        }
    </style>
    @include('validator.partials.blind-code-card-styles')
</head>
<body>
    @if (count($sheets) > 0)
        <button type="button" class="print-button" onclick="window.print()">Print all blind codes</button>
    @else
        <div class="notice"><p>No eligible {{ $contestType }} contests are available for this phase.</p></div>
    @endif
    @if ($skipped->isNotEmpty())
        <div class="notice">
            <p>The following contests were skipped because Phase {{ $phase - 1 }} has not been verified:</p>
            <ul>
                @foreach ($skipped as $skippedContest)
                    <li>{{ $skippedContest->category->name }} · {{ $skippedContest->level }} · {{ $skippedContest->language }}</li>
                @endforeach
            </ul>
        </div>
    @endif
    @foreach ($sheets as $sheet)
        @php($contest = $sheet['contest'])
        @php($codes = $sheet['codes'])
        <article class="blind-code-sheet">
            <h1>Regional Schools Press Conference</h1>
            <h2>{{ $contest->category->name }}</h2>
            <p>{{ $contest->level }} · {{ $contest->language }} · Phase {{ $phase }} Blind Codes</p>
            @include('validator.partials.blind-code-cards', ['codes' => $codes])
        </article>
    @endforeach
</body>
</html>
