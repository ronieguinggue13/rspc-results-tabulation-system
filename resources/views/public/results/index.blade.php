<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Published Results · RSPC</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-gray-50 text-gray-900">
    <header class="border-b border-gray-200 bg-white">
        <div class="mx-auto flex max-w-7xl items-center justify-between px-4 py-5 sm:px-6 lg:px-8">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-indigo-700">Regional Schools Press Conference</p>
                <h1 class="mt-1 text-xl font-semibold">Published Results</h1>
            </div>
            <div class="flex flex-wrap gap-4">
                @if ($isPresenter)
                    <a href="{{ route('public.results.presentation') }}" class="text-sm font-medium text-indigo-700 hover:text-indigo-900">Winners presentation</a>
                @endif
                <a href="{{ url('/') }}" class="text-sm font-medium text-indigo-700 hover:text-indigo-900">Home</a>
            </div>
        </div>
    </header>

    <x-page-sections />
    <main data-page-sections-content class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
        <section class="overflow-hidden rounded-lg bg-white shadow-sm" x-data="{ contestType: '' }">
            <div class="border-b border-gray-200 px-6 py-4">
                <h2 class="font-semibold">Contests</h2>
                <x-contest-type-filter x-model="contestType" />
            </div>
            <div class="divide-y divide-gray-200">
                @foreach (\App\Models\ContestCategory::majorContestGroups() as $groupType => $groupTitle)
                    @php($groupContests = $contests->filter(fn ($contest) => $contest->category->type === $groupType))
                    @if ($groupContests->isNotEmpty())
                        <section data-contest-type="{{ $groupType }}" x-show="!contestType || contestType === $el.dataset.contestType">
                            <h3 class="bg-gray-50 px-6 py-3 text-sm font-semibold text-gray-700">{{ $groupTitle }}</h3>
                            <div class="divide-y divide-gray-200">
                                @foreach ($groupContests as $contest)
                                    <a href="{{ route('public.results.show', $contest) }}"
                                       class="flex items-center justify-between px-6 py-4 hover:bg-gray-50">
                                        <div>
                                            <p class="font-medium">{{ $contest->category->name }}</p>
                                            <p class="text-sm text-gray-600">{{ $contest->level }} / {{ $contest->language }}</p>
                                            @if ($isPresenter)
                                                <p class="text-xs text-gray-500">{{ $contest->public_results_open ? 'Public access open' : 'Presenter only' }}</p>
                                            @endif
                                        </div>
                                        <span class="text-sm font-medium text-indigo-700">View results</span>
                                    </a>
                                @endforeach
                            </div>
                        </section>
                    @endif
                @endforeach
                @if ($contests->isEmpty())
                    <p class="px-6 py-8 text-sm text-gray-600">{{ $isPresenter ? 'No contest results have been published.' : 'No contest results are open to the public.' }}</p>
                @endif
            </div>
        </section>

        @if ($publishedStandings->isNotEmpty())
            <section class="mt-6 overflow-hidden rounded-lg bg-white shadow-sm">
                <div class="border-b border-gray-200 px-6 py-4">
                    <h2 class="font-semibold">Published Event Standings</h2>
                </div>
                @foreach ($publishedStandings as $publication)
                    <article class="border-b border-gray-200">
                        <div class="px-6 py-4">
                            <h3 class="font-semibold">{{ \App\Services\EventStandingDashboardService::TYPES[$publication->dashboard_type] }} · {{ (\App\Services\EventStandingDashboardService::LENSES + \App\Services\EventStandingDashboardService::PHASE_LENSES)[$publication->lens] }}</h3>
                            @if ($isPresenter)
                                <p class="text-xs text-gray-500">{{ $publication->public_access ? 'Public access open' : 'Presenter only' }}</p>
                            @endif
                        </div>
                        <x-published-standing-table :publication="$publication" />
                    </article>
                @endforeach
            </section>
        @endif

        @if ($specialAwards->isNotEmpty())
            <section class="mt-6 overflow-hidden rounded-lg bg-white shadow-sm">
                <div class="border-b border-gray-200 px-6 py-4">
                    <h2 class="font-semibold">Special Awards</h2>
                </div>
                @foreach ($specialAwards as $publication)
                    @php($award = $publication->award_data)
                    <article class="border-b border-gray-200 px-6 py-4">
                        <h3 class="font-semibold">{{ $award['display_title'] ?? $award['title'] }}</h3>
                        <p class="text-sm text-gray-600">{{ $publication->contest->category->name }} · {{ $publication->contest->level }} · {{ $publication->contest->language }}</p>
                        @if ($award['provisional'] ?? false)
                            <p class="text-sm text-amber-800">Provisional: judging is incomplete.</p>
                        @endif
                        @if ($isPresenter)
                            <p class="text-xs text-gray-500">{{ $publication->public_access ? 'Public access open' : 'Presenter only' }}</p>
                        @endif
                        <ol class="mt-2 space-y-1 text-sm">
                            @foreach ($award['entries'] as $entry)
                                <li>
                                    <strong>Rank {{ $entry['award_rank'] }}:</strong> {{ $entry['name'] }}
                                    @if ($award['scope'] !== 'Team') · {{ $entry['team_name'] }} · {{ $entry['role'] }} @endif
                                    · {{ $entry['school'] ?: '—' }} · {{ $entry['division'] }}
                                    @if ($entry['team_schools'] !== []) · Composite schools: {{ implode(', ', $entry['team_schools']) }} @endif
                                </li>
                            @endforeach
                        </ol>
                    </article>
                @endforeach
            </section>
        @endif

        @if ($standings !== [])
            <section class="mt-6 overflow-hidden rounded-lg bg-white shadow-sm">
                <div class="border-b border-gray-200 px-6 py-4">
                    <h2 class="font-semibold">Overall Division Standings</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left font-medium text-gray-700">Rank</th>
                                <th class="px-6 py-3 text-left font-medium text-gray-700">Division</th>
                                <th class="px-6 py-3 text-right font-medium text-gray-700">Points</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($standings as $division)
                                <tr>
                                    <td class="px-6 py-3">{{ $division['rank'] }}</td>
                                    <td class="px-6 py-3 font-medium">{{ $division['division_code'] }} · {{ $division['division_name'] }}</td>
                                    <td class="px-6 py-3 text-right">{{ number_format($division['total_points'], 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    </main>
</body>
</html>
