@props(['selected' => '', 'name' => 'contest_type'])

<label class="block text-sm font-medium text-gray-700">
    Contest category
    <select name="{{ $name }}" {{ $attributes->merge(['class' => 'mt-1 block rounded-md border-gray-300 text-sm shadow-sm']) }}>
        <option value="">All contest categories</option>
        @foreach (\App\Models\ContestCategory::majorContestGroups() as $value => $label)
            <option value="{{ $value }}" @selected($selected === $value)>{{ $label }}</option>
        @endforeach
    </select>
</label>
