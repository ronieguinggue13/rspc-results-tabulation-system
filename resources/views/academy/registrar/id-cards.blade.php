<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Academy ID Cards</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        @page { size: A4 portrait; margin: 12mm; }
        body { font-family: Georgia, serif; color: #111827; background: #e5e7eb; }
        .controls { max-width: 1000px; margin: 16px auto; padding: 20px; background: white; }
        .cards { max-width: 900px; margin: 20px auto; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
        .card { min-height: 220px; border: 2px solid #312e81; border-radius: 10px; padding: 12px; background: white; display: grid; grid-template-columns: 1fr 100px; break-inside: avoid; overflow-wrap: anywhere; }
        .brand { display: flex; align-items: center; gap: 8px; font-size: 13px; font-weight: bold; color: #312e81; }
        .logo { max-width: 48px; max-height: 48px; object-fit: contain; }
        .role { margin-top: 10px; font-size: 12px; font-weight: bold; }
        .name { margin: 8px 0; font-size: 17px; font-weight: bold; }
        .detail { font-size: 11px; }
        .qr { display: flex; flex-direction: column; align-items: center; justify-content: center; font-size: 9px; text-align: center; }
        .qr canvas { width: 92px !important; height: 92px !important; }
        @media (max-width: 700px) { .cards { grid-template-columns: 1fr; } }
        @media print { body { background: white; } .controls { display: none; } .cards { max-width: none; margin: 0; grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    </style>
</head>
<body>
    <div class="controls">
        <h1 class="text-xl font-semibold">Caraga Regional Journalism Academy ID Cards</h1>
        <p class="mt-2 text-sm">Cards use the current Academy attendance roster, including judges as external speakers. Manually entered speaker names are temporary and not enrolled. IDs and QR codes are for identification only, not authentication.</p>
        <p class="mt-1 text-sm">Manual speakers have no recorded category, division or document checklist, so those filters exclude them.</p>
        @if ($errors->any())<div class="mt-3 rounded bg-red-50 p-3 text-red-800" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <form method="POST" action="{{ route('academy.registrar.id-cards') }}" class="mt-4 space-y-3">
            @csrf
            @include('academy.registrar.filter-fields', ['includeSpeakers' => true])
            <div class="grid gap-3 sm:grid-cols-2">
                <label class="block text-sm">Internal resource speakers (one name per line)
                    <textarea name="internal_speakers" maxlength="20000" rows="3" class="mt-1 block w-full rounded-md border-gray-300">{{ $internalSpeakers }}</textarea>
                </label>
                <label class="block text-sm">External resource speakers (one name per line)
                    <textarea name="external_speakers" maxlength="20000" rows="3" class="mt-1 block w-full rounded-md border-gray-300">{{ $externalSpeakers }}</textarea>
                </label>
            </div>
            <button type="submit" class="rounded-md bg-indigo-700 px-4 py-2 text-sm text-white">Generate ID cards</button>
            <a href="{{ route('academy.registrar.id-cards') }}" class="px-3 text-sm text-indigo-700">Clear</a>
        </form>
        <button type="button" class="mt-4 rounded-md border border-indigo-700 px-4 py-2 text-sm text-indigo-700" onclick="Promise.resolve(window.qrCardsReady).then(() => window.print())">Print ID cards</button>
        <a href="{{ route('academy.registrar.index', ['filters' => $filters]) }}" class="ml-3 text-sm text-indigo-700">Back to Academy registrar</a>
    </div>
    <main class="cards">
        @forelse ($cards as $card)
            <article class="card">
                <div>
                    <div class="brand">
                        @if ($branding['academy'])<img class="logo" src="{{ route('academy.branding.show', 'academy') }}" alt="Academy logo">@endif
                        <span>Caraga Regional Journalism Academy</span>
                    </div>
                    <div class="role">{{ $card['role'] }}</div>
                    <h2 class="name">{{ $card['name'] }}</h2>
                    @if ($card['division'] !== '—')<div class="detail">Division: {{ $card['division'] }}</div>@endif
                    @if ($card['school'] !== '—')<div class="detail">{{ $card['school'] }}</div>@endif
                    @if ($card['codes'])<div class="detail">Events: {{ $card['codes'] }}</div>@endif
                    <div class="detail">{{ $card['identifier'] }}</div>
                </div>
                <div class="qr"><canvas data-qr-payload="{{ $card['identifier'] }}" data-qr-color="#312e81"></canvas><span>Academy ID</span></div>
            </article>
        @empty
            <p>No matching Academy ID-card records.</p>
        @endforelse
    </main>
</body>
</html>
