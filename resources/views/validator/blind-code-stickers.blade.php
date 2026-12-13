<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Blind-Code Stickers</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; color: #111; background: #e5e7eb; font-family: "Bookman Old Style", "URW Bookman", serif; }
        .toolbar { padding: 16px; text-align: center; background: #fff; }
        .toolbar p { margin: 8px 0; }
        .toolbar button { padding: 8px 16px; }
        .sheet { display: grid; grid-template-columns: repeat(3, 64mm); grid-template-rows: repeat(10, 27mm); width: 192mm; height: 270mm; margin: 12px auto; background: #fff; }
        .sticker { display: flex; align-items: center; justify-content: center; border: 0.2mm dashed #aaa; padding: 2mm; text-align: center; font-size: 21pt; font-weight: bold; line-height: 1.05; overflow-wrap: anywhere; }
        .sticker .long-code { font-size: 17pt; }
        .sticker .extra-long-code { font-size: 12pt; }
        @media print {
            @page { size: A4 portrait; margin: 13.5mm 9mm; }
            body { background: #fff; }
            .toolbar { display: none; }
            .sheet { margin: 0; break-after: page; page-break-after: always; }
            .sheet:last-child { break-after: auto; page-break-after: auto; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <h1>Blind-Code Stickers</h1>
        <p>{{ $contest->category->name }} · {{ $contest->level }} · {{ $contest->language }} · Phase {{ $phase }}</p>
        @if ($sheets->isEmpty())
            <p>No blind codes are available for this contest and phase.</p>
        @else
            <p>A4, 3 columns × 10 rows, two stickers per code. Print at 100% scale with browser headers and footers turned off.</p>
            <button type="button" onclick="window.print()">Print stickers</button>
        @endif
    </div>
    <main>
        @foreach ($sheets as $sheet)
            <section class="sheet" aria-label="Sticker sheet {{ $loop->iteration }}">
                @foreach ($sheet as $code)
                    <div class="sticker"><span @class(['long-code' => strlen($code) > 18 && strlen($code) <= 30, 'extra-long-code' => strlen($code) > 30])>{{ $code }}</span></div>
                @endforeach
            </section>
        @endforeach
    </main>
</body>
</html>
