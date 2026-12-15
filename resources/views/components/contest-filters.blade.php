@props(['levels', 'media', 'level' => '', 'medium' => '', 'code' => ''])

<label class="block text-sm font-medium text-gray-700">
    Level
    <select name="level" class="mt-1 block rounded-md border-gray-300 text-sm shadow-sm">
        <option value="">All levels</option>
        @foreach ($levels as $option)
            <option value="{{ $option }}" @selected($level === $option)>{{ $option }}</option>
        @endforeach
    </select>
</label>
<label class="block text-sm font-medium text-gray-700">
    Medium
    <select name="medium" class="mt-1 block rounded-md border-gray-300 text-sm shadow-sm">
        <option value="">All media</option>
        @foreach ($media as $option)
            <option value="{{ $option }}" @selected($medium === $option)>{{ $option }}</option>
        @endforeach
    </select>
</label>
<label class="block text-sm font-medium text-gray-700">
    Blind / number code
    <input type="search" name="code" value="{{ $code }}" maxlength="255"
           class="mt-1 block rounded-md border-gray-300 text-sm shadow-sm">
</label>
