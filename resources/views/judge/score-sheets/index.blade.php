<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Judge score sheets</h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8">
            @if (session('status'))
                <div class="mb-4 rounded-md bg-green-50 p-4 text-sm text-green-800" role="status">
                    {{ session('status') }}
                </div>
            @endif

            <div class="overflow-hidden rounded-lg bg-white shadow-sm" x-data="{ contestType: '', level: '', medium: '' }">
                <div class="flex flex-wrap gap-3 border-b border-gray-200 px-6 py-4">
                    <x-contest-type-filter x-model="contestType" />
                    <label class="block text-sm font-medium text-gray-700">
                        Level
                        <select x-model="level" class="mt-1 block rounded-md border-gray-300 text-sm shadow-sm">
                            <option value="">All levels</option>
                            @foreach ($assignments->pluck('contest.level')->filter()->unique()->sort() as $option)
                                <option value="{{ $option }}">{{ $option }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block text-sm font-medium text-gray-700">
                        Medium
                        <select x-model="medium" class="mt-1 block rounded-md border-gray-300 text-sm shadow-sm">
                            <option value="">All media</option>
                            @foreach ($assignments->pluck('contest.language')->filter()->unique()->sort() as $option)
                                <option value="{{ $option }}">{{ $option }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <div class="divide-y divide-gray-200">
                    @forelse ($assignments as $assignment)
                        @php
                            $contest = $assignment['contest'];
                            $phase = $assignment['phase'];
                        @endphp
                        <article data-contest-type="{{ $contest->category->type }}" data-level="{{ $contest->level }}" data-medium="{{ $contest->language }}"
                                 x-show="(!contestType || contestType === $el.dataset.contestType) && (!level || level === $el.dataset.level) && (!medium || medium === $el.dataset.medium)"
                                 class="flex flex-col gap-3 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <h3 class="font-medium text-gray-900">{{ $contest->category->name }}</h3>
                                <p class="text-sm text-gray-600">
                                    {{ $contest->level }} / {{ $contest->language }}
                                    @if ($phase !== null)
                                        · Phase {{ $phase }}
                                    @endif
                                </p>
                            </div>
                            <div class="flex items-center gap-4">
                                <span class="rounded-full px-3 py-1 text-xs font-medium
                                    {{ $assignment['sheet_status'] === 'submitted'
                                        ? 'bg-green-100 text-green-800'
                                        : ($assignment['sheet_status'] === 'draft'
                                            ? 'bg-amber-100 text-amber-800'
                                            : 'bg-gray-100 text-gray-700') }}">
                                    {{ str_replace('_', ' ', ucfirst($assignment['sheet_status'])) }}
                                </span>
                                @if (! in_array($contest->status, ['locked', 'published'], true) && $assignment['phase_available'])
                                    <a class="text-sm font-medium text-indigo-700 hover:text-indigo-900"
                                       href="{{ route('judge.score-sheets.edit', ['contest' => $contest, 'phase' => $phase]) }}">
                                        {{ $assignment['sheet_status'] === 'submitted' ? 'View sheet' : 'Open sheet' }}
                                    </a>
                                @elseif ($phase !== null && ! $assignment['phase_available'])
                                    <span class="text-sm text-amber-700">
                                        @if ($contest->isPhaseVerified($phase))
                                            Verified and locked
                                        @else
                                            Waiting for Phase {{ $phase - 1 }} verification
                                        @endif
                                    </span>
                                @else
                                    <span class="text-sm text-gray-500">Locked</span>
                                @endif
                            </div>
                        </article>
                    @empty
                        <p class="px-6 py-8 text-sm text-gray-600">No contests are assigned to you.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
