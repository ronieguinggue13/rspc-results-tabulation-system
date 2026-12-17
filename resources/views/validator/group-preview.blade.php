<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ $contest->category->name }} · Group Score Preview</h2>
    </x-slot>
    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            <section class="rounded-lg bg-white p-6 shadow-sm" data-code-filter>
                <p class="text-sm text-gray-600">{{ $contest->level }} / {{ $contest->language }}</p>
                <p class="mt-2 text-sm text-amber-800">Preliminary preview only. Results are not saved or confirmed by opening this page.</p>
                @foreach ($judges as $judge)
                    @php $sheet = $sheetEncoders[$judge->id.'|0'] ?? null; @endphp
                    <p class="mt-1 text-sm text-gray-600">{{ $judge->name }} sheet encoders: {{ empty($sheet['encoders']) ? 'Not recorded' : implode(', ', $sheet['encoders']) }}</p>
                @endforeach
                <label class="mt-4 block text-sm font-medium text-gray-700">
                    Filter by blind / number code
                    <input type="search" data-code-search class="mt-1 block rounded-md border-gray-300 text-sm">
                </label>
                <div class="mt-6 overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50"><tr>
                            <th class="px-4 py-3 text-left">Blind code</th>
                            @foreach ($judges as $judge)
                                <th class="px-4 py-3 text-right">{{ $judge->name }} score</th>
                                <th class="px-4 py-3 text-right">{{ $judge->name }} rank</th>
                            @endforeach
                            <th class="px-4 py-3 text-right">Rank sum</th>
                            <th class="px-4 py-3 text-right">Final rank</th>
                        </tr></thead>
                        <tbody class="divide-y divide-gray-200">
                            @foreach ($results as $result)
                                @php
                                    $entry = $contestants->get($result['contestant_id']);
                                    $code = $entry?->phaseCodes->first()?->code ?? $entry?->pen_name ?? "Entry {$result['contestant_id']}";
                                @endphp
                                <tr data-code-row="{{ $code }}">
                                    <td class="px-4 py-3">{{ $code }}</td>
                                    @foreach ($judges as $judge)
                                        @php $score = $judgeTotals[$judge->id][$result['contestant_id']] ?? null; @endphp
                                        <td class="px-4 py-3 text-right">{{ $score !== null ? number_format($score, 2) : '—' }}</td>
                                        <td class="px-4 py-3 text-right">{{ $judgeRankings[$judge->id][$result['contestant_id']] ?? '—' }}</td>
                                    @endforeach
                                    <td class="px-4 py-3 text-right">{{ $result['rank_sum'] ?? '—' }}</td>
                                    <td class="px-4 py-3 text-right">
                                        @if ($result['is_disqualified']) DQ
                                        @elseif ($result['needs_committee_decision']) Awaiting tie-breaker
                                        @else {{ $result['final_rank'] ?? '—' }} @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
            <a href="{{ route('validator.index') }}" class="inline-block rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700">Back to validator dashboard</a>
        </div>
    </div>
</x-app-layout>
