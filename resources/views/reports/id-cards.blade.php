<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        body { margin: 0; font-family: "Bookman Old Style", "URW Bookman", serif; background: #e5e7eb; color: #111827; }
        .toolbar { position: sticky; top: 0; z-index: 10; display: flex; justify-content: space-between; padding: 12px 20px; background: #fff; border-bottom: 1px solid #d1d5db; }
        .toolbar button { border: 0; border-radius: 6px; background: #4338ca; color: #fff; padding: 10px 16px; font-weight: 700; cursor: pointer; }
        .page-heading { text-align: center; padding: 18px 12px 8px; }
        .page-heading h1 { margin: 0; font-size: 20px; text-transform: uppercase; }
        .cards { max-width: 900px; margin: 12px auto 30px; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px; }
        .id-card { height: 250px; box-sizing: border-box; overflow: hidden; border: 2px solid #1f2937; border-radius: 12px; background: #fff; display: grid; grid-template-columns: 1fr 110px; }
        .card-main { padding: 18px 16px; display: flex; flex-direction: column; }
        .brand { color: #3730a3; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; }
        .role { margin-top: 14px; color: #fff; background: #4338ca; align-self: flex-start; border-radius: 999px; padding: 5px 10px; font-size: 11px; font-weight: 700; text-transform: uppercase; }
        .name { margin: 12px 0 4px; font-size: 18px; line-height: 1.15; font-weight: 800; text-transform: uppercase; }
        .detail { font-size: 11px; line-height: 1.35; }
        .identifier { margin-top: auto; font-size: 12px; font-weight: 800; border-top: 1px solid #d1d5db; padding-top: 8px; }
        .qr-side { background: #f8fafc; border-left: 1px solid #d1d5db; display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 8px; }
        .qr-side canvas { width: 92px !important; height: 92px !important; }
        .qr-side span { margin-top: 6px; font-size: 9px; text-transform: uppercase; }
        @media (max-width: 760px) { .cards { grid-template-columns: 1fr; padding: 0 12px; } }
        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .page-heading { padding: 0 0 10px; }
            .cards { max-width: none; margin: 0; gap: 12px; }
            .id-card { break-inside: avoid; height: 230px; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <strong>RSPC ID Cards</strong>
        <button type="button" onclick="window.print()">Print ID Cards</button>
    </div>
    <header class="page-heading">
        <h1>{{ $title }}</h1>
    </header>
    <main class="cards">
        @forelse ($cards as $card)
            <article class="id-card">
                <section class="card-main">
                    <div class="brand">Regional Schools Press Conference</div>
                    <div class="role">{{ $card['kind'] }}</div>
                    <h2 class="name">{{ $card['name'] }}</h2>
                    @if ($card['detail'])
                        <div class="detail">{{ $card['detail'] }}</div>
                    @endif
                    @if ($card['secondary'])
                        <div class="detail">{{ $card['secondary'] }}</div>
                    @endif
                    @if ($card['event'])
                        <div class="detail">{{ $card['event'] }}</div>
                    @endif
                    <div class="identifier">{{ $card['identifier'] }}</div>
                </section>
                <aside class="qr-side">
                    <canvas data-qr-payload="{{ $card['payload'] }}"></canvas>
                    <span>Scan ID</span>
                </aside>
            </article>
        @empty
            <p>No ID-card records are available.</p>
        @endforelse
    </main>
</body>
</html>
