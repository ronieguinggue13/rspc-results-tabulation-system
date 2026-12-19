<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800">Scanned score sheets · {{ $contest->category->name }}</h2></x-slot>
    <div class="py-8"><div class="mx-auto max-w-4xl space-y-4 px-4">
        <p class="text-sm text-gray-600">{{ $contest->level }} / {{ $contest->language }}. These files are for reference only; uploading does not extract or change scores.</p>
        @if (session('status'))<p class="rounded-md bg-green-50 p-4 text-green-800">{{ session('status') }}</p>@endif
        @if ($errors->any())<div class="rounded-md bg-red-50 p-4 text-red-800"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        @if ($isAdmin)
            <form method="POST" action="{{ route('scanned-score-sheets.store', $contest) }}" enctype="multipart/form-data" class="space-y-4 rounded-lg bg-white p-6">
                @csrf
                <label class="block text-sm">Assigned judge and phase
                    <select name="assignment" required class="mt-1 block w-full rounded-md border-gray-300">
                        <option value="">Select an assignment</option>
                        @foreach ($contest->judges as $judge)
                            <option value="{{ $judge->id }}:{{ $judge->pivot->phase ?? 0 }}">{{ $judge->name }} · {{ $judge->pivot->phase === null ? 'Single phase' : 'Phase '.$judge->pivot->phase }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block text-sm">Scanned sheet (PDF, JPEG or PNG; maximum 10 MB)
                    <input type="file" name="scan" accept=".pdf,.jpg,.jpeg,.png" required class="mt-1 block w-full text-sm">
                </label>
                <button class="rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white">Upload for reference</button>
            </form>
        @endif
        <section class="rounded-lg bg-white p-6">
            <h3 class="font-semibold">Uploaded sheets</h3>
            @forelse ($scans as $scan)
                <p class="mt-3 text-sm">{{ $scan->judge->name }} · {{ $scan->phase === null ? 'Single phase' : 'Phase '.$scan->phase }} · {{ $scan->created_at->toDayDateTimeString() }}
                    <a class="ml-2 text-indigo-700" href="{{ route('scanned-score-sheets.download', $scan) }}">Download</a>
                </p>
            @empty
                <p class="mt-3 text-sm text-gray-600">No scanned sheets uploaded.</p>
            @endforelse
        </section>
    </div></div>
</x-app-layout>
