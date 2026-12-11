<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Validator Confirmation</h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            @if (session('status'))
                <div class="rounded-md bg-green-50 p-4 text-sm text-green-800">{{ session('status') }}</div>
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

            <section class="overflow-hidden rounded-lg bg-white shadow-sm">
                <div class="border-b border-gray-200 px-6 py-4">
                    <h3 class="text-lg font-semibold text-gray-900">Confirm Results and Lock</h3>
                    <p class="mt-1 text-sm text-gray-600">
                        Confirmation recomputes the contest and adds individual/group results to the overall standings before locking.
                    </p>
                </div>
                <div class="divide-y divide-gray-200">
                    @forelse ($contests as $contest)
                        <article class="flex flex-col gap-3 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <p class="font-medium text-gray-900">
                                    {{ $contest->category->name }}
                                    @if ($contest->category->type === 'individual')
                                        <span class="ml-2 rounded-full bg-blue-100 px-2 py-1 text-xs font-semibold text-blue-800">3 Phases</span>
                                    @elseif ($contest->category->type === 'group')
                                        <span class="ml-2 rounded-full bg-amber-100 px-2 py-1 text-xs font-semibold text-amber-800">1 Phase</span>
                                    @else
                                        <span class="ml-2 rounded-full bg-violet-100 px-2 py-1 text-xs font-semibold text-violet-800">School Paper · 1 Phase</span>
                                    @endif
                                </p>
                                <p class="mt-1 text-sm text-gray-600">
                                    {{ $contest->level }} / {{ $contest->language }} · {{ $contest->contestants_count }} entries
                                    · {{ ucfirst($contest->status) }}
                                </p>
                                @if ($contest->validator_confirmed_at)
                                    <p class="mt-1 text-xs text-green-700">
                                        Confirmed {{ $contest->validator_confirmed_at->toDayDateTimeString() }}
                                    </p>
                                @endif
                            </div>
                            @if (! in_array($contest->status, ['locked', 'published'], true))
                                <form method="POST" action="{{ route('validator.confirm', $contest) }}">
                                    @csrf
                                    <button type="submit"
                                            onclick="return confirm('Confirm these results, compute standings, and lock the contest?')"
                                            class="rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white">
                                        Confirm & Lock
                                    </button>
                                </form>
                            @endif
                        </article>
                    @empty
                        <p class="px-6 py-8 text-sm text-gray-600">No contests are configured.</p>
                    @endforelse
                </div>
            </section>

            @if ($individualContests->isNotEmpty())
                <section class="rounded-lg bg-white p-6 shadow-sm">
                    <h3 class="text-lg font-semibold text-gray-900">Print Phase 2 Blind Codes</h3>
                    <p class="mt-1 text-sm text-gray-600">
                        Available after validator confirmation.
                    </p>
                    <div class="mt-4 grid gap-3 sm:grid-cols-2">
                        @foreach ($individualContests as $contest)
                            <article class="rounded-md border border-gray-200 p-4">
                                <p class="font-medium text-gray-900">{{ $contest->category->name }}</p>
                                <p class="text-sm text-gray-600">{{ $contest->level }} / {{ $contest->language }}</p>
                                @if ($contest->validator_confirmed_at)
                                    <a href="{{ route('validator.phase-two-codes', $contest) }}"
                                       target="_blank"
                                       class="mt-3 inline-block rounded-md border border-indigo-700 px-3 py-2 text-sm font-medium text-indigo-700">
                                        Print Phase 2 Codes
                                    </a>
                                @else
                                    <p class="mt-3 text-xs text-amber-700">Requires validator confirmation.</p>
                                @endif
                            </article>
                        @endforeach
                    </div>
                </section>
            @endif
        </div>
    </div>
</x-app-layout>
