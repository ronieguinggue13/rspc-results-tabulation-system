<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Settings and audit trail</h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            @if (session('status'))
                <div class="rounded-md bg-green-50 p-4 text-sm text-green-800" role="status">
                    {{ session('status') }}
                </div>
            @endif

            @if ($errors->any())
                <div class="rounded-md bg-red-50 p-4 text-sm text-red-800">
                    <ul class="list-disc pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('admin.settings.placement-points') }}"
                  class="rounded-lg bg-white p-6 shadow-sm">
                @csrf
                <h3 class="font-semibold text-gray-900">Overall standings placement points</h3>
                <p class="mt-1 text-sm text-gray-600">Default values are 10 for first, 7 for second, and 5 for third.</p>
                <div class="mt-4 grid gap-4 sm:grid-cols-3">
                    <label class="text-sm text-gray-700">
                        1st place
                        <input type="number" name="first" value="{{ old('first', $points[1] ?? 10) }}"
                               min="0" step="0.01" required class="mt-1 block w-full rounded-md border-gray-300">
                    </label>
                    <label class="text-sm text-gray-700">
                        2nd place
                        <input type="number" name="second" value="{{ old('second', $points[2] ?? 7) }}"
                               min="0" step="0.01" required class="mt-1 block w-full rounded-md border-gray-300">
                    </label>
                    <label class="text-sm text-gray-700">
                        3rd place
                        <input type="number" name="third" value="{{ old('third', $points[3] ?? 5) }}"
                               min="0" step="0.01" required class="mt-1 block w-full rounded-md border-gray-300">
                    </label>
                </div>
                <button type="submit" class="mt-4 rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white">
                    Save placement points
                </button>
            </form>

            <section class="overflow-hidden rounded-lg bg-white shadow-sm">
                <div class="border-b border-gray-200 px-6 py-4">
                    <h3 class="font-semibold text-gray-900">Audit log</h3>
                </div>
                <div class="divide-y divide-gray-200">
                    @forelse ($logs as $log)
                        <article class="px-6 py-4">
                            <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                                <p class="font-medium text-gray-900">{{ str_replace('_', ' ', ucfirst($log->action)) }}</p>
                                <time class="text-xs text-gray-500">{{ $log->created_at->toDateTimeString() }}</time>
                            </div>
                            <p class="mt-1 text-sm text-gray-600">
                                {{ $log->model }} · ID {{ $log->model_id }}
                                @if ($log->user)
                                    · {{ $log->user->name }}
                                @endif
                                @if ($log->ip)
                                    · IP {{ $log->ip }}
                                @endif
                            </p>
                        </article>
                    @empty
                        <p class="px-6 py-8 text-sm text-gray-600">No audit entries are recorded.</p>
                    @endforelse
                </div>
                @if ($logs->hasPages())
                    <div class="border-t border-gray-200 px-6 py-4">{{ $logs->links() }}</div>
                @endif
            </section>
        </div>
    </div>
</x-app-layout>
