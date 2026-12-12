<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Contest Assignments</h2>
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

            <form method="GET" action="{{ route('admin.assignments.index') }}" class="flex flex-wrap items-end gap-3 rounded-lg bg-white p-4 shadow-sm">
                <label for="assignment-group-filter" class="text-sm font-medium text-gray-700">
                    Contest group
                    <select id="assignment-group-filter" name="group" class="mt-1 block rounded-md border-gray-300 shadow-sm">
                        <option value="all" @selected($groupFilter === 'all')>All contest groups</option>
                        @foreach (\App\Models\ContestCategory::majorContestGroups() as $groupType => $groupTitle)
                            <option value="{{ $groupType }}" @selected($groupFilter === $groupType)>{{ $groupTitle }}</option>
                        @endforeach
                    </select>
                </label>
                <label for="assignment-contest-filter" class="text-sm font-medium text-gray-700">
                    Contest
                    <select id="assignment-contest-filter" name="contest_id" class="mt-1 block min-w-64 rounded-md border-gray-300 shadow-sm">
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
                @if ($groupFilter !== 'all' || $selectedContestId !== null)
                    <a href="{{ route('admin.assignments.index') }}" class="px-2 py-2 text-sm text-gray-600 hover:text-gray-900">Clear</a>
                @endif
            </form>

            @foreach (\App\Models\ContestCategory::majorContestGroups() as $groupType => $groupTitle)
                @php($groupContests = $contests->filter(fn ($contest) => $contest->category->type === $groupType))
                @if ($groupContests->isNotEmpty())
                    <section class="space-y-4">
                        <h3 class="text-lg font-semibold text-gray-900">{{ $groupTitle }}</h3>
                        @foreach ($groupContests as $contest)
                            @php
                                $judgeAssignmentRows = $contest->judges
                                    ->map(fn ($judge): array => [
                                        'judge_id' => $judge->id,
                                        'phase' => (int) ($judge->pivot->phase ?? 0),
                                    ])
                                    ->values();
                                if ($judgeAssignmentRows->isEmpty() && $judges->isNotEmpty()) {
                                    $judgeAssignmentRows->push([
                                        'judge_id' => '',
                                        'phase' => $groupType === 'individual' ? 1 : 0,
                                    ]);
                                }
                                $registrarAssignmentRows = $contest->registrars
                                    ->map(fn ($registrar): array => ['registrar_id' => $registrar->id])
                                    ->values();
                                if ($registrarAssignmentRows->isEmpty() && $registrars->isNotEmpty()) {
                                    $registrarAssignmentRows->push(['registrar_id' => '']);
                                }
                                $judgeRowsId = 'judge-assignments-'.$contest->id;
                                $registrarRowsId = 'registrar-assignments-'.$contest->id;
                            @endphp
                            <form method="POST" action="{{ route('admin.assignments.update', $contest) }}"
                                  class="rounded-lg bg-white p-6 shadow-sm">
                                @csrf
                                <div class="mb-4">
                                    <h4 class="font-semibold text-gray-900">
                                        {{ $contest->category->name }}
                                        @if ($groupType === 'school_paper')
                                            <span class="ml-2 rounded-full bg-violet-100 px-2 py-1 text-xs font-semibold text-violet-800">1 Phase</span>
                                        @elseif ($groupType === 'individual')
                                            <span class="ml-2 rounded-full bg-blue-100 px-2 py-1 text-xs font-semibold text-blue-800">3 Phases</span>
                                        @else
                                            <span class="ml-2 rounded-full bg-amber-100 px-2 py-1 text-xs font-semibold text-amber-800">1 Phase</span>
                                        @endif
                                    </h4>
                                    <p class="text-sm text-gray-600">{{ $contest->level }} / {{ $contest->language }}</p>
                                </div>

                                <div class="grid gap-6 lg:grid-cols-2">
                                    <fieldset>
                                        <legend class="font-medium text-gray-900">Judge assignments</legend>
                                        @if ($judges->isEmpty())
                                            <p class="mt-3 text-sm text-gray-500">No judge accounts exist.</p>
                                        @else
                                            <div id="{{ $judgeRowsId }}" data-next-index="{{ $judgeAssignmentRows->count() }}" class="mt-3 space-y-3">
                                                @foreach ($judgeAssignmentRows as $index => $assignment)
                                                    <div class="flex flex-col gap-2 sm:flex-row sm:items-end" data-assignment-row>
                                                        <label class="flex-1 text-sm font-medium text-gray-700">
                                                            Judge
                                                            <select name="judges[{{ $index }}][judge_id]" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                                                                <option value="">Select a judge</option>
                                                                @foreach ($judges as $judge)
                                                                    <option value="{{ $judge->id }}" @selected((string) $assignment['judge_id'] === (string) $judge->id)>
                                                                        {{ $judge->name }} · {{ $judge->user->email }}
                                                                    </option>
                                                                @endforeach
                                                            </select>
                                                        </label>
                                                        <label class="text-sm font-medium text-gray-700">
                                                            Phase
                                                            <select name="judges[{{ $index }}][phase]" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                                                                @if ($groupType === 'individual')
                                                                    @foreach ([1, 2, 3] as $phase)
                                                                        <option value="{{ $phase }}" @selected((int) $assignment['phase'] === $phase)>Phase {{ $phase }}</option>
                                                                    @endforeach
                                                                @else
                                                                    <option value="0" selected>Single phase</option>
                                                                @endif
                                                            </select>
                                                        </label>
                                                        <button type="button" data-remove-assignment
                                                                class="rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                                            Remove
                                                        </button>
                                                    </div>
                                                @endforeach
                                            </div>
                                            <button type="button" data-add-assignment data-target="{{ $judgeRowsId }}"
                                                    data-template="judge-assignment-template-{{ $contest->id }}"
                                                    class="mt-3 rounded-md border border-indigo-700 px-3 py-2 text-sm font-medium text-indigo-700 hover:bg-indigo-50">
                                                + Add judge assignment
                                            </button>
                                            <template id="judge-assignment-template-{{ $contest->id }}">
                                                <div class="flex flex-col gap-2 sm:flex-row sm:items-end" data-assignment-row>
                                                    <label class="flex-1 text-sm font-medium text-gray-700">
                                                        Judge
                                                        <select name="judges[__INDEX__][judge_id]" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                                                            <option value="">Select a judge</option>
                                                            @foreach ($judges as $judge)
                                                                <option value="{{ $judge->id }}">{{ $judge->name }} · {{ $judge->user->email }}</option>
                                                            @endforeach
                                                        </select>
                                                    </label>
                                                    <label class="text-sm font-medium text-gray-700">
                                                        Phase
                                                        <select name="judges[__INDEX__][phase]" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                                                            @if ($groupType === 'individual')
                                                                @foreach ([1, 2, 3] as $phase)
                                                                    <option value="{{ $phase }}">Phase {{ $phase }}</option>
                                                                @endforeach
                                                            @else
                                                                <option value="0">Single phase</option>
                                                            @endif
                                                        </select>
                                                    </label>
                                                    <button type="button" data-remove-assignment
                                                            class="rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                                        Remove
                                                    </button>
                                                </div>
                                            </template>
                                        @endif
                                    </fieldset>

                                    <fieldset>
                                        <legend class="font-medium text-gray-900">Registrar assignments</legend>
                                        @if ($registrars->isEmpty())
                                            <p class="mt-3 text-sm text-gray-500">No registrar accounts exist.</p>
                                        @else
                                            <div id="{{ $registrarRowsId }}" data-next-index="{{ $registrarAssignmentRows->count() }}" class="mt-3 space-y-3">
                                                @foreach ($registrarAssignmentRows as $index => $assignment)
                                                    <div class="flex items-end gap-2" data-assignment-row>
                                                        <label class="flex-1 text-sm font-medium text-gray-700">
                                                            Registrar
                                                            <select name="registrars[{{ $index }}]" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                                                                <option value="">Select a registrar</option>
                                                                @foreach ($registrars as $registrar)
                                                                    <option value="{{ $registrar->id }}" @selected((string) $assignment['registrar_id'] === (string) $registrar->id)>
                                                                        {{ $registrar->name }} · {{ $registrar->email }}
                                                                    </option>
                                                                @endforeach
                                                            </select>
                                                        </label>
                                                        <button type="button" data-remove-assignment
                                                                class="rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                                            Remove
                                                        </button>
                                                    </div>
                                                @endforeach
                                            </div>
                                            <button type="button" data-add-assignment data-target="{{ $registrarRowsId }}"
                                                    data-template="registrar-assignment-template-{{ $contest->id }}"
                                                    class="mt-3 rounded-md border border-indigo-700 px-3 py-2 text-sm font-medium text-indigo-700 hover:bg-indigo-50">
                                                + Add registrar assignment
                                            </button>
                                            <template id="registrar-assignment-template-{{ $contest->id }}">
                                                <div class="flex items-end gap-2" data-assignment-row>
                                                    <label class="flex-1 text-sm font-medium text-gray-700">
                                                        Registrar
                                                        <select name="registrars[__INDEX__]" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                                                            <option value="">Select a registrar</option>
                                                            @foreach ($registrars as $registrar)
                                                                <option value="{{ $registrar->id }}">{{ $registrar->name }} · {{ $registrar->email }}</option>
                                                            @endforeach
                                                        </select>
                                                    </label>
                                                    <button type="button" data-remove-assignment
                                                            class="rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                                        Remove
                                                    </button>
                                                </div>
                                            </template>
                                        @endif
                                    </fieldset>
                                </div>

                                <button type="submit" class="mt-5 rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white">
                                    Save assignments
                                </button>
                            </form>
                        @endforeach
                    </section>
                @endif
            @endforeach

            @if ($contests->isEmpty())
                <p class="rounded-lg bg-white p-6 text-sm text-gray-600 shadow-sm">No contests are configured.</p>
            @endif
        </div>
    </div>
    <script>
        const assignmentGroupFilter = document.getElementById('assignment-group-filter');
        if (assignmentGroupFilter) {
            assignmentGroupFilter.addEventListener('change', () => {
                document.getElementById('assignment-contest-filter').value = '';
            });
        }

        document.addEventListener('click', (event) => {
            const addButton = event.target.closest('[data-add-assignment]');
            if (addButton) {
                const rows = document.getElementById(addButton.dataset.target);
                const template = document.getElementById(addButton.dataset.template);
                const index = Number(rows.dataset.nextIndex);
                rows.dataset.nextIndex = String(index + 1);
                rows.insertAdjacentHTML('beforeend', template.innerHTML.replace(/__INDEX__/g, String(index)));
                return;
            }

            const removeButton = event.target.closest('[data-remove-assignment]');
            if (removeButton) {
                removeButton.closest('[data-assignment-row]').remove();
            }
        });
    </script>
</x-app-layout>
