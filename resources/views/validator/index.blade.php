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

            <form method="GET" action="{{ route('validator.index') }}" class="flex flex-wrap items-end gap-3 rounded-lg bg-white p-4 shadow-sm">
                <x-contest-filters :levels="$levels" :media="$media" :level="$level" :medium="$medium" :code="$code" />
                <label class="text-sm text-gray-700">Result status
                    <select name="result_status" class="mt-1 block rounded-md border-gray-300 text-sm">
                        <option value="">All statuses</option>
                        <option value="awaiting" @selected($resultStatus === 'awaiting')>Awaiting verification</option>
                        <option value="tie_breaker" @selected($resultStatus === 'tie_breaker')>Awaiting tie-breaker</option>
                        <option value="locked" @selected($resultStatus === 'locked')>Locked / print view not opened</option>
                        <option value="print_opened" @selected($resultStatus === 'print_opened')>Confirmed results print view opened</option>
                    </select>
                </label>
                <button class="rounded-md border border-gray-300 px-4 py-2 text-sm">Filter</button>
                <a href="{{ route('validator.index') }}" class="px-2 py-2 text-sm text-indigo-700">Clear</a>
            </form>

            <section class="rounded-lg bg-white p-4 shadow-sm">
                <h3 class="font-semibold">Print multiple categories</h3>
                <p class="mt-1 text-sm text-gray-600">Includes every level and medium in the selected categories, regardless of the filters above. Categories you judged or encoded are unavailable.</p>
                <div class="mt-3 grid gap-4 md:grid-cols-2">
                    <form method="GET" action="{{ route('validator.categories.results') }}" target="_blank">
                        <label class="block text-sm">Categories for confirmed results
                            <select name="category_ids[]" multiple required size="6" class="mt-1 block w-full rounded-md border-gray-300 text-sm">
                                @foreach ($printCategories as $category)<option value="{{ $category->id }}">{{ $category->name }} ({{ str_replace('_', ' ', $category->type) }})</option>@endforeach
                            </select>
                        </label>
                        <button class="mt-2 rounded-md border border-indigo-700 px-3 py-2 text-sm text-indigo-700">Print selected confirmed results</button>
                    </form>
                    <form method="GET" action="{{ route('validator.categories.phase-comparison') }}" target="_blank">
                        <label class="block text-sm">Individual categories for comparative phase results
                            <select name="category_ids[]" multiple required size="6" class="mt-1 block w-full rounded-md border-gray-300 text-sm">
                                @foreach ($printCategories->where('type', 'individual') as $category)<option value="{{ $category->id }}">{{ $category->name }}</option>@endforeach
                            </select>
                        </label>
                        <button class="mt-2 rounded-md border border-indigo-700 px-3 py-2 text-sm text-indigo-700">Print selected phase comparisons</button>
                    </form>
                </div>
                <p class="mt-2 text-xs text-gray-600">Hold Ctrl (or Command on Mac) to select multiple categories. Only confirmed final results and verified phase scores are printed.</p>
            </section>

            <section class="overflow-hidden rounded-lg bg-white shadow-sm" x-data="{ contestType: '' }">
                <div class="border-b border-gray-200 px-6 py-4">
                    <h3 class="text-lg font-semibold text-gray-900">Confirm Results and Lock</h3>
                    <p class="mt-1 text-sm text-gray-600">
                        Confirmation recomputes the contest and adds individual/group results to the overall standings before locking.
                    </p>
                    <p class="mt-1 text-xs text-gray-500">Print status records when the confirmed-results print view is opened, not whether printing was completed.</p>
                    <x-contest-type-filter x-model="contestType" />
                </div>
                <div class="divide-y divide-gray-200">
                    @forelse ($contests as $contest)
                        @php
                            $resultsVerified = $contest->category->type !== 'individual'
                                || collect($contest->individualPhases())
                                    ->every(fn (int $phase): bool => $contest->isPhaseVerified($phase));
                            $encodedInCategory = $encodedCategoryIds->contains($contest->category_id);
                        @endphp
                        <article data-contest-type="{{ $contest->category->type }}" x-show="!contestType || contestType === $el.dataset.contestType"
                                 class="flex flex-col gap-3 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <p class="font-medium text-gray-900">
                                    {{ $contest->category->name }}
                                    @if ($contest->category->type === 'individual')
                                        <span class="ml-2 rounded-full bg-blue-100 px-2 py-1 text-xs font-semibold text-blue-800">
                                            {{ count($contest->individualPhases()) }} Phase{{ count($contest->individualPhases()) === 1 ? '' : 's' }}
                                        </span>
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
                                @if ($contest->pending_ties_count)
                                    <p class="mt-1 text-xs font-semibold text-amber-700">Awaiting tie-breaker · {{ $contest->pending_ties_count }} entries</p>
                                @elseif (in_array($contest->status, ['locked', 'published'], true))
                                    <p class="mt-1 text-xs text-gray-600">
                                        @if ($contest->validator_confirmed_at && $contest->confirmed_results_printed_at)
                                            Confirmed results print view opened · {{ $contest->confirmed_results_printed_at->toDayDateTimeString() }}
                                        @else
                                            Confirmed results print view not opened
                                        @endif
                                    </p>
                                @else
                                    <p class="mt-1 text-xs text-gray-600">Awaiting verification</p>
                                @endif
                                @if ($contest->category->type === 'group' && ! $encodedInCategory && ! in_array($contest->status, ['locked', 'published'], true))
                                    <a href="{{ route('validator.group.preview', $contest) }}"
                                       class="mt-2 inline-block rounded-md border border-gray-400 px-3 py-2 text-xs font-medium text-gray-700">
                                        Preview Group Scores
                                    </a>
                                @endif
                                <details class="mt-2">
                                    <summary class="cursor-pointer text-sm font-medium text-indigo-700">View judge-sheet progress charts</summary>
                                    <div class="mt-3">
                                        <x-judge-sheet-progress :progress="$sheetProgress[$contest->id]" />
                                    </div>
                                </details>
                                @if ($contest->validator_confirmed_at)
                                    <p class="mt-1 text-xs text-green-700">
                                        Confirmed by {{ $contest->validator?->name ?? 'Unknown validator' }} · {{ $contest->validator_confirmed_at->toDayDateTimeString() }}
                                    </p>
                                    @if (in_array($contest->status, ['locked', 'published'], true) && ! $encodedInCategory)
                                        <a href="{{ route('validator.results', $contest) }}" target="_blank" rel="noopener"
                                           class="mt-2 inline-block rounded-md border border-indigo-700 px-3 py-2 text-xs font-medium text-indigo-700">Print confirmed results</a>
                                    @endif
                                @endif
                                @if (! $encodedInCategory && ! in_array($contest->status, ['locked', 'published'], true))
                                    <a href="{{ route('validator.ranking.print', $contest) }}" target="_blank" rel="noopener"
                                       class="mt-2 inline-block rounded-md border border-indigo-700 px-3 py-2 text-xs font-medium text-indigo-700">Print preliminary final ranking</a>
                                @endif
                                @if (in_array($contest->category->type, ['individual', 'group'], true) && ! $encodedInCategory && ! in_array($contest->status, ['locked', 'published'], true))
                                    <a href="{{ route('validator.ties', $contest) }}"
                                       class="mt-2 inline-block rounded-md border border-amber-700 px-3 py-2 text-xs font-medium text-amber-700">
                                        @if ($contest->pending_ties_count) Resolve rank-sum ties ({{ $contest->pending_ties_count }} entries) @else View tie decisions @endif
                                    </a>
                                @endif
                                @if ($contest->category->type === 'individual')
                                    <div class="mt-4 flex flex-wrap gap-2">
                                        @if ($encodedInCategory)
                                            <span class="rounded-md bg-amber-100 px-3 py-2 text-xs font-medium text-amber-800">
                                                You cannot verify results in a category where you are assigned as a judge or entered scores.
                                            </span>
                                        @else
                                            <a href="{{ route('validator.phase.compare', $contest) }}"
                                               class="rounded-md border border-gray-400 px-3 py-2 text-xs font-medium text-gray-700">
                                                Compare phase results
                                            </a>
                                        @endif
                                        @foreach ($contest->individualPhases() as $phase)
                                            @php($verification = $contest->phaseVerifications->firstWhere('phase', $phase))
                                            @if ($verification)
                                                <span class="rounded-md bg-green-100 px-3 py-2 text-xs font-medium text-green-800">
                                                    Phase {{ $phase }} verified by {{ $verification->verifier?->name ?? 'Unknown validator' }}
                                                    · {{ $verification->verified_at->toDayDateTimeString() }}
                                                </span>
                                                @if (! $encodedInCategory)
                                                    <a href="{{ route('validator.phase.results', [$contest, $phase]) }}" target="_blank" rel="noopener"
                                                       class="rounded-md border border-indigo-700 px-3 py-2 text-xs font-medium text-indigo-700">
                                                        Print Phase {{ $phase }} results
                                                    </a>
                                                @endif
                                                @if (! $encodedInCategory && ! in_array($contest->status, ['locked', 'published'], true))
                                                    <details class="basis-full">
                                                        <summary class="w-fit cursor-pointer text-xs font-medium text-red-700">
                                                            Retract Phase {{ $phase }} validation
                                                        </summary>
                                                        <form method="POST"
                                                              action="{{ route('validator.phase.retract', [$contest, $phase]) }}"
                                                              class="mt-2 flex flex-col gap-2 sm:max-w-lg">
                                                            @csrf
                                                            <label class="text-xs text-gray-700">
                                                                Reason (required)
                                                                <textarea name="reason" required maxlength="1000" rows="2"
                                                                          class="mt-1 block w-full rounded-md border-gray-300 text-sm"></textarea>
                                                            </label>
                                                            <button type="submit"
                                                                    onclick="return confirm('Retract validation for Phase {{ $phase }}? Later phase validations will remain in place.')"
                                                                    class="w-fit rounded-md border border-red-700 px-3 py-2 text-xs font-medium text-red-700">
                                                                Retract validation
                                                            </button>
                                                        </form>
                                                    </details>
                                                @endif
                                            @elseif (! $encodedInCategory && $contest->canVerifyPhase($phase))
                                                <a href="{{ route('validator.phase.preview', [$contest, $phase]) }}"
                                                   class="rounded-md border border-gray-400 px-3 py-2 text-xs font-medium text-gray-700">
                                                    Preview Phase {{ $phase }} Scores
                                                </a>
                                                <form method="POST" action="{{ route('validator.phase.verify', [$contest, $phase]) }}">
                                                    @csrf
                                                    <button type="submit"
                                                            onclick="return confirm('Recompute and verify results after Phase {{ $phase }}?')"
                                                            class="rounded-md border border-indigo-700 px-3 py-2 text-xs font-medium text-indigo-700">
                                                        Verify Results After Phase {{ $phase }}
                                                    </button>
                                                </form>
                                            @elseif (! $encodedInCategory)
                                                <span class="rounded-md bg-gray-100 px-3 py-2 text-xs text-gray-600">
                                                    Waiting for Phase {{ $phase - 1 }} verification
                                                </span>
                                            @endif
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                            @if (! in_array($contest->status, ['locked', 'published'], true) && ! $encodedInCategory)
                                @if ($resultsVerified)
                                    <form method="POST" action="{{ route('validator.confirm', $contest) }}">
                                        @csrf
                                        <button type="submit"
                                                onclick="return confirm('Confirm these results, compute standings, and lock the contest?')"
                                                class="rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white">
                                            {{ $contest->category->type === 'school_paper' ? 'Verify Results and Lock' : 'Confirm & Lock' }}
                                        </button>
                                    </form>
                                @else
                                    <span class="text-sm text-amber-700">Verify all phases before locking.</span>
                                @endif
                            @elseif (in_array($contest->status, ['locked', 'published'], true) && ! $encodedInCategory)
                                <div class="w-full space-y-3 sm:max-w-sm">
                                @if ($contest->status === 'locked' && $contest->validator_confirmed_at)
                                    <form method="POST" action="{{ route('validator.publish', $contest) }}">
                                        @csrf
                                        <input type="hidden" name="confirmed" value="1">
                                        <button type="submit"
                                                onclick="return confirm('Publish these confirmed results to the presenter? Public access remains closed.')"
                                                class="rounded-md bg-green-700 px-4 py-2 text-sm font-medium text-white">
                                            Publish to winners presenter
                                        </button>
                                    </form>
                                @endif
                                <details>
                                    <summary class="cursor-pointer rounded-md border border-red-700 px-4 py-2 text-sm font-medium text-red-700">
                                        {{ $contest->status === 'published' ? 'Unpublish contest' : 'Unlock contest' }}
                                    </summary>
                                    <form method="POST" action="{{ route('validator.unlock', $contest) }}" class="mt-2 space-y-2">
                                        @csrf
                                        <label class="block text-sm text-gray-700">
                                            Reason (required)
                                            <textarea name="reason" required maxlength="1000" rows="2" class="mt-1 block w-full rounded-md border-gray-300 text-sm"></textarea>
                                        </label>
                                        @if ($contest->status === 'published')
                                            <p class="text-xs text-gray-600">This removes publication and returns the contest to locked status. Unlock it again to reopen editing.</p>
                                        @elseif ($contest->category->type === 'individual')
                                            <p class="text-xs text-gray-600">Verified phases remain closed; retract a phase validation to reopen its scores.</p>
                                        @endif
                                        <button type="submit"
                                                onclick="return confirm('{{ $contest->status === 'published' ? 'Unpublish this contest?' : 'Unlock this contest for editing?' }}')"
                                                class="rounded-md border border-red-700 px-4 py-2 text-sm font-medium text-red-700">
                                            {{ $contest->status === 'published' ? 'Unpublish contest' : 'Unlock contest' }}
                                        </button>
                                    </form>
                                </details>
                                </div>
                            @endif
                        </article>
                    @empty
                        <p class="px-6 py-8 text-sm text-gray-600">No contests are configured.</p>
                    @endforelse
                </div>
            </section>

            @if ($contests->isNotEmpty())
                <section class="rounded-lg bg-white p-6 shadow-sm">
                    <h3 class="text-lg font-semibold text-gray-900">Print Blind Codes by Contest</h3>
                    <p class="mt-1 text-sm text-gray-600">
                        Choose a contest and phase. Individual codes are available for each configured phase without prior validation; Mobile Journalism uses Phase 1 only. Group and school-paper contests use Phase 1. Codes are sorted by division. Stickers print two copies of each code on A4 sheets.
                    </p>
                    <div class="mt-4 grid gap-3 sm:grid-cols-2">
                        @foreach ($contests as $contest)
                            <article class="rounded-md border border-gray-200 p-4">
                                <p class="font-medium text-gray-900">{{ $contest->category->name }}</p>
                                <p class="text-sm text-gray-600">{{ $contest->level }} / {{ $contest->language }}</p>
                                <form method="GET" action="{{ route('validator.blind-codes') }}"
                                      target="_blank" class="mt-3 flex flex-wrap items-end gap-3">
                                    <input type="hidden" name="contest_id" value="{{ $contest->id }}">
                                    <label class="text-sm text-gray-700">
                                        Phase
                                        <select name="phase" required class="mt-1 block rounded-md border-gray-300">
                                            @foreach ($contest->category->type === 'individual' ? $contest->individualPhases() : [1] as $phase)
                                                <option value="{{ $phase }}">Phase {{ $phase }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <button type="submit"
                                            class="rounded-md border border-indigo-700 px-3 py-2 text-sm font-medium text-indigo-700">
                                        Print blind codes
                                    </button>
                                    <button type="submit" formaction="{{ route('validator.blind-code-stickers') }}" class="rounded-md bg-indigo-700 px-3 py-2 text-sm font-medium text-white hover:bg-indigo-800">
                                        Print blind-code stickers
                                    </button>
                                </form>
                            </article>
                        @endforeach
                    </div>
                </section>
            @endif
        </div>
    </div>
</x-app-layout>
