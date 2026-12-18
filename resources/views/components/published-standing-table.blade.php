@props(['publication'])

<div class="overflow-x-auto">
    <table class="min-w-full divide-y divide-gray-200 text-sm">
        <thead class="bg-gray-50 text-left text-gray-700">
            <tr>
                <th class="px-4 py-3">Rank</th>
                <th class="px-4 py-3">Division</th>
                @if ($publication->lens === 'overall')
                    <th class="px-4 py-3 text-right">Points</th>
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
                    <td class="px-4 py-3">{{ $publication->lens === 'overall' ? $entry['rank'] : $entry['standing_rank'] }}</td>
                    <td class="px-4 py-3">{{ $entry['division_code'] }} · {{ $entry['division_name'] }}</td>
                    @if ($publication->lens === 'overall')
                        <td class="px-4 py-3 text-right">{{ number_format((float) $entry['total_points'], 2) }}</td>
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
