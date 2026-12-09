<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Contest registrations</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            @if (session('status'))
                <div class="mb-4 rounded-md bg-green-50 p-4 text-sm text-green-800" role="status">
                    {{ session('status') }}
                </div>
            @endif

            <div class="overflow-hidden rounded-lg bg-white shadow-sm">
                <div class="border-b border-gray-200 px-6 py-4">
                    <h3 class="text-lg font-semibold text-gray-900">Select a contest</h3>
                </div>

                <div class="divide-y divide-gray-200">
                    @forelse ($contests as $contest)
                        <article class="flex flex-col gap-3 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <h4 class="font-medium text-gray-900">{{ $contest->category->name }}</h4>
                                <p class="text-sm text-gray-600">
                                    {{ $contest->level }} / {{ $contest->language }} · {{ $contest->contestants_count }} entries
                                </p>
                            </div>
                            <div class="flex gap-4">
                                <a class="text-sm font-medium text-indigo-700 hover:text-indigo-900"
                                   href="{{ route('admin.registrations.show', $contest) }}">
                                    View entries
                                </a>
                                <a class="text-sm font-medium text-indigo-700 hover:text-indigo-900"
                                   href="{{ route('admin.registrations.create', $contest) }}">
                                    Register entry
                                </a>
                            </div>
                        </article>
                    @empty
                        <p class="px-6 py-8 text-sm text-gray-600">No contests are configured.</p>
                    @endforelse
                </div>

                @if ($contests->hasPages())
                    <div class="border-t border-gray-200 px-6 py-4">{{ $contests->links() }}</div>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
