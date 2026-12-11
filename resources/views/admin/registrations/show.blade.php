<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                    {{ $contest->category->name }}
                    @if ($contest->category->type === 'school_paper')
                        · School Paper · 1 Phase
                    @elseif ($contest->category->type === 'individual')
                        · Individual · 3 Phases
                    @else
                        · Group · 1 Phase
                    @endif
                </h2>
                <p class="mt-1 text-sm text-gray-600">{{ $contest->level }} / {{ $contest->language }}</p>
            </div>
            <a href="{{ route('admin.registrations.create', $contest) }}"
               class="rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-800">
                Register entry
            </a>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            @if (session('status'))
                <div class="mb-4 rounded-md bg-green-50 p-4 text-sm text-green-800" role="status">
                    {{ session('status') }}
                </div>
            @endif
            @if (session('error'))
                <div class="mb-4 rounded-md bg-red-50 p-4 text-sm text-red-800" role="alert">
                    {{ session('error') }}
                </div>
            @endif

            <div class="overflow-hidden rounded-lg bg-white shadow-sm">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wide text-gray-500">Division</th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wide text-gray-500">Entry</th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wide text-gray-500">School</th>
                                @if ($contest->category->type === 'school_paper')
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wide text-gray-500">School paper</th>
                                @endif
                                @if ($contest->category->usesStationName())
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wide text-gray-500">Station</th>
                                @endif
                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wide text-gray-500">Blind code</th>
                                <th scope="col" class="px-6 py-3 text-right text-xs font-medium uppercase tracking-wide text-gray-500">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 bg-white">
                            @forelse ($contestants as $contestant)
                                <tr>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $contestant->division->name }}</td>
                                    <td class="px-6 py-4 text-sm text-gray-900">
                                        <div class="font-medium">{{ $contestant->full_name }}</div>
                                        @if ($contestant->teamMembers->isNotEmpty())
                                            <div class="mt-1 text-xs text-gray-500">
                                                {{ $contestant->teamMembers->count() }} team members
                                            </div>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 text-sm text-gray-700">{{ $contestant->school }}</td>
                                    @if ($contest->category->type === 'school_paper')
                                        <td class="px-6 py-4 text-sm text-gray-700">{{ $contestant->school_paper_name }}</td>
                                    @endif
                                    @if ($contest->category->usesStationName())
                                        <td class="px-6 py-4 text-sm text-gray-700">{{ $contestant->station_name }}</td>
                                    @endif
                                    <td class="whitespace-nowrap px-6 py-4 font-mono text-sm text-gray-700">{{ $contestant->pen_name }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-right text-sm">
                                        @if (! in_array($contest->status, ['locked', 'published'], true))
                                            <a href="{{ route('admin.registrations.edit', [$contest, $contestant]) }}"
                                               class="font-medium text-indigo-700 hover:text-indigo-900">
                                                Edit
                                            </a>
                                        @else
                                            <span class="text-gray-500">Locked</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ 5 + ($contest->category->type === 'school_paper' ? 1 : 0) + ($contest->category->usesStationName() ? 1 : 0) }}" class="px-6 py-8 text-sm text-gray-600">
                                        No entries registered for this contest.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if ($contestants->hasPages())
                    <div class="border-t border-gray-200 px-6 py-4">{{ $contestants->links() }}</div>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
