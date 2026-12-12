<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Tabulation</h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="overflow-hidden rounded-lg bg-white shadow-sm">
                <div class="divide-y divide-gray-200">
                    @php($contestCollection = $contests->getCollection())
                    @foreach (\App\Models\ContestCategory::majorContestGroups() as $groupType => $groupTitle)
                        @php($groupContests = $contestCollection->filter(fn ($contest) => $contest->category->type === $groupType))
                        @if ($groupContests->isNotEmpty())
                            <section>
                                <h3 class="bg-gray-50 px-6 py-3 text-sm font-semibold text-gray-700">{{ $groupTitle }}</h3>
                                <div class="divide-y divide-gray-200">
                                    @foreach ($groupContests as $contest)
                                        <article class="flex flex-col gap-3 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
                                            <div>
                                                <h4 class="font-medium text-gray-900">{{ $contest->category->name }}</h4>
                                                <p class="text-sm text-gray-600">
                                                    {{ $contest->level }} / {{ $contest->language }}
                                                    · {{ $contest->contestants_count }} entries
                                                </p>
                                            </div>
                                            <div class="flex gap-4">
                                                <a href="{{ route('admin.scores.edit', $contest) }}"
                                                   class="text-sm font-medium text-indigo-700 hover:text-indigo-900">Input scores</a>
                                                <a href="{{ route('admin.tabulation.show', $contest) }}"
                                                   class="text-sm font-medium text-indigo-700 hover:text-indigo-900">Open tabulation</a>
                                            </div>
                                        </article>
                                    @endforeach
                                </div>
                            </section>
                        @endif
                    @endforeach
                    @if ($contestCollection->isEmpty())
                        <p class="px-6 py-8 text-sm text-gray-600">No contests are configured.</p>
                    @endif
                </div>

                @if ($contests->hasPages())
                    <div class="border-t border-gray-200 px-6 py-4">{{ $contests->links() }}</div>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
