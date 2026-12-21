<fieldset class="mt-3">
    <legend class="text-sm font-medium text-gray-700">Select at least one column</legend>
    <input type="hidden" name="select_columns" value="1">
    <div class="mt-2 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($columns as $key => $label)
            <label class="text-sm text-gray-700">
                <input type="checkbox" name="columns[]" value="{{ $key }}" @checked(! isset($selectedColumns) || in_array($key, $selectedColumns, true))>
                {{ $label }}
            </label>
        @endforeach
    </div>
</fieldset>
