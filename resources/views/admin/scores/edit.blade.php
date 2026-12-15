<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Admin Score Entry · {{ $contest->category->name }}
        </h2>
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

            <form method="GET" action="{{ route('admin.scores.edit', $contest) }}"
                  class="rounded-lg bg-white p-6 shadow-sm">
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="text-sm text-gray-700">
                        Judge
                        <select name="judge_id" required class="mt-1 block w-full rounded-md border-gray-300">
                            <option value="">Select judge</option>
                            @foreach ($judges as $judge)
                                <option value="{{ $judge->id }}" @selected(($selectedJudge?->id ?? old('judge_id')) == $judge->id)>
                                    {{ $judge->name }}
                                </option>
                            @endforeach
                        </select>
                    </label>
                    @if ($contest->category->type === 'individual')
                        <label class="text-sm text-gray-700">
                            Phase
                            <select name="phase" required class="mt-1 block w-full rounded-md border-gray-300">
                                @foreach ($phases as $phaseOption)
                                    <option value="{{ $phaseOption['phase'] }}"
                                            @selected($phase == $phaseOption['phase'])>
                                        Phase {{ $phaseOption['phase'] }}@if ($contest->isPhaseVerified($phaseOption['phase'])) (verified; retract to edit)@elseif (! $phaseOption['available']) (previous phase must be verified)@endif
                                    </option>
                                @endforeach
                            </select>
                        </label>
                    @else
                        <p class="self-end rounded-md bg-amber-50 p-3 text-sm text-amber-800">
                            This is a 1-phase group or school-paper contest.
                        </p>
                    @endif
                </div>
                <button type="submit" class="mt-4 rounded-md border border-indigo-700 px-4 py-2 text-sm font-medium text-indigo-700">
                    Load encoded scores
                </button>
            </form>

            @if ($selectedJudge)
                <section class="rounded-lg bg-white p-4 shadow-sm">
                    <p class="font-medium text-gray-900">
                        {{ $selectedJudge->name }}
                        @if ($contest->category->type === 'individual')
                            · Phase {{ $phase }}
                        @endif
                        @if ($scoreSheet)
                            <span class="ml-2 rounded-full bg-gray-100 px-2 py-1 text-xs text-gray-700">
                                {{ ucfirst($scoreSheet->status) }} score sheet
                            </span>
                        @endif
                    </p>
                    @unless ($canEditScores)
                        <p class="mt-2 text-sm text-amber-800">
                            @if (in_array($contest->status, ['locked', 'published'], true))
                                This contest is locked. Scores are view-only.
                            @elseif ($contest->isPhaseVerified($phase))
                                This phase is verified. Retract its validation before editing scores.
                            @else
                                This phase is not open for encoding yet. Verify the previous phase first.
                            @endif
                        </p>
                    @endunless
                </section>

                <div data-code-filter>
                <label class="mb-4 block text-sm font-medium text-gray-700">
                    Filter by blind / number code
                    <input type="search" data-code-search class="mt-1 block rounded-md border-gray-300 text-sm">
                </label>
                <form method="POST" action="{{ route('admin.scores.update', $contest) }}"
                      class="space-y-6 rounded-lg bg-white p-6 shadow-sm">
                    @csrf
                    <input type="hidden" name="judge_id" value="{{ $selectedJudge->id }}">
                    @if ($phase !== null)
                        <input type="hidden" name="phase" value="{{ $phase }}">
                    @endif
                @foreach ($contestants as $contestant)
                    @php
                        $blindCode = $phase !== null
                            ? ($contestant->phaseCodes->firstWhere('phase', $phase)?->code ?? $contestant->pen_name)
                            : $contestant->pen_name;
                    @endphp
                    <section class="rounded-md border border-gray-200 p-4" data-contestant-row data-code-row="{{ $blindCode }}">
                        <h3 class="font-semibold text-gray-900">{{ $blindCode }}</h3>
                        <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            @foreach ($criteria as $criterion)
                                <label class="text-sm text-gray-700">
                                    {{ $criterion->name }} (Max {{ rtrim(rtrim(number_format((float) $criterion->max_points, 2, '.', ''), '0'), '.') }})
                                    @php
                                        $scoreKey = $contestant->id.'-'.$criterion->id;
                                        $encodedScore = $scoreRows->get($scoreKey);
                                    @endphp
                                    @if ($encodedScore)
                                        <span class="block text-xs text-gray-500">
                                            Currently encoded: {{ number_format((float) $encodedScore->raw_score, 2) }}
                                        </span>
                                    @endif
                                    <input type="number"
                                           name="scores[{{ $contestant->id }}][{{ $criterion->id }}]"
                                           value="{{ old("scores.{$contestant->id}.{$criterion->id}", $encodedScore?->raw_score) }}"
                                           min="0" max="{{ $criterion->max_points }}" step="0.01"
                                           data-criterion-input
                                           @disabled(! $canEditScores)
                                           class="mt-1 block w-full rounded-md border-gray-300">
                                </label>
                            @endforeach
                        </div>
                        <p class="mt-3 text-right text-sm font-medium text-gray-700">
                            Total score: <span data-score-total>0.00</span>
                        </p>
                    </section>
                @endforeach

                    @if ($canEditScores)
                        <div class="flex flex-wrap gap-3">
                            <button type="submit" name="action" value="draft"
                                    class="rounded-md border border-indigo-700 px-4 py-2 text-sm font-medium text-indigo-700">
                                Save draft
                            </button>
                            <button type="submit" name="action" value="submit"
                                    class="rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white">
                                Submit score sheet
                            </button>
                        </div>
                    @endif
                </form>
                </div>
            @else
                <p class="rounded-lg bg-white p-6 text-sm text-gray-600 shadow-sm">
                    Select a judge{{ $contest->category->type === 'individual' ? ' and phase' : '' }} to view or encode scores.
                </p>
            @endif
        </div>
    </div>
</x-app-layout>
