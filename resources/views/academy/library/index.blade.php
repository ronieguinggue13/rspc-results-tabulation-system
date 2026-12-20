<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800">Academy Library</h2></x-slot>
    <div class="py-8"><div class="mx-auto max-w-5xl space-y-4 px-4">
        <a href="{{ route('academy.index') }}" class="text-sm text-indigo-700">Caraga Regional Journalism Academy</a>
        @if (session('status'))<p class="rounded-md bg-green-50 p-4 text-green-800">{{ session('status') }}</p>@endif
        @if ($errors->any())<div class="rounded-md bg-red-50 p-4 text-red-800"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <p class="rounded-md bg-amber-50 p-4 text-sm text-amber-900">Local OCR and AI assessment are not operational or verified. Uploaded files do not change official scores or rankings.</p>
        <section class="rounded-lg bg-white p-6 shadow-sm">
            <h3 class="font-semibold">Upload learning resource or top 1 output</h3>
            <form method="POST" action="{{ route('academy.library.store') }}" enctype="multipart/form-data" class="mt-4 space-y-3">
                @csrf
                <label class="block text-sm">Type<select name="kind" required class="block w-full rounded-md border-gray-300"><option value="resource">Learning resource</option><option value="winner">Top 1 manuscript or output</option><option value="score_sheet">Scanned judging sheet</option></select></label>
                <label class="block text-sm">Title<input name="title" required maxlength="200" value="{{ old('title') }}" class="block w-full rounded-md border-gray-300"></label>
                <label class="block text-sm">Winner (required only for top 1 output)
                    <select name="contestant_id" class="block w-full rounded-md border-gray-300">
                        <option value="">Select a winner</option>
                        @foreach ($winners as $winner)<option value="{{ $winner->id }}">{{ $winner->contest->category->name }} · {{ $winner->contest->level }} / {{ $winner->contest->language }} · {{ $winner->full_name }} · {{ $winner->division->name }}</option>@endforeach
                    </select>
                </label>
                <label class="block text-sm">PDF, PNG, JPEG, DOCX or TXT (maximum 10 MB)<input type="file" name="file" accept=".pdf,.png,.jpg,.jpeg,.docx,.txt" required class="block"></label>
                <button class="rounded-md bg-indigo-700 px-4 py-2 text-white">Upload</button>
            </form>
        </section>
        <section class="rounded-lg bg-white p-6 shadow-sm">
            <h3 class="font-semibold">Library files</h3>
            <ul class="mt-3 space-y-2">@forelse ($items as $item)
                <li class="border-t py-3"><a href="{{ route('academy.library.download', $item) }}" class="text-indigo-700">{{ $item->title }}</a> · {{ match ($item->kind) { 'resource' => 'Learning resource', 'winner' => 'Top 1 output', 'score_sheet' => 'Scanned judging sheet' } }} @if ($item->contestant) · {{ $item->contestant->contest->category->name }} · {{ $item->contestant->full_name }} @endif
                    @if (in_array(strtolower(pathinfo($item->path, PATHINFO_EXTENSION)), ['pdf', 'png', 'jpg', 'jpeg'], true))
                        <form method="POST" action="{{ route('academy.library.inspect', $item) }}" class="my-2">@csrf<button class="rounded-md border border-indigo-700 px-3 py-1 text-indigo-700">Run local OCR and advisory analysis</button></form>
                        @foreach ($item->analysis['pages'] ?? [] as $page)
                            <details class="mt-2"><summary class="cursor-pointer">Page {{ $page['page'] }} — unverified; human review required</summary>
                                <div class="grid gap-4 md:grid-cols-2">
                                    <img src="{{ route('academy.library.page', [$item, $page['page']]) }}" alt="Original scanned page {{ $page['page'] }}" class="max-w-full">
                                    <div><h4 class="font-semibold">Extracted fields</h4>
                                        <ul>@forelse ($page['fields'] as $field)<li>{{ $field['label'] }}: {{ $field['value'] }} @if ($field['uncertain']) <strong>(uncertain)</strong> @endif</li>@empty<li>No structured fields extracted; review the original.</li>@endforelse</ul>
                                        <h4 class="font-semibold">OCR transcription</h4><p class="whitespace-pre-wrap">{{ $page['transcription'] }}</p>
                                        <h4 class="font-semibold">Advisory analysis</h4><p class="whitespace-pre-wrap">{{ $page['assessment'] }}</p>
                                    </div>
                                </div>
                            </details>
                        @endforeach
                    @else
                        <p class="mt-2 text-sm text-gray-600">Local AI analysis for DOCX and TXT is not available.</p>
                    @endif
                </li>
            @empty <li>No library files uploaded.</li> @endforelse</ul>
        </section>
    </div></div>
</x-app-layout>
