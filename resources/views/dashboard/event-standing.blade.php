<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ $title }}</h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            @if (session('status'))
                <div class="rounded-md bg-green-50 p-4 text-sm text-green-800">{{ session('status') }}</div>
            @endif
            @if ($errors->any())
                <div class="rounded-md bg-red-50 p-4 text-sm text-red-800">
                    <ul class="list-disc pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
            <x-dashboard-filters :filters="$filters" :filter-options="$filterOptions" />
            <a href="{{ route('dashboards.standings.print', ['type' => $reportType, ...$filters]) }}" target="_blank" rel="noopener"
               class="inline-flex rounded-md border border-indigo-700 bg-white px-4 py-2 text-sm font-medium text-indigo-700">Print standings report</a>
            <a href="{{ route('dashboards.standings.excel', ['type' => $reportType, ...$filters]) }}"
               class="inline-flex rounded-md border border-green-700 bg-white px-4 py-2 text-sm font-medium text-green-700">Export dashboard to Excel</a>
            <p class="text-sm text-gray-600">Standings are recalculated for the selected contests, levels and media. A division filter preserves its rank among all divisions; event counts and category entries remain for all divisions. Dashboard standings include unlocked contests. Publication controls always use unfiltered locked or published contests. The separate category-type display filter does not affect exports.</p>
            <section class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">
                @foreach ([
                    'Events' => $summary['contest_count'],
                    'Individual' => $summary['individual_count'],
                    'Group' => $summary['group_count'],
                    'Locked' => $summary['locked_count'],
                    'Published' => $summary['published_count'],
                ] as $label => $value)
                    <article class="rounded-lg bg-white p-5 shadow-sm">
                        <h3 class="text-sm font-medium text-gray-500">{{ $label }}</h3>
                        <p class="mt-2 text-2xl font-semibold text-gray-900">{{ $value }}</p>
                    </article>
                @endforeach
            </section>

            <section class="overflow-hidden rounded-lg bg-white shadow-sm">
                <div class="border-b border-gray-200 px-6 py-4">
                    <h3 class="text-lg font-semibold text-gray-900">Overall Division Standings</h3>
                    <p class="mt-1 text-sm text-gray-500">{{ $event_label }}</p>
                    <x-standing-publication-controls :type="$reportType" lens="overall" :publication="$publications->get('overall')" />
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium uppercase text-gray-500">Rank</th>
                                <th class="px-6 py-3 text-left text-xs font-medium uppercase text-gray-500">Division</th>
                                <th class="px-6 py-3 text-right text-xs font-medium uppercase text-gray-500">Points</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($standings as $division)
                                <tr>
                                    <td class="px-6 py-4 text-sm font-semibold text-gray-900">{{ $division['rank'] }}</td>
                                    <td class="px-6 py-4 text-sm text-gray-900">
                                        {{ $division['division_code'] }} · {{ $division['division_name'] }}
                                    </td>
                                    <td class="px-6 py-4 text-right text-sm text-gray-700">
                                        {{ number_format($division['total_points'], 2) }}
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="px-6 py-8 text-center text-sm text-gray-500">
                                        No individual or group overall-standing results are available.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            @if ($reportType === 'individual')
                @php
                    $contestsById = $contests->keyBy('id');
                @endphp
                <section class="space-y-4" x-data="{ phase: 1 }">
                    <h3 class="text-lg font-semibold text-gray-900">Division Standings by Phase</h3>
                    <p class="text-sm text-gray-600">Only verified results from active phases are included. Configured points apply to ranks 1–3; fractional ranks receive no points under the existing standings rules. Phase publications use all applicable contests and divisions, regardless of filters, and do not change overall publications.</p>
                    <div role="tablist" aria-label="Division standings phases" class="flex flex-wrap gap-2"
                         @keydown.right.prevent="phase = phase === 3 ? 1 : phase + 1; $nextTick(() => $refs['phaseTab' + phase].focus())"
                         @keydown.left.prevent="phase = phase === 1 ? 3 : phase - 1; $nextTick(() => $refs['phaseTab' + phase].focus())"
                         @keydown.home.prevent="phase = 1; $nextTick(() => $refs.phaseTab1.focus())"
                         @keydown.end.prevent="phase = 3; $nextTick(() => $refs.phaseTab3.focus())">
                        @foreach ($phaseStandings as $phase => $phaseDivisions)
                            <button type="button" role="tab" id="phase-tab-{{ $phase }}" x-ref="phaseTab{{ $phase }}"
                                    aria-controls="phase-panel-{{ $phase }}" :aria-selected="phase === {{ $phase }}"
                                    :tabindex="phase === {{ $phase }} ? 0 : -1" @click="phase = {{ $phase }}"
                                    :class="phase === {{ $phase }} ? 'bg-indigo-700 text-white' : 'bg-white text-indigo-700'"
                                    class="rounded-md border border-indigo-700 px-4 py-2 text-sm font-medium focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-700">
                                Phase {{ $phase }}
                            </button>
                        @endforeach
                    </div>
                    @foreach ($phaseStandings as $phase => $phaseDivisions)
                        <article id="phase-panel-{{ $phase }}" role="tabpanel" aria-labelledby="phase-tab-{{ $phase }}"
                                 x-show="phase === {{ $phase }}" class="overflow-hidden rounded-lg bg-white shadow-sm">
                            <div class="border-b border-gray-200 px-6 py-4">
                                <h4 class="font-semibold text-gray-900">Phase {{ $phase }} Division Standings</h4>
                                <x-standing-publication-controls type="individual" :lens="'phase_'.$phase" :publication="$publications->get('phase_'.$phase)" :phase="true" />
                            </div>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-gray-200">
                                    <thead class="bg-gray-50"><tr>
                                        <th class="px-6 py-3 text-left text-xs font-medium uppercase text-gray-500">Rank</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium uppercase text-gray-500">Division</th>
                                        <th class="px-6 py-3 text-right text-xs font-medium uppercase text-gray-500">Points</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium uppercase text-gray-500">Breakdown</th>
                                    </tr></thead>
                                    <tbody class="divide-y divide-gray-100">
                                        @forelse ($phaseDivisions as $division)
                                            <tr>
                                                <td class="px-6 py-4 text-sm">{{ $division['rank'] }}</td>
                                                <td class="px-6 py-4 text-sm">{{ $division['division_code'] }} · {{ $division['division_name'] }}</td>
                                                <td class="px-6 py-4 text-right text-sm">{{ number_format($division['total_points'], 2) }}</td>
                                                <td class="px-6 py-4 text-sm">
                                                    <details>
                                                        <summary class="cursor-pointer rounded-md border border-indigo-700 px-3 py-1 text-indigo-700">View breakdown of points</summary>
                                                        <ul class="mt-2 space-y-1">
                                                            @forelse ($division['contest_breakdown'] as $placement)
                                                                @php
                                                                    $event = $contestsById->get($placement['contest_id']);
                                                                @endphp
                                                                <li>{{ $event->category->name }} · {{ $event->level }} / {{ $event->language }} — Rank {{ $placement['rank'] }}: {{ number_format($placement['points_awarded'], 2) }} points</li>
                                                            @empty
                                                                <li>No point-awarding placements.</li>
                                                            @endforelse
                                                        </ul>
                                                    </details>
                                                </td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="4" class="px-6 py-6 text-center text-sm text-gray-500">No verified phase results are available.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </article>
                    @endforeach
                </section>
            @endif

            @php
                $topFiveLabels = \App\Services\EventStandingDashboardService::LENSES;
                unset($topFiveLabels['overall']);
            @endphp

            <section class="grid grid-cols-1 gap-6 xl:grid-cols-2">
                @foreach ($topFiveLabels as $lens => $heading)
                    <article class="overflow-hidden rounded-lg bg-white shadow-sm">
                        <div class="border-b border-gray-200 px-6 py-4">
                            <h3 class="text-lg font-semibold text-gray-900">{{ $heading }}</h3>
                            <p class="mt-1 text-xs text-gray-500">
                                Ranked by top-five placement count, then lowest rank sum, then best rank.
                            </p>
                            <x-standing-publication-controls :type="$reportType" :lens="$lens" :publication="$publications->get($lens)" />
                        </div>
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-4 py-3 text-left text-xs font-medium uppercase text-gray-500">Rank</th>
                                        <th class="px-4 py-3 text-left text-xs font-medium uppercase text-gray-500">Division</th>
                                        <th class="px-4 py-3 text-right text-xs font-medium uppercase text-gray-500">Top 5</th>
                                        <th class="px-4 py-3 text-right text-xs font-medium uppercase text-gray-500">Rank Sum</th>
                                        <th class="px-4 py-3 text-right text-xs font-medium uppercase text-gray-500">Best</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    @forelse ($topFiveStandings[$lens] as $division)
                                        <tr>
                                            <td class="px-4 py-3 text-sm font-semibold text-gray-900">{{ $division['standing_rank'] }}</td>
                                            <td class="px-4 py-3 text-sm text-gray-900">
                                                {{ $division['division_code'] }} · {{ $division['division_name'] }}
                                            </td>
                                            <td class="px-4 py-3 text-right text-sm text-gray-700">{{ $division['top_five_count'] }}</td>
                                            <td class="px-4 py-3 text-right text-sm text-gray-700">{{ $division['rank_sum'] }}</td>
                                            <td class="px-4 py-3 text-right text-sm text-gray-700">{{ $division['best_rank'] }}</td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="5" class="px-4 py-6 text-center text-sm text-gray-500">
                                                No top-five placements are available.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </article>
                @endforeach
            </section>

            <section class="overflow-hidden rounded-lg bg-white shadow-sm" x-data="{ contestType: '' }">
                <div class="border-b border-gray-200 px-6 py-4">
                    <h3 class="text-lg font-semibold text-gray-900">Category Events</h3>
                    <x-contest-type-filter x-model="contestType" />
                </div>
                <div class="divide-y divide-gray-200">
                    @forelse ($contests as $contest)
                        <article data-contest-type="{{ $contest->category->type }}" x-show="!contestType || contestType === $el.dataset.contestType"
                                 class="flex flex-col gap-2 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <p class="font-medium text-gray-900">
                                    {{ $contest->category->name }}
                                    @if ($contest->category->type === 'individual')
                                        <span class="ml-2 rounded-full bg-blue-100 px-2 py-1 text-xs font-semibold text-blue-800">
                                            Individual · {{ count($contest->individualPhases()) }} Phase{{ count($contest->individualPhases()) === 1 ? '' : 's' }}
                                        </span>
                                    @else
                                        <span class="ml-2 rounded-full bg-amber-100 px-2 py-1 text-xs font-semibold text-amber-800">
                                            Group · 1 Phase
                                        </span>
                                    @endif
                                </p>
                                <p class="mt-1 text-sm text-gray-600">
                                    {{ $contest->level }} / {{ $contest->language }} · {{ $contest->contestants_count }} entries
                                </p>
                            </div>
                            <span class="text-sm capitalize text-gray-600">{{ $contest->status }}</span>
                        </article>
                    @empty
                        <p class="px-6 py-8 text-sm text-gray-600">No category events are configured.</p>
                    @endforelse
                </div>
            </section>
        </div>
    </div>
</x-app-layout>
