@php($formId = $twg ? (string) $twg->id : 'new')
@php($useOld = old('_twg_form') === $formId && $errors->any())
@php($selectedSchoolOffice = $useOld ? (old('school_office') ?? '') : ($twg?->school_office ?? ''))
@php($schoolOfficeIndex = array_search($selectedSchoolOffice, $schoolOffices, true))
@php($schoolOfficeSelection = $schoolOfficeIndex !== false ? (string) $schoolOfficeIndex : ($selectedSchoolOffice !== '' ? 'new' : ''))
@php($selectedDesignation = $useOld ? (old('designation') ?? '') : ($twg?->designation ?? ''))
@php($designationIndex = array_search($selectedDesignation, $designations, true))
@php($designationSelection = $designationIndex !== false ? (string) $designationIndex : ($selectedDesignation !== '' ? 'new' : ''))
@php($selectedCategories = $useOld ? (old('contest_categories') ?? []) : ($twg?->categories_not_applicable ? ['not_applicable'] : ($twg?->categories->modelKeys() ?? [])))
<input type="hidden" name="_twg_form" value="{{ $formId }}">
<div class="grid gap-3 sm:grid-cols-2">
    <label class="block text-sm">Complete name
        <input type="text" name="name" required maxlength="255" value="{{ $useOld ? old('name') : $twg?->name }}" class="mt-1 block w-full rounded-md border-gray-300">
    </label>
    <div x-data="{ selection: @js($designationSelection), options: @js($designations) }">
        <label for="designation-{{ $formId }}" class="block text-sm">Designation</label>
        <select id="designation-{{ $formId }}" x-model="selection" required class="mt-1 block w-full rounded-md border-gray-300">
            <option value="">Select a designation</option>
            @foreach ($designations as $designation)
                <option value="{{ $loop->index }}">{{ $designation }}</option>
            @endforeach
            <option value="new">Add a new designation</option>
        </select>
        <input type="hidden" name="designation" :value="options[Number(selection)]" :disabled="selection === '' || selection === 'new'">
        <div x-show="selection === 'new'">
            <label for="new-designation-{{ $formId }}" class="mt-3 block text-sm">New designation</label>
            <input id="new-designation-{{ $formId }}" type="text" name="designation" maxlength="255"
                   value="{{ $designationSelection === 'new' ? $selectedDesignation : '' }}" :disabled="selection !== 'new'" :required="selection === 'new'"
                   class="mt-1 block w-full rounded-md border-gray-300">
        </div>
    </div>
    <label class="block text-sm">Employee number
        <input type="text" name="employee_number" maxlength="50" value="{{ $useOld ? old('employee_number') : $twg?->employee_number }}" class="mt-1 block w-full rounded-md border-gray-300">
    </label>
    <label class="block text-sm">Division
        <select name="division_id" class="mt-1 block w-full rounded-md border-gray-300">
            <option value="">Not specified</option>
            @foreach ($divisions as $division)
                <option value="{{ $division->id }}" @selected((string) ($useOld ? old('division_id') : $twg?->division_id) === (string) $division->id)>{{ $division->name }} ({{ $division->code }})</option>
            @endforeach
        </select>
    </label>
    <label class="block text-sm">Contest categories
        <select name="contest_categories[]" multiple required size="5" class="mt-1 block w-full rounded-md border-gray-300">
            <option value="not_applicable" @selected(in_array('not_applicable', $selectedCategories, true))>Not applicable</option>
            @foreach ($categories as $category)
                <option value="{{ $category->id }}" @selected(in_array((string) $category->id, array_map('strval', $selectedCategories), true))>{{ $category->name }} ({{ str_replace('_', ' ', $category->type) }}, ID {{ $category->id }})</option>
            @endforeach
        </select>
        <span class="mt-1 block text-xs text-gray-500">Select one or more categories, or select Not applicable alone. Hold Ctrl (Command on Mac) to select multiple.</span>
    </label>
    <div x-data="{ selection: @js($schoolOfficeSelection), options: @js($schoolOffices) }">
        <label for="school-office-{{ $formId }}" class="block text-sm">School / office</label>
        <select id="school-office-{{ $formId }}" x-model="selection" class="mt-1 block w-full rounded-md border-gray-300">
            <option value="">Not specified</option>
            @foreach ($schoolOffices as $schoolOffice)
                <option value="{{ $loop->index }}">{{ $schoolOffice }}</option>
            @endforeach
            <option value="new">Add a new school / office</option>
        </select>
        <input type="hidden" name="school_office" :value="selection === '' ? '' : options[Number(selection)]" :disabled="selection === 'new'">
        <div x-show="selection === 'new'">
            <label for="new-school-office-{{ $formId }}" class="mt-3 block text-sm">New school / office name</label>
            <input id="new-school-office-{{ $formId }}" type="text" name="school_office" maxlength="255"
                   value="{{ $schoolOfficeSelection === 'new' ? $selectedSchoolOffice : '' }}" :disabled="selection !== 'new'" :required="selection === 'new'"
                   class="mt-1 block w-full rounded-md border-gray-300">
            <p class="mt-1 text-xs text-gray-500">The name is added to the masterlist when the TWG is saved.</p>
        </div>
    </div>
</div>
