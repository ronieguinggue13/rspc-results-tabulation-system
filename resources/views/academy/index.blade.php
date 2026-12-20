<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800">Caraga Regional Journalism Academy</h2></x-slot>
    <div class="py-8"><div class="mx-auto max-w-4xl space-y-4 px-4">
        @if (session('status'))<p class="rounded-md bg-green-50 p-4 text-green-800">{{ session('status') }}</p>@endif
        @if ($errors->any())<div class="rounded-md bg-red-50 p-4 text-red-800"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <a href="{{ route('academy.library.index') }}" class="inline-block rounded-md border border-indigo-700 bg-white px-4 py-2 text-sm font-medium text-indigo-700">Academy learning resource library</a>
        @hasanyrole('super_admin|registrar')
            <a href="{{ route('academy.registrar.index') }}" class="inline-block rounded-md border border-indigo-700 bg-white px-4 py-2 text-sm font-medium text-indigo-700">Academy registrar</a>
            <a href="{{ route('academy.activities.index') }}" class="inline-block rounded-md border border-indigo-700 bg-white px-4 py-2 text-sm font-medium text-indigo-700">Current activity and attendance</a>
            <a href="{{ route('academy.registrar.id-cards') }}" class="inline-block rounded-md border border-indigo-700 bg-white px-4 py-2 text-sm font-medium text-indigo-700">Print Academy ID cards</a>
        @endhasanyrole
        @hasanyrole('super_admin|RTWG_admin')
            <a href="{{ route('academy.cliniquing.index') }}" class="inline-block rounded-md border border-indigo-700 bg-white px-4 py-2 text-sm font-medium text-indigo-700">Manage enhancement cliniquing</a>
            <a href="{{ route('admin.reports.cliniquing') }}" target="_blank" rel="noopener" class="inline-block rounded-md border border-indigo-700 bg-white px-4 py-2 text-sm font-medium text-indigo-700">Print enhancement cliniquing list</a>
        @endhasanyrole
        @role('super_admin')
            <a href="{{ route('academy.certificates.create') }}" class="inline-block rounded-md border border-indigo-700 bg-white px-4 py-2 text-sm font-medium text-indigo-700">Print certificates of participation</a>
        @endrole
        <section class="rounded-lg bg-white p-6 shadow-sm">
            <h3 class="font-semibold">Shared contest field</h3>
            <p class="mt-2 text-sm text-gray-600">One shared value only; changing it does not create or separate event histories.</p>
            @if ($eventField)
                <p class="mt-2 font-medium">{{ $eventField['year'] }} - {{ $eventField['venue'] }} - {{ $eventField['level'] }}</p>
            @else
                <p class="mt-2 text-sm text-gray-600">Not configured.</p>
            @endif
            @role('super_admin')
                <form method="POST" action="{{ route('academy.event-field.update') }}" class="mt-4 flex flex-wrap items-end gap-3">
                    @csrf
                    <label class="text-sm">Contest year<input type="number" name="year" required min="1900" max="2100" value="{{ old('year', $eventField['year'] ?? '') }}" class="mt-1 block rounded-md border-gray-300"></label>
                    <label class="text-sm">Venue<input name="venue" required maxlength="200" value="{{ old('venue', $eventField['venue'] ?? '') }}" class="mt-1 block rounded-md border-gray-300"></label>
                    <label class="text-sm">Field level<select name="level" required class="mt-1 block rounded-md border-gray-300"><option value="">Select</option>@foreach (['Division', 'Region', 'Unit'] as $level)<option value="{{ $level }}" @selected(old('level', $eventField['level'] ?? '') === $level)>{{ $level }}</option>@endforeach</select></label>
                    <button class="rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white">Save shared field</button>
                </form>
            @endrole
        </section>
        <section class="rounded-lg bg-white p-6 shadow-sm">
            <h3 class="font-semibold">Academy logo</h3>
            @if ($hasLogo)
                <img src="{{ route('academy.logo') }}" alt="Academy logo" class="mt-4 max-h-32 max-w-full object-contain">
            @else
                <p class="mt-2 text-sm text-gray-600">No academy logo has been uploaded.</p>
            @endif
            @role('super_admin')
            <form method="POST" action="{{ route('academy.logo.upload') }}" enctype="multipart/form-data" class="mt-4 space-y-3">
                @csrf
                <label class="block text-sm">PNG or JPEG, up to 2 MB
                    <input type="file" name="logo" accept=".png,.jpg,.jpeg" required class="mt-1 block w-full text-sm">
                </label>
                <button class="rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white">Upload academy logo</button>
            </form>
            @endrole
        </section>
    </div></div>
</x-app-layout>
