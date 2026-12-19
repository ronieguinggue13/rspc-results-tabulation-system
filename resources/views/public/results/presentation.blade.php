<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Winners Presentation · RSPC</title>
    <style>
        * { box-sizing: border-box; }
        [hidden] { display: none !important; }
        body { margin: 0; min-height: 100vh; color: #fff; background: #101b40; font-family: "Bookman Old Style", "URW Bookman", serif; }
        .toolbar { display: flex; flex-wrap: wrap; align-items: end; gap: .75rem; padding: .8rem 1.25rem; background: #fff; color: #172554; }
        .toolbar a, .toolbar button, .toolbar select { font: inherit; font-size: .9rem; }
        .toolbar a { color: #3730a3; align-self: center; }
        .toolbar label { display: grid; gap: .25rem; flex: 1 1 16rem; font-size: .75rem; font-weight: bold; }
        .toolbar select, .toolbar button { border: 1px solid #a5b4fc; border-radius: .4rem; background: #fff; color: #172554; padding: .55rem .75rem; }
        .toolbar button { cursor: pointer; }
        .toolbar button:disabled { opacity: .45; cursor: default; }
        .toolbar .primary { background: #3730a3; color: #fff; border-color: #3730a3; }
        .toolbar :focus-visible { outline: 3px solid #f59e0b; outline-offset: 2px; }
        .counter { align-self: center; min-width: 5rem; text-align: center; font-size: .8rem; }
        .slide { min-height: calc(100vh - 5rem); padding: clamp(2rem, 5vw, 5rem); display: flex; flex-direction: column; justify-content: center; align-items: center; text-align: center; background: radial-gradient(ellipse at top, #304a88, #101b40 70%); }
        .conference { color: #dbeafe; font-size: clamp(.85rem, 1.4vw, 1.2rem); text-transform: uppercase; letter-spacing: .12em; }
        .category-label { margin-top: 1rem; color: #dbeafe; font-size: clamp(.8rem, 1.3vw, 1rem); text-transform: uppercase; letter-spacing: .1em; }
        .contest { margin: .3rem 0 .4rem; font-size: clamp(1.7rem, 4vw, 3.6rem); line-height: 1.12; }
        .configuration { color: #dbeafe; margin: 0; font-size: clamp(1rem, 2vw, 1.5rem); }
        .place { display: inline-block; margin: 1.6rem 0 .8rem; color: #fde68a; text-transform: uppercase; letter-spacing: .12em; font-weight: bold; font-size: clamp(1.1rem, 2.5vw, 2rem); }
        .winners { display: flex; flex-wrap: wrap; justify-content: center; align-items: start; gap: 1rem; width: min(100%, 78rem); }
        .winner { flex: 1 1 18rem; padding: 1.2rem; border: 1px solid #ffffff50; border-radius: .8rem; background: #ffffff10; overflow-wrap: anywhere; }
        .winner-name { color: #fff; font-size: clamp(1.5rem, 3.2vw, 3rem); font-weight: bold; line-height: 1.2; }
        .winner-detail, .winner-division { margin-top: .55rem; font-size: clamp(.95rem, 1.7vw, 1.35rem); }
        .winner-division { color: #fde68a; }
        .members { margin-top: .8rem; font-size: clamp(.9rem, 1.4vw, 1.15rem); line-height: 1.5; }
        .members span { color: #dbeafe; }
        .recap { display: grid; gap: .8rem; width: min(100%, 75rem); margin-top: 1.5rem; }
        .recap-place { text-align: left; }
        .recap-place h3 { margin: .2rem 0 .5rem; color: #fde68a; font-size: 1rem; text-transform: uppercase; letter-spacing: .08em; }
        .recap .winner { text-align: center; padding: .8rem; }
        .recap .winner-name { font-size: clamp(1.2rem, 2vw, 1.7rem); }
        .recap .winner-detail, .recap .winner-division, .recap .members { font-size: .95rem; }
        .empty { text-align: center; padding: 5rem 1rem; }
        .error { width: 100%; color: #991b1b; margin: 0; font-size: .85rem; }
    </style>
</head>
<body>
    <header class="toolbar">
        <a href="{{ route('public.results.index') }}">Published results</a>
        @if ($contests->isNotEmpty() || $specialAwards->isNotEmpty() || $publishedStandings->isNotEmpty())
            <label for="contest-select">
                Jump to contest or award
                <select id="contest-select">
                    @foreach ($contests as $contest)
                        <option value="{{ $contest->id }}">{{ $contest->category->name }} · {{ \App\Models\ContestCategory::majorContestGroups()[$contest->category->type] ?? $contest->category->type }} · {{ $contest->level }} · {{ $contest->language }}</option>
                    @endforeach
                    @foreach ($specialAwards as $publication)
                        <option value="award-{{ $publication->id }}">{{ $publication->award_data['display_title'] ?? $publication->award_title }} · {{ $publication->contest->category->name }} · {{ $publication->contest->level }} · {{ $publication->contest->language }}</option>
                    @endforeach
                    @foreach ($publishedStandings as $publication)
                        <option value="standing-{{ $publication->id }}">{{ \App\Services\EventStandingDashboardService::TYPES[$publication->dashboard_type] }} · {{ (\App\Services\EventStandingDashboardService::LENSES + \App\Services\EventStandingDashboardService::PHASE_LENSES)[$publication->lens] }}</option>
                    @endforeach
                </select>
            </label>
            <button type="button" id="previous-slide">Previous</button>
            <span class="counter" id="slide-counter" role="status" aria-live="polite"></span>
            <button type="button" id="next-slide" class="primary">Next</button>
            <button type="button" id="fullscreen">Full screen</button>
            <p class="error" id="presentation-error" role="alert" hidden></p>
        @endif
    </header>
    <main>
        @php($slideIndex = 0)
        @foreach ($contests as $contest)
            @php($rankGroups = $contest->finalResults->groupBy('final_rank')->sortKeys(SORT_NUMERIC))
            @php($contestType = \App\Models\ContestCategory::majorContestGroups()[$contest->category->type] ?? $contest->category->type)
            @foreach ($rankGroups->reverse() as $rank => $winners)
                @php($place = match ((int) $rank) { 1 => 'First Place', 2 => 'Second Place', 3 => 'Third Place', default => 'Rank '.$rank })
                @if ($winners->isNotEmpty())
                    <section class="slide" data-contest-id="{{ $contest->id }}" data-place="{{ $rank }}" aria-label="{{ $contest->category->name }} - {{ $place }}" @if ($slideIndex++ > 0) hidden @endif>
                        <div class="conference">Regional Schools Press Conference</div>
                        <div class="category-label">Contest Category</div>
                        <h1 class="contest">{{ $contest->category->name }}</h1>
                        <p class="configuration">{{ $contestType }} · {{ $contest->level }} · {{ $contest->language }}</p>
                        <h2 class="place">{{ $place }}</h2>
                        <div class="winners">
                            @foreach ($winners as $result)
                                <x-presentation-winner :result="$result" />
                            @endforeach
                        </div>
                    </section>
                @endif
            @endforeach
            <section class="slide" data-contest-id="{{ $contest->id }}" data-place="recap" aria-label="{{ $contest->category->name }} - Winners" @if ($slideIndex++ > 0) hidden @endif>
                <div class="conference">Regional Schools Press Conference</div>
                <div class="category-label">Contest Category</div>
                <h1 class="contest">{{ $contest->category->name }}</h1>
                <p class="configuration">{{ $contestType }} · {{ $contest->level }} · {{ $contest->language }}</p>
                <h2 class="place">Congratulations to our winners</h2>
                <div class="recap">
                    @foreach ($rankGroups as $rank => $winners)
                        @php($place = match ((int) $rank) { 1 => 'First Place', 2 => 'Second Place', 3 => 'Third Place', default => 'Rank '.$rank })
                        @if ($winners->isNotEmpty())
                            <div class="recap-place">
                                <h3>{{ $place }}</h3>
                                <div class="winners">
                                    @foreach ($winners as $result)
                                        <x-presentation-winner :result="$result" />
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    @endforeach
                </div>
            </section>
        @endforeach
        @foreach ($specialAwards as $publication)
            @php($award = $publication->award_data)
            @foreach (array_reverse($award['entries']) as $entry)
                <section class="slide" data-contest-id="award-{{ $publication->id }}" data-place="{{ $entry['award_rank'] }}" aria-label="{{ $award['display_title'] ?? $award['title'] }} - Rank {{ $entry['award_rank'] }}" @if ($slideIndex++ > 0) hidden @endif>
                    <div class="conference">Regional Schools Press Conference</div>
                    <div class="category-label">Special Award</div>
                    <h1 class="contest">{{ $award['display_title'] ?? $award['title'] }}</h1>
                    <p class="configuration">{{ $publication->contest->category->name }} · {{ $publication->contest->level }} · {{ $publication->contest->language }}</p>
                    @if ($award['provisional'] ?? false)
                        <p class="configuration">Provisional: judging is incomplete.</p>
                    @endif
                    <h2 class="place">Rank {{ $entry['award_rank'] }}</h2>
                    <div class="winners">
                        <div class="winner">
                            <div class="winner-name">{{ $entry['name'] }}</div>
                            @if ($award['scope'] !== 'Team')
                                <div class="winner-detail">{{ $entry['team_name'] }} · {{ $entry['role'] }}</div>
                            @endif
                            <div class="winner-detail">{{ $entry['school'] ?: '—' }}</div>
                            <div class="winner-division">{{ $entry['division'] }}</div>
                            @if ($entry['team_schools'] !== [])
                                <div class="members">Composite schools: {{ implode(', ', $entry['team_schools']) }}</div>
                            @endif
                        </div>
                    </div>
                </section>
            @endforeach
        @endforeach
        @foreach ($publishedStandings as $publication)
            @foreach (array_reverse($publication->entries) as $entry)
                @php($standingRank = $publication->usesPoints() ? $entry['rank'] : $entry['standing_rank'])
                <section class="slide" data-contest-id="standing-{{ $publication->id }}" data-place="{{ $standingRank }}" aria-label="Standings - Rank {{ $standingRank }}" @if ($slideIndex++ > 0) hidden @endif>
                    <div class="conference">Regional Schools Press Conference</div>
                    <div class="category-label">{{ \App\Services\EventStandingDashboardService::TYPES[$publication->dashboard_type] }}</div>
                    <h1 class="contest">{{ (\App\Services\EventStandingDashboardService::LENSES + \App\Services\EventStandingDashboardService::PHASE_LENSES)[$publication->lens] }}</h1>
                    <h2 class="place">Rank {{ $standingRank }}</h2>
                    <div class="winners">
                        <div class="winner">
                            <div class="winner-name">{{ $entry['division_code'] }} · {{ $entry['division_name'] }}</div>
                            <div class="winner-detail">
                                @if ($publication->usesPoints())
                                    {{ number_format((float) $entry['total_points'], 2) }} points
                                @else
                                    Top 5: {{ $entry['top_five_count'] }} · Rank sum: {{ $entry['rank_sum'] }} · Best: {{ $entry['best_rank'] }}
                                @endif
                            </div>
                        </div>
                    </div>
                </section>
            @endforeach
        @endforeach
        @if ($contests->isEmpty() && $specialAwards->isEmpty() && $publishedStandings->isEmpty())
            <div class="empty">
                <h1>Winners Presentation</h1>
                <p>No published ranked results are available yet.</p>
                <p>No special awards have been published.</p>
            </div>
        @endif
    </main>
    @if ($contests->isNotEmpty() || $specialAwards->isNotEmpty() || $publishedStandings->isNotEmpty())
        <noscript><p class="empty">Enable JavaScript to navigate the presentation.</p></noscript>
        <script>
            const slides = [...document.querySelectorAll('.slide')];
            const previous = document.getElementById('previous-slide');
            const next = document.getElementById('next-slide');
            const counter = document.getElementById('slide-counter');
            const contestSelect = document.getElementById('contest-select');
            let current = 0;

            function showSlide(index) {
                if (index < 0 || index >= slides.length) return;
                slides[current].hidden = true;
                current = index;
                slides[current].hidden = false;
                previous.disabled = current === 0;
                next.disabled = current === slides.length - 1;
                counter.textContent = `Slide ${current + 1} of ${slides.length}`;
                contestSelect.value = slides[current].dataset.contestId;
                window.scrollTo(0, 0);
            }

            previous.addEventListener('click', () => showSlide(current - 1));
            next.addEventListener('click', () => showSlide(current + 1));
            contestSelect.addEventListener('change', () => {
                showSlide(slides.findIndex((slide) => slide.dataset.contestId === contestSelect.value));
            });
            document.addEventListener('keydown', (event) => {
                if (['SELECT', 'INPUT', 'TEXTAREA'].includes(event.target.tagName)) return;
                if (event.key === 'ArrowRight' || event.key === 'PageDown') {
                    event.preventDefault();
                    showSlide(current + 1);
                } else if (event.key === 'ArrowLeft' || event.key === 'PageUp') {
                    event.preventDefault();
                    showSlide(current - 1);
                }
            });
            document.getElementById('fullscreen').addEventListener('click', async () => {
                const error = document.getElementById('presentation-error');
                try {
                    if (document.fullscreenElement) {
                        await document.exitFullscreen();
                    } else {
                        await document.documentElement.requestFullscreen();
                    }
                    error.hidden = true;
                } catch (exception) {
                    error.textContent = 'Full screen is unavailable in this browser.';
                    error.hidden = false;
                }
            });
            showSlide(0);
        </script>
    @endif
</body>
</html>
