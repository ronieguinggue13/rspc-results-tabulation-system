<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800">Academy registrar</h2></x-slot>
    <div class="py-8"><div class="mx-auto max-w-3xl space-y-4 px-4">
        <a href="{{ route('academy.index') }}" class="text-sm text-indigo-700">Caraga Regional Journalism Academy</a>
        @if (session('status'))<p class="rounded-md bg-green-50 p-4 text-green-800">{{ session('status') }}</p>@endif
        <section class="rounded-lg bg-white p-6 shadow-sm">
            <h3 class="font-semibold">Attendance sheet</h3>
            <p class="mt-2 text-sm text-gray-600">Uses the full enhancement cliniquing list, including automatic selections and provisional results. All recorded coaches are provisional; academy enrollment, speakers and TWG are not yet available.</p>
            @if ($errors->any())<div class="mt-3 rounded-md bg-red-50 p-4 text-red-800"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
            <form method="GET" action="{{ route('academy.registrar.attendance') }}" target="_blank" class="mt-4 flex flex-wrap items-end gap-3">
                <label class="block text-sm">Attendance date
                    <input type="date" name="date" required value="{{ old('date', now()->toDateString()) }}" class="mt-1 block rounded-md border-gray-300">
                </label>
                <button class="rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white">Preview attendance sheet</button>
            </form>
        </section>
        <section class="rounded-lg bg-white p-6 shadow-sm">
            <h3 class="font-semibold">Academy header and footer images</h3>
            <p class="mt-2 text-sm text-gray-600">PNG or JPEG, up to 2 MB per image. Images appear on academy attendance sheets and certificates.</p>
            @foreach ($assets as $asset => $details)
                <form method="POST" action="{{ route('academy.branding.upload', $asset) }}" enctype="multipart/form-data" class="mt-4 border-t pt-4">
                    @csrf
                    <label class="block text-sm">{{ $details['label'] }}
                        @if ($branding[$asset])<img src="{{ route('academy.branding.show', $asset) }}" alt="{{ $details['label'] }}" class="my-2 max-h-20 max-w-full object-contain">@endif
                        <input type="file" name="image" accept=".png,.jpg,.jpeg" required class="mt-1 block w-full text-sm">
                    </label>
                    <button class="mt-2 rounded-md border border-indigo-700 px-3 py-2 text-sm text-indigo-700">Upload {{ $details['label'] }}</button>
                </form>
            @endforeach
        </section>
    </div></div>
</x-app-layout>
