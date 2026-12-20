<div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
    <label class="block text-sm">Participant type
        <select name="filters[participant_type]" class="mt-1 block w-full rounded-md border-gray-300">
            <option value="">All participant types</option>
            @foreach (['learner' => 'Learners', 'coach' => 'Coaches', 'twg' => 'TWGs'] + (! empty($includeSpeakers) ? ['speaker_internal' => 'Internal speakers', 'speaker_external' => 'External speakers'] : ['speaker_external' => 'External speakers']) as $value => $label)
                <option value="{{ $value }}" @selected(($filters['participant_type'] ?? '') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <label class="block text-sm">Contest category
        <select name="filters[category_id]" class="mt-1 block w-full rounded-md border-gray-300">
            <option value="">All categories</option>
            @foreach ($categories as $category)
                <option value="{{ $category->id }}" @selected((string) ($filters['category_id'] ?? '') === (string) $category->id)>{{ $category->name }}</option>
            @endforeach
        </select>
    </label>
    <label class="block text-sm">Division
        <select name="filters[division_id]" class="mt-1 block w-full rounded-md border-gray-300">
            <option value="">All divisions</option>
            @foreach ($divisions as $division)
                <option value="{{ $division->id }}" @selected((string) ($filters['division_id'] ?? '') === (string) $division->id)>{{ $division->name }} ({{ $division->code }})</option>
            @endforeach
        </select>
    </label>
    <label class="block text-sm">Name
        <input type="search" name="filters[name]" maxlength="255" value="{{ $filters['name'] ?? '' }}" class="mt-1 block w-full rounded-md border-gray-300">
    </label>
    <label class="block text-sm">Document checklist
        <select name="filters[document_status]" class="mt-1 block w-full rounded-md border-gray-300">
            <option value="">All checklist statuses</option>
            @foreach (['complete' => 'Both copies received', 'missing_any' => 'Any copy missing', 'missing_authority' => 'Authority to Travel missing', 'missing_legal' => 'Legal Basis / Issuance missing'] as $value => $label)
                <option value="{{ $value }}" @selected(($filters['document_status'] ?? '') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
</div>
