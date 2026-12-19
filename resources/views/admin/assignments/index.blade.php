<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Contest Assignments</h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8" x-data="{ contestType: '' }">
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

            <a href="{{ route('admin.assignments.by-event') }}"
               class="inline-block rounded-md border border-indigo-700 bg-white px-4 py-2 text-sm font-medium text-indigo-700">
                Assign judges by event
            </a>

            <section class="rounded-lg bg-white p-6 shadow-sm">
                <h3 class="font-semibold text-gray-900">Assign judges across the whole event</h3>
                <p class="mt-2 text-sm text-gray-600">
                    Adds judges to every category, level and medium, including all configured individual phases. Mobile Journalism uses Phase 1 only.
                    Validated phases and locked or published contests are skipped; existing assignments are retained.
                    New contests are assigned automatically. Skipped phases are not automatically assigned if later reopened.
                    Assigned judges cannot validate results in their assigned categories.
                </p>
                @if ($judges->isEmpty())
                    <p class="mt-3 text-sm text-gray-500">No judge accounts exist.</p>
                @else
                    <form method="POST" action="{{ route('admin.assignments.event-wide') }}" class="mt-4">
                        @csrf
                        <label class="block text-sm font-medium text-gray-700">
                            Judges
                            <select name="judges[]" multiple size="5" required
                                    class="mt-1 block w-full max-w-md rounded-md border-gray-300 text-sm shadow-sm">
                                @foreach ($judges as $judge)
                                    <option value="{{ $judge->id }}">{{ $judge->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <p class="mt-1 text-xs text-gray-500">Use Ctrl or Command to select multiple judges.</p>
                        <button type="submit" class="mt-4 rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white">
                            Assign across event
                        </button>
                    </form>
                @endif
                @if ($eventWideJudgeIds !== [])
                    <div class="mt-5 border-t border-gray-200 pt-4">
                        <h4 class="text-sm font-semibold text-gray-900">Automatic assignment to new contests</h4>
                        <p class="mt-1 text-xs text-gray-500">Stopping automatic assignment does not remove existing contest assignments.</p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            @foreach ($judges as $judge)
                                @if (in_array($judge->id, $eventWideJudgeIds))
                                    <form method="POST" action="{{ route('admin.assignments.event-wide.destroy', $judge) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="rounded-md border border-red-700 px-3 py-2 text-xs font-medium text-red-700">
                                            Stop automatic assignment · {{ $judge->name }}
                                        </button>
                                    </form>
                                @endif
                            @endforeach
                        </div>
                    </div>
                @endif
            </section>

            <div class="rounded-lg bg-white p-4 shadow-sm">
                <x-contest-type-filter x-model="contestType" />
            </div>
            @foreach ($contests as $contest)
                @php
                    $assignedJudgeIds = $contest->judges->mapWithKeys(
                        fn ($judge): array => [$judge->id.'-'.$judge->pivot->phase => true]
                    );
                    $assignedRegistrarIds = $contest->registrars->pluck('id')->all();
                @endphp
                <section data-contest-type="{{ $contest->category->type }}" x-show="!contestType || contestType === $el.dataset.contestType"
                         class="space-y-4">
                @role('super_admin')
                    <a href="{{ route('scanned-score-sheets.index', $contest) }}"
                       class="inline-block rounded-md border border-indigo-700 bg-white px-4 py-2 text-sm font-medium text-indigo-700">
                        Upload scanned score sheet
                    </a>
                @endrole
                <form method="POST" action="{{ route('admin.assignments.update', $contest) }}"
                      class="rounded-lg bg-white p-6 shadow-sm">
                    @csrf
                    <div class="mb-4">
                        <h3 class="font-semibold text-gray-900">
                            {{ $contest->category->name }}
                            @if ($contest->category->type === 'school_paper')
                                <span class="ml-2 rounded-full bg-violet-100 px-2 py-1 text-xs font-semibold text-violet-800">
                                    School Paper · 1 Phase
                                </span>
                            @elseif ($contest->category->type === 'individual' && count($contest->individualPhases()) > 1)
                                <span class="ml-2 rounded-full bg-blue-100 px-2 py-1 text-xs font-semibold text-blue-800">
                                    Individual · 3 Phases
                                </span>
                            @elseif ($contest->category->type === 'individual')
                                <span class="ml-2 rounded-full bg-blue-100 px-2 py-1 text-xs font-semibold text-blue-800">
                                    Individual · 1 Phase
                                </span>
                            @else
                                <span class="ml-2 rounded-full bg-amber-100 px-2 py-1 text-xs font-semibold text-amber-800">
                                    Group · 1 Phase
                                </span>
                            @endif
                        </h3>
                        <p class="text-sm text-gray-600">{{ $contest->level }} / {{ $contest->language }}</p>
                    </div>

                    <div class="grid gap-6 lg:grid-cols-2">
                        <fieldset>
                            <legend class="font-medium text-gray-900">Judge assignments</legend>
                            @if ($judges->isEmpty())
                                <p class="mt-3 text-sm text-gray-500">No judge accounts exist.</p>
                            @elseif ($contest->category->type === 'individual')
                                <div class="mt-3 grid gap-4 sm:grid-cols-3">
                                    @foreach ($contest->individualPhases() as $phase)
                                        <label class="block text-sm text-gray-700">
                                            Phase {{ $phase }}
                                            <select name="judges[{{ $phase }}][]" multiple size="5"
                                                    class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">
                                                @foreach ($judges as $judge)
                                                    <option value="{{ $judge->id }}"
                                                            @selected($assignedJudgeIds->has($judge->id.'-'.$phase))>
                                                        {{ $judge->name }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </label>
                                    @endforeach
                                </div>
                            @else
                                <label class="mt-3 block text-sm text-gray-700">
                                    Judges · 1 Phase
                                    <select name="judges[0][]" multiple size="5"
                                            class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">
                                        @foreach ($judges as $judge)
                                            <option value="{{ $judge->id }}"
                                                    @selected($assignedJudgeIds->has($judge->id.'-'))>
                                                {{ $judge->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </label>
                            @endif
                            <p class="mt-1 text-xs text-gray-500">Use Ctrl or Command to select multiple judges.</p>
                        </fieldset>

                        <fieldset>
                            <legend class="font-medium text-gray-900">Registrar assignments</legend>
                            @forelse ($registrars as $registrar)
                                @if ($loop->first)
                                    <select name="registrars[]" multiple size="5"
                                            class="mt-3 block w-full rounded-md border-gray-300 text-sm shadow-sm">
                                @endif
                                <option value="{{ $registrar->id }}"
                                        @selected(in_array($registrar->id, $assignedRegistrarIds, true))>
                                    {{ $registrar->name }} · {{ $registrar->email }}
                                </option>
                                @if ($loop->last)
                                    </select>
                                @endif
                            @empty
                                <p class="mt-3 text-sm text-gray-500">No registrar accounts exist.</p>
                            @endforelse
                            @if ($registrars->isNotEmpty())
                                <p class="mt-1 text-xs text-gray-500">Use Ctrl or Command to select multiple registrars.</p>
                            @endif
                        </fieldset>
                    </div>

                    <button type="submit" class="mt-5 rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white">
                        Save assignments
                    </button>
                </form>

                    @if ($contest->judges->isNotEmpty())
                        <div class="rounded-lg bg-white p-4 shadow-sm">
                            <h4 class="text-sm font-semibold text-gray-900">Unassign a judge</h4>
                            <div class="mt-3 flex flex-wrap gap-2">
                                @foreach ($contest->judges as $assignedJudge)
                                    @php
                                        $assignedPhase = $assignedJudge->pivot->phase;
                                        $phaseLabel = $assignedPhase === null ? 'the contest' : 'Phase '.$assignedPhase;
                                    @endphp
                                    <form method="POST"
                                          action="{{ route('admin.assignments.judges.destroy', [$contest, $assignedJudge, $assignedPhase ?? 0]) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit"
                                                onclick="return confirm('Unassign this judge from {{ $phaseLabel }}?')"
                                                class="rounded-md border border-red-700 px-3 py-2 text-xs font-medium text-red-700">
                                            Unassign {{ $assignedJudge->name }} · {{ $phaseLabel }}
                                        </button>
                                    </form>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </section>
            @endforeach
        </div>
    </div>
</x-app-layout>
