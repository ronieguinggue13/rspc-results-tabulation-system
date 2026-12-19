<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800">Academy registrar</h2></x-slot>
    <div class="py-8"><div class="mx-auto max-w-3xl space-y-4 px-4">
        <a href="{{ route('academy.index') }}" class="text-sm text-indigo-700">Caraga Regional Journalism Academy</a>
        @if (session('status'))<p class="rounded-md bg-green-50 p-4 text-green-800">{{ session('status') }}</p>@endif
        @if ($errors->any())<div class="rounded-md bg-red-50 p-4 text-red-800"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <section class="rounded-lg bg-white p-6 shadow-sm">
            <h3 class="font-semibold">Filter registrar participants</h3>
            <p class="mt-2 text-sm text-gray-600">Filters apply to the participant checklist and TWG list. Category filtering excludes TWGs, who have no contest category. Attendance printing remains unfiltered.</p>
            <form method="GET" action="{{ route('academy.registrar.index') }}" class="mt-4 space-y-3">
                @include('academy.registrar.filter-fields', ['includeSpeakers' => in_array($filters['participant_type'] ?? '', ['speaker_internal', 'speaker_external'], true)])
                <button class="rounded-md bg-indigo-700 px-4 py-2 text-sm text-white">Apply filters</button>
                <a href="{{ route('academy.registrar.index') }}" class="px-3 text-sm text-indigo-700">Clear</a>
            </form>
            <a href="{{ route('academy.registrar.id-cards', ['filters' => $filters]) }}" class="mt-4 inline-block text-sm text-indigo-700">Print Academy ID cards with these filters</a>
        </section>
        <section class="rounded-lg bg-white p-6 shadow-sm">
            <h3 class="font-semibold">Attendance sheet</h3>
            <p class="mt-2 text-sm text-gray-600">Uses the full enhancement cliniquing list, including automatic selections and provisional results, and enrolled TWGs. Speaker enrollment is not yet available.</p>
            <form method="GET" action="{{ route('academy.registrar.attendance') }}" target="_blank" class="mt-4 flex flex-wrap items-end gap-3">
                <label class="block text-sm">Attendance date
                    <input type="date" name="date" required value="{{ old('date', now()->toDateString()) }}" class="mt-1 block rounded-md border-gray-300">
                </label>
                <button class="rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white">Preview attendance sheet</button>
            </form>
        </section>
        <section class="rounded-lg bg-white p-6 shadow-sm" id="document-checklist">
            <h3 class="font-semibold">Participant document checklist</h3>
            <p class="mt-2 text-sm text-gray-600">Mark copies received for learners, coaches, and enrolled TWGs. This records a checklist only; it does not upload documents.</p>
            <div class="mt-4 space-y-3">
                @forelse ($participants as $participant)
                    @php($checklist = $checklists->get($participant['participant_key']))
                    <form method="POST" action="{{ route('academy.registrar.checklist.update') }}" class="border-t pt-3">
                        @csrf
                        @include('academy.registrar.filter-hidden')
                        <input type="hidden" name="participant_key" value="{{ $participant['participant_key'] }}">
                        <p class="font-medium">{{ $participant['name'] }} <span class="text-sm font-normal text-gray-600">({{ $participant['role'] }} · {{ $participant['division'] }} · {{ $participant['school'] }})</span></p>
                        <div class="mt-2 flex flex-wrap items-center gap-4 text-sm">
                            <input type="hidden" name="authority_to_travel" value="0">
                            <label><input type="checkbox" name="authority_to_travel" value="1" @checked($checklist?->authority_to_travel)> Copy of Authority to Travel</label>
                            <input type="hidden" name="legal_basis" value="0">
                            <label><input type="checkbox" name="legal_basis" value="1" @checked($checklist?->legal_basis)> Legal Basis / Issuance copy</label>
                            <button class="rounded-md border border-indigo-700 px-3 py-1 text-indigo-700">Save checklist</button>
                        </div>
                    </form>
                @empty
                    <p class="text-sm text-gray-600">No Academy attendance participants.</p>
                @endforelse
            </div>
        </section>
        <section class="rounded-lg bg-white p-6 shadow-sm">
            <h3 class="font-semibold">TWG enrollment</h3>
            <p class="mt-2 text-sm text-gray-600">Enrolled TWGs appear on the Academy attendance sheet. Only the name is required.</p>
            <form method="POST" action="{{ route('academy.registrar.twgs.store') }}" class="mt-4 space-y-3">
                @csrf
                @include('academy.registrar.filter-hidden')
                @include('academy.registrar.twg-fields', ['twg' => null])
                <button class="rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white">Enroll TWG</button>
            </form>
            <h4 class="mt-6 font-semibold">Enrolled TWGs ({{ $twgs->count() }})</h4>
            @forelse ($twgs as $twg)
                <details class="mt-3 border-t pt-3" @if (old('_twg_form') === (string) $twg->id && $errors->any()) open @endif>
                    <summary class="cursor-pointer">{{ $twg->name }} @if ($twg->division) — {{ $twg->division->code }} @endif</summary>
                    <form method="POST" action="{{ route('academy.registrar.twgs.update', $twg) }}" class="mt-3 space-y-3">
                        @csrf
                        @method('PUT')
                        @include('academy.registrar.filter-hidden')
                        @include('academy.registrar.twg-fields', ['twg' => $twg])
                        <button class="rounded-md border border-indigo-700 px-3 py-2 text-sm text-indigo-700">Save changes</button>
                    </form>
                    <form method="POST" action="{{ route('academy.registrar.twgs.destroy', $twg) }}" class="mt-3" onsubmit="return confirm('Remove this TWG enrollment?')">
                        @csrf
                        @method('DELETE')
                        @include('academy.registrar.filter-hidden')
                        <button class="rounded-md border border-red-700 px-3 py-2 text-sm text-red-700">Remove enrollment</button>
                    </form>
                </details>
            @empty
                <p class="mt-2 text-sm text-gray-600">No TWGs enrolled.</p>
            @endforelse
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
