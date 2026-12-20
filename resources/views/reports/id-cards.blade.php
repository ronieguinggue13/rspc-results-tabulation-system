<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        @page { size: A4 portrait; margin: 12mm; }
        body { margin: 0; font-family: "Bookman Old Style", "URW Bookman", serif; background: #e5e7eb; color: #111827; }
        .toolbar { position: sticky; top: 0; z-index: 10; display: flex; flex-wrap: wrap; align-items: end; justify-content: space-between; gap: 12px; padding: 12px 20px; background: #fff; border-bottom: 1px solid #d1d5db; }
        .toolbar button { border: 0; border-radius: 6px; background: #4338ca; color: #fff; padding: 10px 16px; font-weight: 700; cursor: pointer; }
        .filters { display: flex; flex: 1 1 760px; flex-wrap: wrap; align-items: end; gap: 10px; }
        .filters label { display: grid; gap: 4px; font-size: 11px; font-weight: 700; color: #374151; }
        .filters select { min-width: 150px; border: 1px solid #d1d5db; border-radius: 5px; background: #fff; padding: 8px; font: inherit; }
        .filters .filter-button { background: #fff; color: #3730a3; border: 1px solid #4338ca; }
        .page-heading { text-align: center; padding: 18px 12px 8px; }
        .page-heading h1 { margin: 0; font-size: 20px; text-transform: uppercase; }
        .cards { max-width: 7in; margin: 12px auto 30px; display: grid; grid-template-columns: repeat(auto-fit, 2in); gap: .12in; }
        .card-wrap { width: 2in; break-inside: avoid; }
        .id-card { width: 2in; height: 3in; box-sizing: border-box; overflow: hidden; overflow-wrap: anywhere; border: 2px solid #1f2937; border-radius: 8px; background: #fff; padding: .08in; }
        .card-main { min-height: 100%; display: flex; flex-direction: column; transform-origin: top left; }
        .brand { color: #3730a3; font-size: 9px; font-weight: 700; text-transform: uppercase; }
        .role { margin-top: 5px; color: #4338ca; font-size: 10px; font-weight: 700; text-transform: uppercase; }
        .name { margin: 5px 0; font-size: 13px; line-height: 1.1; font-weight: 800; text-transform: uppercase; }
        .detail, .identifier { font-size: 9px; line-height: 1.2; }
        .identifier { font-weight: 800; }
        .stars { color: #a16207; font-size: 15px; line-height: 1.1; }
        .qr-side { margin-top: auto; display: flex; flex-direction: column; align-items: center; justify-content: center; }
        .qr-side canvas { width: .65in !important; height: .65in !important; }
        .qr-side span { font-size: 8px; text-transform: uppercase; }
        .history-controls { margin-top: 5px; font-size: 11px; }
        .history-controls label { display: block; }
        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .page-heading { padding: 0 0 10px; }
            .cards { max-width: none; margin: 0; grid-template-columns: repeat(3, 2in); }
            .history-controls { display: none; }
        }
    </style>
</head>
<body>
    <div data-checkbox-save-group data-checkbox-save-refresh-note=" Reload the page to refresh the stars.">
    <div class="toolbar">
        <strong>RSPC ID Cards</strong>
        <p>2 × 3 inches; print at actual size (100%). Stars show the highest recorded learner or coach status: multi-year NSPC placer 5, NSPC placer 4, Academy alumnus 3, otherwise new 2.</p>
        @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
        @if ($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
        <x-checkbox-save-all />
        @isset($divisions)
            <form method="GET" action="{{ route('admin.reports.id-cards') }}" class="filters">
                <label>
                    Division
                    <select name="division_id">
                        <option value="">All divisions</option>
                        @foreach ($divisions as $division)
                            <option value="{{ $division->id }}" @selected(($filters['division_id'] ?? '') == $division->id)>
                                {{ $division->code }} · {{ $division->name }}
                            </option>
                        @endforeach
                    </select>
                </label>
                <x-contest-type-filter id="id-card-contest-type" :selected="$filters['contest_type'] ?? ''" />
                <label>
                    Event
                    <select name="contest_id" id="id-card-contest">
                        <option value="">All events</option>
                        @foreach ($contests as $event)
                            <option value="{{ $event->id }}" data-contest-type="{{ $event->category->type }}" @selected(($filters['contest_id'] ?? '') == $event->id)>
                                {{ $event->category->name }} · {{ $event->level }} · {{ $event->language }}
                            </option>
                        @endforeach
                    </select>
                </label>
                <label>
                    Role
                    <select name="role">
                        <option value="">All roles</option>
                        @foreach ($roleOptions as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['role'] ?? '') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <button type="submit" class="filter-button">Generate cards</button>
            </form>
        @endisset
        <button type="button" onclick="printIdCards()">Print ID Cards</button>
    </div>
    <header class="page-heading">
        <h1>{{ $title }}</h1>
    </header>
    <main class="cards">
        @forelse ($cards as $card)
            @php($qrColor = $card['kind'] === 'Coach' ? '#dc2626' : ($card['kind'] === 'Learner-Contestant' ? '#2563eb' : '#15803d'))
            <div class="card-wrap">
            <article class="id-card" data-id-card>
                <section class="card-main" data-id-card-content>
                    <div class="brand">Regional Schools Press Conference</div>
                    <div class="role">{{ $card['kind'] }}</div>
                    <h2 class="name">{{ $card['name'] }}</h2>
                    @if (isset($card['stars']))<div class="stars" role="img" aria-label="{{ $card['stars'] }} stars" data-star-count="{{ $card['stars'] }}">@for ($star = 0; $star < $card['stars']; $star++)&#9733;@endfor</div>@endif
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
                    <aside class="qr-side">
                        <canvas data-qr-payload="{{ $card['payload'] }}" data-qr-color="{{ $qrColor }}"></canvas>
                        <span>Scan ID</span>
                    </aside>
                </section>
            </article>
            @if (isset($card['flag_inputs']))
                <details class="history-controls">
                    <summary>Set participant history</summary>
                    <form method="POST" action="{{ route('admin.reports.id-cards.flags') }}" data-checkbox-save-form data-checkbox-save-label="{{ $card['name'] }}">
                        @csrf
                        @foreach ($card['flag_inputs'] as $field => $value)<input type="hidden" name="{{ $field }}" value="{{ $value }}">@endforeach
                        <input type="hidden" name="is_nspc_placer" value="0">
                        <label><input type="checkbox" name="is_nspc_placer" value="1" @checked($card['flag']?->is_nspc_placer)> NSPC placer</label>
                        <input type="hidden" name="is_multi_year_nspc_placer" value="0">
                        <label><input type="checkbox" name="is_multi_year_nspc_placer" value="1" @checked($card['flag']?->is_multi_year_nspc_placer)> Multi-year NSPC placer</label>
                        <input type="hidden" name="is_academy_alumnus" value="0">
                        <label><input type="checkbox" name="is_academy_alumnus" value="1" @checked($card['flag']?->is_academy_alumnus)> Academy alumna/alumnus</label>
                        <button type="submit">Save participant history</button>
                    </form>
                </details>
            @endif
            </div>
        @empty
            <p>No ID-card records are available.</p>
        @endforelse
    </main>
    </div>
    @include('components.id-card-fit')
</body>
<script>
    const contestType = document.getElementById('id-card-contest-type');
    const contestSelect = document.getElementById('id-card-contest');
    if (contestType && contestSelect) {
        const filterContests = () => {
            for (const option of contestSelect.options) {
                const hidden = option.value !== '' && contestType.value !== '' && option.dataset.contestType !== contestType.value;
                option.hidden = hidden;
                option.disabled = hidden;
                if (hidden && option.selected) contestSelect.value = '';
            }
        };
        contestType.addEventListener('change', filterContests);
        filterContests();
    }

    function printIdCards() {
        Promise.resolve(window.qrCardsReady).then(() => { window.fitIdCards(); window.print(); });
    }
</script>
</html>
