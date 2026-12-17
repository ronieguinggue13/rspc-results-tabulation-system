@props(['contestant', 'criteria', 'scoreRows', 'componentRows', 'disabled' => false])

@php
    $sections = ['News', 'Editorial', 'Feature', 'Sports'];
@endphp
<div class="space-y-4">
    <p class="text-sm text-gray-600">The team score is the average of the four section totals.</p>
    <div class="grid gap-4 sm:grid-cols-2">
        @foreach ($sections as $index => $section)
            <fieldset class="rounded-md border border-gray-200 p-3">
                <legend class="px-1 font-medium">{{ $section }}</legend>
                @foreach ($criteria as $criterion)
                    @php
                        $position = $index + 1;
                        $component = $componentRows->get($contestant->id.'-'.$criterion->id.'-'.$position);
                        $maximum = rtrim(rtrim(number_format((float) $criterion->max_points, 2, '.', ''), '0'), '.');
                    @endphp
                    <label class="mt-2 block text-sm text-gray-700">
                        {{ $criterion->name }} (Max {{ $maximum }})
                        <input type="number" name="components[{{ $contestant->id }}][{{ $criterion->id }}][{{ $position }}]"
                               value="{{ old("components.{$contestant->id}.{$criterion->id}.{$position}", $component?->raw_score) }}"
                               min="0" max="{{ $criterion->max_points }}" step="0.01" data-score-component
                               data-component-group-id="{{ $criterion->id }}" @disabled($disabled)
                               class="mt-1 block w-full rounded-md border-gray-300">
                    </label>
                @endforeach
            </fieldset>
        @endforeach
    </div>
    <div class="space-y-1 text-xs text-gray-600">
        @foreach ($criteria as $criterion)
            @php
                $score = $scoreRows->get($contestant->id.'-'.$criterion->id);
                $hasComponents = collect(range(1, 4))->contains(fn ($position) => $componentRows->has($contestant->id.'-'.$criterion->id.'-'.$position));
                $incomplete = $hasComponents && collect(range(1, 4))->contains(fn ($position) => $componentRows->get($contestant->id.'-'.$criterion->id.'-'.$position)?->raw_score === null);
            @endphp
            <div data-score-component-group data-component-group-id="{{ $criterion->id }}" data-precision="4"
                 @if ($score && ! $hasComponents) data-legacy-score="{{ $score->raw_score }}" @endif
                 @if ($score && $incomplete) data-saved-score="{{ $score->raw_score }}" @endif>
                {{ $criterion->name }} average: <span data-component-average>—</span>.
                @if ($score && ! $hasComponents)
                    Existing combined score: {{ number_format((float) $score->raw_score, 2) }}. Enter all section scores to replace it.
                @elseif ($score && $incomplete)
                    Last saved combined score: {{ number_format((float) $score->raw_score, 2) }}. Complete the section scores to replace it.
                @endif
            </div>
        @endforeach
    </div>
</div>
