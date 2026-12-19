@props(['publication'])

@if ($publication->usesPoints())
    @php
        $contestsById = $publication->contests->keyBy('id');
    @endphp
@endif
<div class="overflow-x-auto">
    <table class="min-w-full divide-y divide-gray-200 text-sm">
        <thead class="bg-gray-50 text-left text-gray-700">
            <tr>
                <th class="px-4 py-3">Rank</th>
                <th class="px-4 py-3">Division</th>
                @if ($publication->usesPoints())
                    <th class="px-4 py-3 text-right">Points</th>
                    <th class="px-4 py-3">Breakdown</th>
                @else
                    <th class="px-4 py-3 text-right">Top 5</th>
                    <th class="px-4 py-3 text-right">Rank Sum</th>
                    <th class="px-4 py-3 text-right">Best</th>
                @endif
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            @foreach ($publication->entries as $entry)
                <tr>
                    <td class="px-4 py-3">{{ $publication->usesPoints() ? $entry['rank'] : $entry['standing_rank'] }}</td>
                    <td class="px-4 py-3">{{ $entry['division_code'] }} · {{ $entry['division_name'] }}</td>
                    @if ($publication->usesPoints())
                        <td class="px-4 py-3 text-right">{{ number_format((float) $entry['total_points'], 2) }}</td>
                        <td class="px-4 py-3">
                            <details>
                                <summary class="cursor-pointer rounded-md border border-indigo-700 px-3 py-1 text-indigo-700"
                                         aria-label="View breakdown of points for {{ $entry['division_code'] }} · {{ $entry['division_name'] }}">
                                    View breakdown of points
                                </summary>
                                <ul class="mt-2 space-y-1">
                                    @forelse ($entry['contest_breakdown'] as $placement)
                                        @php
                                            $contest = $contestsById->get($placement['contest_id']);
                                        @endphp
                                        <li>
                                            @if (isset($placement['contest_label']))
                                                {{ $placement['contest_label'] }}
                                            @elseif ($contest)
                                                {{ $contest->category->name }} · {{ $contest->level }} / {{ $contest->language }} (current contest details)
                                            @else
                                                Contest #{{ $placement['contest_id'] }} (details unavailable)
                                            @endif
                                            — Rank {{ $placement['rank'] }}: {{ number_format((float) $placement['points_awarded'], 2) }} points
                                        </li>
                                    @empty
                                        <li>No point-awarding placements.</li>
                                    @endforelse
                                </ul>
                            </details>
                        </td>
                    @else
                        <td class="px-4 py-3 text-right">{{ $entry['top_five_count'] }}</td>
                        <td class="px-4 py-3 text-right">{{ $entry['rank_sum'] }}</td>
                        <td class="px-4 py-3 text-right">{{ $entry['best_rank'] }}</td>
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
