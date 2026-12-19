<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800">Caraga Regional Journalism Academy</h2></x-slot>
    <div class="py-8"><div class="mx-auto max-w-4xl space-y-4 px-4">
        @if (session('status'))<p class="rounded-md bg-green-50 p-4 text-green-800">{{ session('status') }}</p>@endif
        @if ($errors->any())<div class="rounded-md bg-red-50 p-4 text-red-800"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <a href="{{ route('academy.registrar.index') }}" class="inline-block rounded-md border border-indigo-700 bg-white px-4 py-2 text-sm font-medium text-indigo-700">Academy registrar</a>
        @role('super_admin')
            <a href="{{ route('academy.certificates.create') }}" class="inline-block rounded-md border border-indigo-700 bg-white px-4 py-2 text-sm font-medium text-indigo-700">Print certificates of participation</a>
        @endrole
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
