@props(['phases'])

<section class="rounded-lg bg-white p-6 shadow-sm">
    <h3 class="text-lg font-semibold text-gray-900">Phase results side by side</h3>
    <p class="mt-1 text-sm text-gray-600">Preliminary results are calculated from submitted sheets and are not saved or verified.</p>
    <div class="mt-4 overflow-x-auto">
        <div class="grid min-w-[900px] grid-cols-3 gap-4">
            @foreach ($phases as $phase)
                <section class="rounded-md border border-gray-200">
                    <div class="border-b border-gray-200 px-4 py-3">
                        <h4 class="font-semibold text-gray-900">Phase {{ $phase['phase'] }}</h4>
                        <p class="text-xs {{ $phase['verified'] ? 'text-green-700' : 'text-amber-700' }}">
                            {{ $phase['verified'] ? 'Verified' : 'Preliminary / not verified' }}
                        </p>
                    </div>
                    @if ($phase['error'])
                        <p class="p-4 text-sm text-amber-800">{{ $phase['error'] }}</p>
                    @elseif ($phase['rows'] === [])
                        <p class="p-4 text-sm text-gray-600">No saved results.</p>
                    @else
                        <table class="w-full text-sm">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th scope="col" class="px-3 py-2 text-left">Rank</th>
                                    <th scope="col" class="px-3 py-2 text-left">Blind code</th>
                                    <th scope="col" class="px-3 py-2 text-right">Score</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($phase['rows'] as $row)
                                    <tr>
                                        <td class="whitespace-nowrap px-3 py-2">{{ $row['is_disqualified'] ? 'DQ' : ($row['rank'] ?? '—') }}</td>
                                        <td class="whitespace-nowrap px-3 py-2">{{ $row['code'] }}</td>
                                        <td class="whitespace-nowrap px-3 py-2 text-right">{{ $row['total_score'] !== null ? number_format((float) $row['total_score'], 2) : '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </section>
            @endforeach
        </div>
    </div>
</section>
