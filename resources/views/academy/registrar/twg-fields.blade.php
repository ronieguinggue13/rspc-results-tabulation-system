@php($formId = $twg ? (string) $twg->id : 'new')
@php($useOld = old('_twg_form') === $formId && $errors->any())
<input type="hidden" name="_twg_form" value="{{ $formId }}">
<div class="grid gap-3 sm:grid-cols-2">
    <label class="block text-sm">Complete name
        <input type="text" name="name" required maxlength="255" value="{{ $useOld ? old('name') : $twg?->name }}" class="mt-1 block w-full rounded-md border-gray-300">
    </label>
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
    <label class="block text-sm">School / office
        <input type="text" name="school_office" maxlength="255" value="{{ $useOld ? old('school_office') : $twg?->school_office }}" class="mt-1 block w-full rounded-md border-gray-300">
    </label>
</div>
