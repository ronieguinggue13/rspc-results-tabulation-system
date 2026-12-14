<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Learner-contestant history</h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            @if (session('status'))
                <div class="rounded-md bg-green-50 p-4 text-sm text-green-800" role="status">{{ session('status') }}</div>
            @endif
            @if ($errors->any())
                <div class="rounded-md bg-red-50 p-4 text-sm text-red-800" role="alert">
                    <ul class="list-inside list-disc">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <section class="rounded-lg bg-white p-6 shadow-sm">
                <h3 class="font-semibold text-gray-900">Add learner-contestant</h3>
                <p class="mt-1 text-sm text-gray-600">
                    Register a learner in an open individual contest. A new registration ID is generated automatically.
                    For replacements, remove the old unscored entry first; its learner history is retained.
                </p>
                @if ($contests->isEmpty())
                    <p class="mt-4 rounded-md bg-amber-50 p-3 text-sm text-amber-800">
                        No open individual contests are available to register for.
                    </p>
                @else
                    <form method="POST" action="{{ route('admin.learners.store') }}" class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        @csrf
                        <label class="text-sm font-medium text-gray-700">
                            Contest
                            <select name="contest_id" required class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">
                                <option value="">Select contest</option>
                                @foreach ($contests as $contest)
                                    <option value="{{ $contest->id }}" @selected(old('contest_id') == $contest->id)>
                                        {{ $contest->category->name }} · {{ $contest->level }} · {{ $contest->language }}
                                    </option>
                                @endforeach
                            </select>
                        </label>
                        <label class="text-sm font-medium text-gray-700">
                            Division
                            <select name="division_id" required class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">
                                <option value="">Select division</option>
                                @foreach ($divisions as $division)
                                    <option value="{{ $division->id }}" @selected(old('division_id') == $division->id)>
                                        {{ $division->code }} · {{ $division->name }}
                                    </option>
                                @endforeach
                            </select>
                        </label>
                        <label class="text-sm font-medium text-gray-700">
                            Learner name
                            <input name="full_name" value="{{ old('full_name') }}" required maxlength="255"
                                   class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">
                        </label>
                        <label class="text-sm font-medium text-gray-700">
                            Learner Reference Number (LRN)
                            <input name="lrn" value="{{ old('lrn') }}" required inputmode="numeric" pattern="[0-9]{12}" maxlength="12"
                                   class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">
                        </label>
                        <label class="text-sm font-medium text-gray-700">
                            Current RSPC conference/event name
                            <input name="conference_name" value="{{ old('conference_name') }}" required maxlength="255"
                                   placeholder="e.g. RSPC 2026"
                                   class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">
                        </label>
                        <label class="text-sm font-medium text-gray-700">
                            Gender
                            <select name="gender" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">
                                <option value="">Select gender</option>
                                <option value="Male" @selected(old('gender') === 'Male')>Male</option>
                                <option value="Female" @selected(old('gender') === 'Female')>Female</option>
                            </select>
                        </label>
                        <label class="text-sm font-medium text-gray-700">
                            School
                            <input name="school" value="{{ old('school') }}" required maxlength="255"
                                   class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">
                        </label>
                        <label class="text-sm font-medium text-gray-700">
                            Coach
                            <input name="coach" value="{{ old('coach') }}" required maxlength="255"
                                   class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">
                        </label>
                        <div class="flex items-end">
                            <button type="submit" class="rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-800">
                                Add learner and generate registration ID
                            </button>
                        </div>
                    </form>
                @endif
            </section>

            <section class="overflow-hidden rounded-lg bg-white shadow-sm">
                <div class="border-b border-gray-200 px-6 py-4">
                    <div class="flex flex-wrap items-end justify-between gap-4">
                        <div>
                            <h3 class="font-semibold text-gray-900">Learners and RSPC event history</h3>
                            <p class="mt-1 text-sm text-gray-600">System registrations are added automatically; use each learner’s form to add earlier events.</p>
                        </div>
                        <form method="GET" action="{{ route('admin.learners.index') }}" class="flex gap-2">
                            <label class="sr-only" for="learner-search">Search learners and history</label>
                            <input id="learner-search" type="search" name="search" value="{{ $search }}"
                                   placeholder="Name, LRN, or event"
                                   class="rounded-md border-gray-300 text-sm shadow-sm">
                            <button type="submit" class="rounded-md border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700">
                                Search
                            </button>
                        </form>
                    </div>
                </div>
                <div class="divide-y divide-gray-200">
                    @forelse ($learners as $learner)
                        <article class="space-y-4 p-6">
                            <div>
                                <h4 class="font-semibold text-gray-900">{{ $learner->full_name }}</h4>
                                <p class="mt-1 text-sm text-gray-600">LRN: <span class="font-mono">{{ $learner->lrn }}</span></p>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-gray-200 text-left text-sm">
                                    <thead class="bg-gray-50 text-xs uppercase text-gray-600">
                                        <tr>
                                            <th class="px-3 py-2">RSPC conference</th>
                                            <th class="px-3 py-2">Contest event</th>
                                            <th class="px-3 py-2">Registration ID</th>
                                            <th class="px-3 py-2">Record</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-100">
                                        @forelse ($learner->eventHistories as $history)
                                            <tr>
                                                <td class="px-3 py-2">{{ $history->conference_name }}</td>
                                                <td class="px-3 py-2">{{ $history->contest_name }}</td>
                                                <td class="px-3 py-2 font-mono">{{ $history->registration_id ?: '—' }}</td>
                                                <td class="px-3 py-2">{{ $history->source === 'manual' ? 'Previous event' : 'System registration' }}</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="4" class="px-3 py-3 text-gray-500">No RSPC event history recorded.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                            <details>
                                <summary class="cursor-pointer text-sm font-medium text-indigo-700">Add previous RSPC event</summary>
                                <form method="POST" action="{{ route('admin.learners.history.store', $learner) }}" class="mt-3 grid gap-3 sm:grid-cols-3">
                                    @csrf
                                    <label class="text-sm text-gray-700">
                                        RSPC conference/event name
                                        <input name="conference_name" required maxlength="255" placeholder="e.g. RSPC 2025"
                                               class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">
                                    </label>
                                    <label class="text-sm text-gray-700">
                                        Contest event name
                                        <input name="contest_name" required maxlength="255" placeholder="e.g. News Writing"
                                               class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">
                                    </label>
                                    <div class="flex items-end">
                                        <button type="submit" class="rounded-md border border-indigo-700 px-3 py-2 text-sm font-medium text-indigo-700">
                                            Add to history
                                        </button>
                                    </div>
                                </form>
                            </details>
                        </article>
                    @empty
                        <p class="px-6 py-8 text-sm text-gray-600">No learner-contestants with an LRN have been added yet.</p>
                    @endforelse
                </div>
                <div class="border-t border-gray-200 px-6 py-4">{{ $learners->links() }}</div>
            </section>
        </div>
    </div>
</x-app-layout>
