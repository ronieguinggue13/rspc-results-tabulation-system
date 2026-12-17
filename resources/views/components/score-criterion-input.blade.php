@props(['contest', 'contestant', 'criterion', 'score', 'componentRows', 'disabled' => false])

@php
    $labels = \App\Support\ScoreComponents::labels($contest, $criterion);
    $optionalPositions = \App\Support\ScoreComponents::optionalPositions($contest, $criterion);
    $maximum = rtrim(rtrim(number_format((float) $criterion->max_points, 2, '.', ''), '0'), '.');
    $hasComponents = collect(array_keys($labels))->contains(
        fn ($index) => $componentRows->has($contestant->id.'-'.$criterion->id.'-'.($index + 1))
    );
    $legacy = $labels !== [] && $score && ! $hasComponents;
    $incomplete = $hasComponents && collect(array_keys($labels))->contains(
        fn ($index) => ! in_array($index + 1, $optionalPositions, true)
            && $componentRows->get($contestant->id.'-'.$criterion->id.'-'.($index + 1))?->raw_score === null
    );
@endphp

@if ($labels !== [])
    <fieldset class="text-sm text-gray-700" data-score-component-group @if ($legacy) data-legacy-score="{{ $score->raw_score }}" @endif>
        <legend class="font-medium">{{ $criterion->name }} (Max {{ $maximum }}; average)</legend>
        @if ($legacy)
            <p class="mt-1 text-xs text-gray-600">Existing combined score: {{ number_format((float) $score->raw_score, 2) }}. Enter all required individual scores to replace it.</p>
        @elseif ($score && $incomplete)
            <p class="mt-1 text-xs text-gray-600">Last saved combined score: {{ number_format((float) $score->raw_score, 2) }}. Complete the individual scores to replace it.</p>
        @endif
        @foreach ($labels as $index => $label)
            @php
                $position = $index + 1;
                $component = $componentRows->get($contestant->id.'-'.$criterion->id.'-'.$position);
            @endphp
            <label class="mt-2 block">
                {{ $label }} (Max {{ $maximum }}{{ in_array($position, $optionalPositions, true) ? '; optional' : '' }})
                <input type="number" name="components[{{ $contestant->id }}][{{ $criterion->id }}][{{ $position }}]"
                       value="{{ old("components.{$contestant->id}.{$criterion->id}.{$position}", $component?->raw_score) }}"
                       min="0" max="{{ $criterion->max_points }}" step="0.01" data-score-component
                       @if (in_array($position, $optionalPositions, true)) data-optional-component @endif @disabled($disabled)
                       class="mt-1 block w-full rounded-md border-gray-300">
            </label>
        @endforeach
        <p class="mt-2 text-xs">Average: <span data-component-average>—</span></p>
    </fieldset>
@else
    <label class="block text-sm text-gray-700">
        {{ $criterion->group_name ? $criterion->group_name.' · ' : '' }}{{ $criterion->name }} (Max {{ $maximum }})
        @if ($score)
            <span class="block text-xs text-gray-500">Currently encoded: {{ number_format((float) $score->raw_score, 2) }}</span>
        @endif
        <input type="number" name="scores[{{ $contestant->id }}][{{ $criterion->id }}]"
               value="{{ old("scores.{$contestant->id}.{$criterion->id}", $score ? number_format((float) $score->raw_score, 2, '.', '') : null) }}"
               min="0" max="{{ $criterion->max_points }}" step="0.01" data-criterion-input @disabled($disabled)
               class="mt-1 block w-full rounded-md border-gray-300">
    </label>
@endif
