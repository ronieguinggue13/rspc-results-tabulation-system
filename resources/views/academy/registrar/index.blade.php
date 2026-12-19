<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800">Academy registrar</h2></x-slot>
    <div class="py-8"><div class="mx-auto max-w-3xl space-y-4 px-4">
        <a href="{{ route('academy.index') }}" class="text-sm text-indigo-700">Caraga Regional Journalism Academy</a>
        <section class="rounded-lg bg-white p-6 shadow-sm">
            <h3 class="font-semibold">Attendance sheet</h3>
            <p class="mt-2 text-sm text-gray-600">Uses the full enhancement cliniquing list, including automatic selections and provisional results. Academy enrollment is not yet available; coaches, speakers and TWG are not included.</p>
            @if ($errors->any())<div class="mt-3 rounded-md bg-red-50 p-4 text-red-800"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
            <form method="GET" action="{{ route('academy.registrar.attendance') }}" target="_blank" class="mt-4 flex flex-wrap items-end gap-3">
                <label class="block text-sm">Attendance date
                    <input type="date" name="date" required value="{{ old('date', now()->toDateString()) }}" class="mt-1 block rounded-md border-gray-300">
                </label>
                <button class="rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white">Preview attendance sheet</button>
            </form>
        </section>
    </div></div>
</x-app-layout>
