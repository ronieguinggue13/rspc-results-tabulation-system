<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Assign Judges by Event</h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            @if (session('status'))
                <div class="rounded-md bg-green-50 p-4 text-sm text-green-800" role="status">{{ session('status') }}</div>
            @endif
            @if ($errors->any())
                <div class="rounded-md bg-red-50 p-4 text-sm text-red-800" role="alert">
                    <ul class="list-disc pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="GET" action="{{ route('admin.assignments.by-event') }}" class="rounded-lg bg-white p-6 shadow-sm">
                <label class="block max-w-lg text-sm font-medium text-gray-700">
                    Event
                    <select name="category_id" required class="mt-1 block w-full rounded-md border-gray-300 text-sm">
                        <option value="">Select an event</option>
                        @foreach ($categories as $option)
                            <option value="{{ $option->id }}" @selected($category?->id === $option->id)>
                                {{ $option->name }} · {{ \App\Models\ContestCategory::majorContestGroups()[$option->type] ?? $option->type }}
                            </option>
                        @endforeach
                    </select>
                </label>
                <button type="submit" class="mt-4 rounded-md border border-indigo-700 px-4 py-2 text-sm font-medium text-indigo-700">
                    View event
                </button>
                <a href="{{ route('admin.assignments.index') }}" class="ml-3 text-sm text-indigo-700">Contest assignments</a>
            </form>

            @if ($category)
                <section class="rounded-lg bg-white p-6 shadow-sm">
                    <h3 class="font-semibold text-gray-900">{{ $category->name }}</h3>
                    <p class="mt-2 text-sm text-gray-600">
                        Selected judges are added to all existing levels and media, and all configured phases of this event.
                        @if ($category->name === 'Mobile Journalism')
                            Mobile Journalism uses Phase 1 only.
                        @endif
                        Existing assignments remain unchanged. Validated phases and locked or published contests are skipped.
                        This action does not automatically assign new contests; whole-event settings still apply.
                        Assigned judges cannot validate results in this category.
                    </p>
                    @if ($category->contests->isEmpty())
                        <p class="mt-4 text-sm text-gray-500">This event has no contest configurations.</p>
                    @elseif ($judges->isEmpty())
                        <p class="mt-4 text-sm text-gray-500">No judge accounts exist.</p>
                    @else
                        <form method="POST" action="{{ route('admin.assignments.by-event.store', $category) }}" class="mt-4">
                            @csrf
                            <label class="block max-w-lg text-sm font-medium text-gray-700">
                                Judges
                                <select name="judges[]" multiple size="5" required class="mt-1 block w-full rounded-md border-gray-300 text-sm">
                                    @foreach ($judges as $judge)
                                        <option value="{{ $judge->id }}" @selected(in_array((string) $judge->id, old('judges', []), true))>{{ $judge->name }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <p class="mt-1 text-xs text-gray-500">Use Ctrl or Command to select multiple judges.</p>
                            <button type="submit" class="mt-4 rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white">
                                Assign to event
                            </button>
                        </form>
                    @endif
                </section>

                @if ($category->contests->isNotEmpty())
                    <section class="overflow-x-auto rounded-lg bg-white shadow-sm">
                        <table class="min-w-full divide-y divide-gray-200 text-left text-sm">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-4 py-3">Level</th>
                                    <th class="px-4 py-3">Medium</th>
                                    <th class="px-4 py-3">Phase</th>
                                    <th class="px-4 py-3">Assigned judges</th>
                                    <th class="px-4 py-3">Assignment status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
                                @foreach ($category->contests as $contest)
                                    @foreach ($category->type === 'individual' ? $contest->individualPhases() : [null] as $phase)
                                        @php
                                            $assigned = $contest->judges->filter(fn ($judge) => $judge->pivot->phase == $phase);
                                            $skipped = in_array($contest->status, ['locked', 'published'], true)
                                                || ($phase !== null && $contest->isPhaseVerified($phase))
                                                || ($phase === null && $contest->validator_confirmed_at !== null);
                                        @endphp
                                        <tr>
                                            <td class="px-4 py-3">{{ $contest->level }}</td>
                                            <td class="px-4 py-3">{{ $contest->language }}</td>
                                            <td class="px-4 py-3">{{ $phase === null ? 'Single phase' : 'Phase '.$phase }}</td>
                                            <td class="px-4 py-3">{{ $assigned->isEmpty() ? 'None' : $assigned->pluck('name')->implode(', ') }}</td>
                                            <td class="px-4 py-3">{{ $skipped ? 'Skipped: validated or locked' : 'Open for assignment' }}</td>
                                        </tr>
                                    @endforeach
                                @endforeach
                            </tbody>
                        </table>
                    </section>
                @endif
            @endif
        </div>
    </div>
</x-app-layout>
