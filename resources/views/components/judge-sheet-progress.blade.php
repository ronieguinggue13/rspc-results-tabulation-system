@props(['progress'])

<div class="space-y-3">
    <p class="text-xs text-gray-600">
        Scored means submitted. Validated sheets were submitted by phase verification or final confirmation and are included in scored sheets. Percentages use assigned sheets.
    </p>
    <div class="flex flex-wrap gap-3">
        @foreach (['Overall' => $progress['overall']] + collect($progress['phases'])->mapWithKeys(
            fn ($counts, $phase) => [$phase === 0 ? 'Single phase' : "Phase {$phase}" => $counts]
        )->all() as $label => $counts)
            <section class="rounded-md border border-gray-200 p-3" aria-label="{{ $label }} judge-sheet progress">
                <h4 class="text-sm font-semibold text-gray-900">{{ $label }}</h4>
                <div class="mt-2 flex items-center gap-3">
                    <div class="h-16 w-16 shrink-0 rounded-full"
                         role="img"
                         aria-label="{{ $counts['assigned'] === 0 ? 'No assigned sheets' : $counts['validated'].' validated, '.($counts['scored'] - $counts['validated']).' awaiting validation, '.($counts['assigned'] - $counts['scored']).' not submitted' }}"
                         style="background: conic-gradient(#16a34a 0% {{ $counts['validated_percent'] ?? 0 }}%, #2563eb {{ $counts['validated_percent'] ?? 0 }}% {{ $counts['scored_percent'] ?? 0 }}%, #e5e7eb {{ $counts['scored_percent'] ?? 0 }}% 100%);">
                    </div>
                    <div class="text-xs text-gray-700">
                        @if ($counts['assigned'] === 0)
                            <p>No assigned sheets</p>
                        @else
                            <p>Scored: {{ $counts['scored'] }}/{{ $counts['assigned'] }} ({{ $counts['scored_percent'] }}%)</p>
                            <p>Validated: {{ $counts['validated'] }}/{{ $counts['assigned'] }} ({{ $counts['validated_percent'] }}%)</p>
                        @endif
                    </div>
                </div>
            </section>
        @endforeach
    </div>
    <p class="text-xs text-gray-600">
        <span class="text-green-700">●</span> Validated
        <span class="ml-2 text-blue-700">●</span> Scored, awaiting validation
        <span class="ml-2 text-gray-400">●</span> Not submitted
    </p>
</div>
