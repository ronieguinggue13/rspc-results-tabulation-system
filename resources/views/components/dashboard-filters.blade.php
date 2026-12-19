<form method="GET" action="{{ url()->current() }}" class="flex flex-wrap items-end gap-3 rounded-lg bg-white p-4 shadow-sm">
    <label class="text-sm">Contest
        <select name="contest_id" class="mt-1 block max-w-72 rounded-md border-gray-300">
            <option value="">All contests</option>
            @foreach ($filterOptions['contests'] as $option)
                <option value="{{ $option->id }}" @selected((string) ($filters['contest_id'] ?? '') === (string) $option->id)>{{ $option->category->name }} · {{ $option->level }} · {{ $option->language }}</option>
            @endforeach
        </select>
    </label>
    <label class="text-sm">Level
        <select name="level" class="mt-1 block rounded-md border-gray-300">
            <option value="">All levels</option>
            @foreach ($filterOptions['levels'] as $option)
                <option value="{{ $option }}" @selected(($filters['level'] ?? '') === $option)>{{ $option }}</option>
            @endforeach
        </select>
    </label>
    <label class="text-sm">Medium
        <select name="language" class="mt-1 block rounded-md border-gray-300">
            <option value="">All media</option>
            @foreach ($filterOptions['languages'] as $option)
                <option value="{{ $option }}" @selected(($filters['language'] ?? '') === $option)>{{ $option }}</option>
            @endforeach
        </select>
    </label>
    <label class="text-sm">Division
        <select name="division_id" class="mt-1 block rounded-md border-gray-300">
            <option value="">All divisions</option>
            @foreach ($filterOptions['divisions'] as $option)
                <option value="{{ $option->id }}" @selected((string) ($filters['division_id'] ?? '') === (string) $option->id)>{{ $option->name }} ({{ $option->code }})</option>
            @endforeach
        </select>
    </label>
    <button class="rounded-md bg-indigo-700 px-4 py-2 text-sm text-white">Apply filters</button>
    <a href="{{ url()->current() }}" class="px-2 py-2 text-sm text-indigo-700">Clear</a>
</form>
