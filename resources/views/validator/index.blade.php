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
                <div class="flex flex-col gap-3 border-b border-gray-200 px-6 py-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h3 class="text-lg font-semibold text-gray-900">Confirm Results and Lock</h3>
                        <p class="mt-1 text-sm text-gray-600">
                            Confirmation recomputes the contest and adds individual/group results to the overall standings before locking.
                        </p>
                    </div>
                    <form method="GET" action="{{ route('validator.index') }}" class="flex items-end gap-2">
                        <label for="validator-group-filter" class="text-sm font-medium text-gray-700">
                            Contest group
                            <select id="validator-group-filter" name="group" class="mt-1 block rounded-md border-gray-300 shadow-sm">
                                <option value="all" @selected($groupFilter === 'all')>All contest groups</option>
                                @foreach (\App\Models\ContestCategory::majorContestGroups() as $groupType => $groupTitle)
                                    <option value="{{ $groupType }}" @selected($groupFilter === $groupType)>{{ $groupTitle }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label for="validator-contest-filter" class="text-sm font-medium text-gray-700">
                            Contest
                            <select id="validator-contest-filter" name="contest_id" class="mt-1 block min-w-64 rounded-md border-gray-300 shadow-sm">
                                <option value="">All contests in this group</option>
                                @foreach (\App\Models\ContestCategory::majorContestGroups() as $groupType => $groupTitle)
                                    @php($groupOptions = $contestOptions->filter(fn ($contest) => $contest->category->type === $groupType))
                                    @if ($groupOptions->isNotEmpty())
                                        <optgroup label="{{ $groupTitle }}">
                                            @foreach ($groupOptions as $contestOption)
                                                <option value="{{ $contestOption->id }}" @selected($selectedContestId === $contestOption->id)>
                                                    {{ $contestOption->category->name }} · {{ $contestOption->level }} / {{ $contestOption->language }}
                                                </option>
                                            @endforeach
                                        </optgroup>
                                    @endif
                                @endforeach
                            </select>
                        </label>
                        <button type="submit" class="rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white">Filter</button>
                    </form>
                </div>
                <div class="divide-y divide-gray-200">
                    @foreach (\App\Models\ContestCategory::majorContestGroups() as $groupType => $groupTitle)
                        @php($groupContests = $contests->filter(fn ($contest) => $contest->category->type === $groupType))
                        @if ($groupContests->isNotEmpty())
                            <section>
                                <h4 class="bg-gray-50 px-6 py-3 text-sm font-semibold text-gray-700">{{ $groupTitle }}</h4>
                                <div class="divide-y divide-gray-200">
                                    @foreach ($groupContests as $contest)
                                        @php
                                            $allPhasesVerified = $contest->category->type !== 'individual'
                                                || collect([1, 2, 3])->every(fn ($phase) => $contest->isPhaseVerified($phase));
                                        @endphp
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
                                                @if ($contest->category->type === 'individual')
                                                    <div class="mt-4 flex flex-wrap gap-2">
                                                        @foreach ([1, 2, 3] as $phase)
                                                            @if ($contest->isPhaseVerified($phase))
                                                                <span class="rounded-md bg-green-100 px-3 py-2 text-xs font-medium text-green-800">Phase {{ $phase }} verified</span>
                                                            @elseif ($contest->canScorePhase($phase))
                                                                <form method="POST" action="{{ route('validator.phase.verify', [$contest, $phase]) }}">
                                                                    @csrf
                                                                    <button type="submit"
                                                                            onclick="return confirm('Recompute and verify Phase {{ $phase }} results? Scores for this phase will be locked.')"
                                                                            class="rounded-md border border-indigo-700 px-3 py-2 text-xs font-medium text-indigo-700">
                                                                        Verify Phase {{ $phase }} Results
                                                                    </button>
                                                                </form>
                                                            @else
                                                                <span class="rounded-md bg-gray-100 px-3 py-2 text-xs text-gray-600">
                                                                    Phase {{ $phase }} · verify Phase {{ $phase - 1 }} first
                                                                </span>
                                                            @endif
                                                        @endforeach
                                                    </div>
                                                @endif
                                            </div>
                                            @if (! in_array($contest->status, ['locked', 'published'], true))
                                                @if ($allPhasesVerified)
                                                    <form method="POST" action="{{ route('validator.confirm', $contest) }}">
                                                        @csrf
                                                        <button type="submit"
                                                                onclick="return confirm('Confirm these results, compute standings, and lock the contest?')"
                                                                class="rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white">
                                                            Confirm & Lock
                                                        </button>
                                                    </form>
                                                @else
                                                    <span class="text-sm text-amber-700">Verify all phases before locking.</span>
                                                @endif
                                            @endif
                                        </article>
                                    @endforeach
                                </div>
                            </section>
                        @endif
                    @endforeach
                    @if ($contests->isEmpty())
                        <p class="px-6 py-8 text-sm text-gray-600">No contests are configured.</p>
                    @endif
                </div>
            </section>

            @if ($individualContests->isNotEmpty())
                <section class="rounded-lg bg-white p-6 shadow-sm">
                    <h3 class="text-lg font-semibold text-gray-900">Print Blind Codes by Contest</h3>
                    <p class="mt-1 text-sm text-gray-600">
                        Choose a contest and phase. Later-phase codes are available only after the previous phase results are verified.
                    </p>
                    <div class="mt-4 grid gap-3 sm:grid-cols-2">
                        @foreach ($individualContests as $contest)
                            <article class="rounded-md border border-gray-200 p-4">
                                <p class="font-medium text-gray-900">{{ $contest->category->name }}</p>
                                <p class="text-sm text-gray-600">{{ $contest->level }} / {{ $contest->language }}</p>
                                <form method="GET" action="{{ route('validator.blind-codes') }}"
                                      target="_blank" class="mt-3 flex flex-wrap items-end gap-3">
                                    <input type="hidden" name="contest_id" value="{{ $contest->id }}">
                                    <label class="text-sm text-gray-700">
                                        Phase
                                        <select name="phase" required class="mt-1 block rounded-md border-gray-300">
                                            @foreach ([1, 2, 3] as $phase)
                                                <option value="{{ $phase }}"
                                                        @disabled(! $contest->canPrintPhaseCodes($phase))>
                                                    Phase {{ $phase }}@if (! $contest->canPrintPhaseCodes($phase)) (verify Phase {{ $phase - 1 }} first)@endif
                                                </option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <button type="submit"
                                            class="rounded-md border border-indigo-700 px-3 py-2 text-sm font-medium text-indigo-700">
                                        Print blind codes
                                    </button>
                                </form>
                            </article>
                        @endforeach
                    </div>
                </section>
            @endif
        </div>
    </div>
    <script>
        const validatorGroupFilter = document.getElementById('validator-group-filter');
        if (validatorGroupFilter) {
            validatorGroupFilter.addEventListener('change', () => {
                document.getElementById('validator-contest-filter').value = '';
            });
        }
    </script>
</x-app-layout>
