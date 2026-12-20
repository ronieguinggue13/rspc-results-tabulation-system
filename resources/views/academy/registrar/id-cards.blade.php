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
        .cards { max-width: 7in; margin: 20px auto; display: grid; grid-template-columns: repeat(auto-fit, 2in); gap: .12in; }
        .card { box-sizing: border-box; width: 2in; height: 3in; border: 2px solid #312e81; border-radius: 8px; padding: .08in; background: white; break-inside: avoid; overflow: hidden; overflow-wrap: anywhere; }
        .card-content { min-height: 100%; display: flex; flex-direction: column; transform-origin: top left; }
        .brand { display: flex; align-items: center; gap: 4px; font-size: 10px; font-weight: bold; color: #312e81; }
        .logo { max-width: 30px; max-height: 30px; object-fit: contain; }
        .role { margin-top: 5px; font-size: 10px; font-weight: bold; }
        .name { margin: 5px 0; font-size: 13px; line-height: 1.1; font-weight: bold; }
        .detail { font-size: 9px; line-height: 1.2; }
        .stars { color: #a16207; font-size: 15px; line-height: 1.1; }
        .qr { margin-top: auto; display: flex; flex-direction: column; align-items: center; font-size: 8px; text-align: center; }
        .qr canvas { width: .65in !important; height: .65in !important; }
        @media print { body { background: white; } .controls { display: none; } .cards { max-width: none; margin: 0; grid-template-columns: repeat(3, 2in); } }
    </style>
</head>
<body>
    <div class="controls">
        <h1 class="text-xl font-semibold">Caraga Regional Journalism Academy ID Cards</h1>
        <p class="mt-2 text-sm">Cards use the current Academy attendance roster, including judges as external speakers. Manually entered speaker names are temporary and not enrolled. IDs and QR codes are for identification only, not authentication.</p>
        <p class="mt-1 text-sm">Cards are 2 × 3 inches; print at actual size (100%). Stars show the highest recorded learner or coach status: multi-year NSPC placer 5, NSPC placer 4, Academy alumnus 3, otherwise new 2.</p>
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
        <button type="button" class="mt-4 rounded-md border border-indigo-700 px-4 py-2 text-sm text-indigo-700" onclick="Promise.resolve(window.qrCardsReady).then(() => { window.fitIdCards(); window.print(); })">Print ID cards</button>
        <a href="{{ route('academy.registrar.index', ['filters' => $filters]) }}" class="ml-3 text-sm text-indigo-700">Back to Academy registrar</a>
    </div>
    <main class="cards">
        @forelse ($cards as $card)
            <article class="card" data-id-card>
                <div class="card-content" data-id-card-content>
                    <div class="brand">
                        @if ($branding['academy'])<img class="logo" src="{{ route('academy.branding.show', 'academy') }}" alt="Academy logo">@endif
                        <span>Caraga Regional Journalism Academy</span>
                    </div>
                    <div class="role">{{ $card['role'] }}</div>
                    <h2 class="name">{{ $card['name'] }}</h2>
                    @if (isset($card['stars']))<div class="stars" role="img" aria-label="{{ $card['stars'] }} stars" data-star-count="{{ $card['stars'] }}">@for ($star = 0; $star < $card['stars']; $star++)&#9733;@endfor</div>@endif
                    @if ($card['division'] !== '—')<div class="detail">Division: {{ $card['division'] }}</div>@endif
                    @if ($card['school'] !== '—')<div class="detail">{{ $card['school'] }}</div>@endif
                    @if ($card['codes'])<div class="detail">Events: {{ $card['codes'] }}</div>@endif
                    <div class="detail">{{ $card['identifier'] }}</div>
                    <div class="qr"><canvas data-qr-payload="{{ $card['identifier'] }}" data-qr-color="#312e81"></canvas><span>Academy ID</span></div>
                </div>
            </article>
        @empty
            <p>No matching Academy ID-card records.</p>
        @endforelse
    </main>
    @include('components.id-card-fit')
</body>
</html>
