<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">School Paper Dashboard</h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            <x-dashboard-filters :filters="$filters" :filter-options="$filterOptions" />
            <p class="text-sm text-gray-600">Standings are recalculated for the selected contests, levels and media. A division filter preserves ranks among all divisions and the complete totals for shared school papers; event counts and category entries remain for all divisions.</p>
            <div class="flex justify-end">
                <a href="{{ route('dashboard.school-papers.report', $filters) }}" target="_blank" rel="noopener"
                   class="rounded-md border border-indigo-700 bg-white px-4 py-2 text-sm font-medium text-indigo-700">
                    Print standings report
                </a>
            </div>
            <section aria-label="School paper overview"
                     class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">
                @foreach ([
                    'School Paper Events' => $summary['contest_count'],
                    'Ongoing' => $summary['ongoing_count'],
                    'Locked' => $summary['locked_count'],
                    'Published' => $summary['published_count'],
                    'Divisions' => $summary['division_count'],
                ] as $label => $value)
                    <article class="rounded-lg bg-white p-5 shadow-sm">
                        <h3 class="text-sm font-medium text-gray-500">{{ $label }}</h3>
                        <p class="mt-2 text-2xl font-semibold text-gray-900">{{ $value }}</p>
                    </article>
                @endforeach
            </section>

            @php
                $standingLabels = [
                    'overall' => 'Overall',
                    'elementary' => 'Elementary',
                    'elementary_english' => 'Elementary English',
                    'elementary_filipino' => 'Elementary Filipino',
                    'secondary' => 'Secondary',
                    'secondary_english' => 'Secondary English',
                    'secondary_filipino' => 'Secondary Filipino',
                ];
            @endphp

            @if ($unidentifiedPapers > 0)
                <div class="rounded-md bg-amber-50 p-4 text-sm text-amber-800" role="status">
                    {{ $unidentifiedPapers }} ranked result(s) have no school-paper name and are excluded from publication standings.
                </div>
            @endif

            <section class="grid grid-cols-1 gap-6 xl:grid-cols-2" aria-label="School paper publication standings">
                @foreach ([
                    'elementary' => 'Elementary',
                    'elementary_english' => 'Elementary English',
                    'elementary_filipino' => 'Elementary Filipino',
                    'secondary' => 'Secondary',
                    'secondary_english' => 'Secondary English',
                    'secondary_filipino' => 'Secondary Filipino',
                    'overall' => 'Overall',
                ] as $lens => $label)
                    <article class="overflow-hidden rounded-lg bg-white shadow-sm">
                        <div class="border-b border-gray-200 px-6 py-4">
                            <h3 class="text-lg font-semibold text-gray-900">Top 5 School Paper — {{ $label }}</h3>
                            <p class="mt-1 text-xs text-gray-500">
                                Publications ranked by top-five event placements, then lowest rank sum and best rank.
                                Includes ranked results from contests that are not yet locked.
                            </p>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-4 py-3 text-left text-xs font-medium uppercase text-gray-500">Rank</th>
                                        <th class="px-4 py-3 text-left text-xs font-medium uppercase text-gray-500">School Paper</th>
                                        <th class="px-4 py-3 text-left text-xs font-medium uppercase text-gray-500">Division</th>
                                        <th class="px-4 py-3 text-right text-xs font-medium uppercase text-gray-500">Top 5</th>
                                        <th class="px-4 py-3 text-right text-xs font-medium uppercase text-gray-500">Rank Sum</th>
                                        <th class="px-4 py-3 text-right text-xs font-medium uppercase text-gray-500">Best</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    @forelse ($paperStandings[$lens] as $paper)
                                        <tr>
                                            <td class="px-4 py-3 text-sm font-semibold text-gray-900">{{ $paper['standing_rank'] }}</td>
                                            <td class="px-4 py-3 text-sm text-gray-900">{{ $paper['paper_name'] }}</td>
                                            <td class="px-4 py-3 text-sm text-gray-700">{{ implode(', ', $paper['division_codes']) }}</td>
                                            <td class="px-4 py-3 text-right text-sm text-gray-700">{{ $paper['top_five_count'] }}</td>
                                            <td class="px-4 py-3 text-right text-sm text-gray-700">{{ $paper['rank_sum'] }}</td>
                                            <td class="px-4 py-3 text-right text-sm text-gray-700">{{ $paper['best_rank'] }}</td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="6" class="px-4 py-6 text-center text-sm text-gray-500">
                                                No ranked school-paper publications for this standing.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </article>
                @endforeach
            </section>

            <section class="grid grid-cols-1 gap-6 xl:grid-cols-2">
                @foreach ($standingLabels as $lens => $label)
                    <article class="overflow-hidden rounded-lg bg-white shadow-sm">
                        <div class="border-b border-gray-200 px-6 py-4">
                            <h3 class="text-lg font-semibold text-gray-900">Top 5 Performing Divisions — {{ $label }}</h3>
                            <p class="mt-1 text-xs text-gray-500">
                                Ranked by top-five placement count, then lowest rank sum.
                            </p>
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
                                    @forelse ($standings[$lens] as $division)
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
                                                No ranked school-paper results for this standing.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </article>
                @endforeach
            </section>

            <section class="overflow-hidden rounded-lg bg-white shadow-sm">
                <div class="border-b border-gray-200 px-6 py-4">
                    <h3 class="text-lg font-semibold text-gray-900">School Paper Category Events</h3>
                    <p class="mt-1 text-sm text-gray-500">
                        School-paper contests use one phase.
                    </p>
                </div>
                <div class="divide-y divide-gray-200">
                    @forelse ($contests as $contest)
                        <article class="flex flex-col gap-2 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <p class="font-medium text-gray-900">
                                    {{ $contest->category->name }}
                                    <span class="ml-2 rounded-full bg-violet-100 px-2 py-1 text-xs font-semibold text-violet-800">
                                        School Paper · 1 Phase
                                    </span>
                                </p>
                                <p class="mt-1 text-sm text-gray-600">
                                    {{ $contest->level }} / {{ $contest->language }} · {{ $contest->contestants_count }} entries
                                </p>
                            </div>
                            <span class="text-sm capitalize text-gray-600">{{ $contest->status }}</span>
                        </article>
                    @empty
                        <p class="px-6 py-8 text-sm text-gray-600">No school-paper category events are configured.</p>
                    @endforelse
                </div>
            </section>
        </div>
    </div>
</x-app-layout>
