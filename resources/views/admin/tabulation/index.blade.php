<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Tabulation</h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="overflow-hidden rounded-lg bg-white shadow-sm">
                <form method="GET" action="{{ route('admin.tabulation.index') }}" class="flex flex-wrap items-end gap-3 border-b border-gray-200 px-6 py-4">
                    <x-contest-type-filter :selected="$contestType" />
                    <x-contest-filters :levels="$levels" :media="$media" :level="$level" :medium="$medium" :code="$code" />
                    <button class="rounded-md border border-gray-300 px-4 py-2 text-sm">Filter</button>
                </form>
                <div class="divide-y divide-gray-200">
                    @forelse ($contests as $contest)
                        <article class="flex flex-col gap-3 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <h3 class="font-medium text-gray-900">{{ $contest->category->name }}</h3>
                                <p class="text-sm text-gray-600">
                                    {{ $contest->level }} / {{ $contest->language }}
                                    · {{ $contest->contestants_count }} entries
                                </p>
                            </div>
                            <div class="flex gap-4">
                                <a href="{{ route('admin.scores.edit', $contest) }}"
                                   class="text-sm font-medium text-indigo-700 hover:text-indigo-900">
                                    Input scores
                                </a>
                                <a href="{{ route('admin.tabulation.show', $contest) }}"
                                   class="text-sm font-medium text-indigo-700 hover:text-indigo-900">
                                    Open tabulation
                                </a>
                            </div>
                        </article>
                    @empty
                        <p class="px-6 py-8 text-sm text-gray-600">No contests match the selected filter.</p>
                    @endforelse
                </div>

                @if ($contests->hasPages())
                    <div class="border-t border-gray-200 px-6 py-4">{{ $contests->links() }}</div>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
