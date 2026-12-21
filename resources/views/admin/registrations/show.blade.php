<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                    {{ $contest->category->name }}
                    @if ($contest->category->type === 'school_paper')
                        · School Paper · 1 Phase
                    @elseif ($contest->category->type === 'individual' && count($contest->individualPhases()) > 1)
                        · Individual · 3 Phases
                    @elseif ($contest->category->type === 'individual')
                        · Individual · 1 Phase
                    @else
                        · Group · 1 Phase
                    @endif
                </h2>
                <p class="mt-1 text-sm text-gray-600">{{ $contest->level }} / {{ $contest->language }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('admin.registrations.print', ['contest' => $contest, 'sort' => $sort, 'direction' => $direction]) }}"
                   target="_blank"
                   class="rounded-md border border-indigo-700 px-4 py-2 text-sm font-medium text-indigo-700 hover:bg-indigo-50">
                    Printable list
                </a>
                @if ($contest->category->type === 'school_paper')
                    <a href="{{ route('admin.registrations.print-batch', ['contest_type' => 'school_paper', 'phase' => 1]) }}"
                       target="_blank"
                       class="rounded-md border border-indigo-700 px-4 py-2 text-sm font-medium text-indigo-700 hover:bg-indigo-50">
                        Print all school-paper registration lists
                    </a>
                @endif
                <form method="GET"
                      action="{{ route('admin.registrations.print-phase-codes', $contest) }}"
                      target="_blank"
                      class="flex items-center gap-2">
                    <label for="print-phase" class="sr-only">Phase</label>
                    <select id="print-phase" name="phase" required
                            class="rounded-md border-indigo-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        @foreach ($contest->phaseCodePhases() as $phase)
                            <option value="{{ $phase }}"
                                    @disabled($contest->category->type === 'individual' && ! $contest->canPrintPhaseCodes($phase))>
                                Phase {{ $phase }}{{ $contest->category->type === 'individual' && ! $contest->canPrintPhaseCodes($phase) ? ' (unavailable)' : '' }}
                            </option>
                        @endforeach
                    </select>
                    <button type="submit"
                            class="rounded-md border border-indigo-700 px-4 py-2 text-sm font-medium text-indigo-700 hover:bg-indigo-50">
                        Generate printable phase codes
                    </button>
                </form>
                @if ($contest->category->type !== 'school_paper' && ! in_array($contest->status, ['locked', 'published'], true))
                    <details class="relative">
                        <summary class="cursor-pointer rounded-md border border-amber-700 px-4 py-2 text-sm font-medium text-amber-800 hover:bg-amber-50">
                            Reassign blind codes
                        </summary>
                        <form method="POST"
                              action="{{ route('admin.registrations.regenerate-phase-codes', $contest) }}"
                              target="_blank"
                              onsubmit="return confirm('This will invalidate previously printed codes for the selected phase. Reassign and print new codes?')"
                              class="absolute right-0 z-10 mt-2 w-72 space-y-3 rounded-md border border-gray-200 bg-white p-4 text-left shadow-lg">
                            @csrf
                            <label for="reassign-phase" class="block text-xs font-medium text-gray-700">Phase to reassign</label>
                            <select id="reassign-phase" name="phase" required
                                    class="block w-full rounded-md border-gray-300 text-sm shadow-sm">
                                @foreach ($contest->phaseCodePhases() as $phaseOption)
                                    <option value="{{ $phaseOption }}">Phase {{ $phaseOption }}</option>
                                @endforeach
                            </select>
                            <p class="text-xs text-gray-600">
                                This changes every code for the selected phase. Reassignment is unavailable after scoring or results exist.
                            </p>
                            <button type="submit"
                                    class="w-full rounded-md bg-amber-700 px-3 py-2 text-sm font-medium text-white hover:bg-amber-800">
                                Reassign and print new codes
                            </button>
                        </form>
                    </details>
                @endif
                @if ($contest->category->type === 'group')
                    <a href="{{ route('admin.registrations.group-roster-export', $contest) }}"
                       class="rounded-md border border-green-700 px-4 py-2 text-sm font-medium text-green-700 hover:bg-green-50">
                        Export roster to Excel
                    </a>
                @endif
                @if (! in_array($contest->status, ['locked', 'published'], true))
                    <form method="POST" action="{{ route('admin.registrations.clear', $contest) }}"
                          onsubmit="return confirm('Clear all entries for this contest? This cannot be undone.')">
                        @csrf
                        @method('DELETE')
                        <button type="submit"
                                class="rounded-md border border-red-700 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50">
                            Clear entries
                        </button>
                    </form>
                @endif
                <a href="{{ route('admin.registrations.create', $contest) }}"
                   class="rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-800">
                    Register entry
                </a>
            </div>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            @if (session('status'))
                <div class="mb-4 rounded-md bg-green-50 p-4 text-sm text-green-800" role="status">
                    {{ session('status') }}
                </div>
            @endif
            @if (session('school_paper_skipped'))
                <div class="mb-4 rounded-md bg-amber-50 p-4 text-sm text-amber-800" role="status">
                    <p>Events not newly registered:</p>
                    <ul class="mt-1 list-inside list-disc">
                        @foreach (session('school_paper_skipped') as $skipped)
                            <li>{{ $skipped }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
            @if (session('error'))
                <div class="mb-4 rounded-md bg-red-50 p-4 text-sm text-red-800" role="alert">
                    {{ session('error') }}
                </div>
            @endif
            @if ($errors->any())
                <div class="mb-4 rounded-md bg-red-50 p-4 text-sm text-red-800" role="alert">
                    <ul class="list-inside list-disc">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="overflow-hidden rounded-lg bg-white shadow-sm">
                <div class="border-b border-gray-200 px-6 py-4">
                    <form method="GET" action="{{ route('admin.registrations.show', $contest) }}" class="flex flex-col gap-3 sm:flex-row sm:items-end">
                        <div class="flex-1">
                            <label for="entry-search" class="block text-sm font-medium text-gray-700">Filter entries</label>
                            <input id="entry-search" type="search" name="search" value="{{ $search }}"
                                   class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                                   placeholder="Name, school, coach, division, paper/station, or blind code">
                        </div>
                        <input type="hidden" name="sort" value="{{ $sort }}">
                        <input type="hidden" name="direction" value="{{ $direction }}">
                        <button type="submit" class="rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Filter</button>
                        @if ($search !== '')
                            <a href="{{ route('admin.registrations.show', $contest) }}" class="px-2 py-2 text-sm text-gray-600 hover:text-gray-900">Clear</a>
                        @endif
                    </form>
                </div>
                @if ($noEntryDivisions->isNotEmpty() && ! in_array($contest->status, ['locked', 'published'], true))
                    <div class="border-b border-gray-200 px-6 py-4">
                        <p class="mb-3 text-sm font-medium text-gray-700">Complete Name · Set division with NO ENTRY</p>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($noEntryDivisions as $division)
                                <form method="POST" action="{{ route('admin.registrations.no-entry', [$contest, $division]) }}"
                                      onsubmit="return confirm('Set {{ $division->code }} as NO ENTRY?')">
                                    @csrf
                                    <button type="submit"
                                            class="rounded-md border border-gray-300 px-3 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-50">
                                        {{ $division->code }} · NO ENTRY
                                    </button>
                                </form>
                            @endforeach
                        </div>
                    </div>
                @endif
                @if (! in_array($contest->status, ['locked', 'published'], true))
                    <div class="flex flex-col gap-3 border-b border-gray-200 bg-gray-50 px-6 py-3 sm:flex-row sm:items-center sm:justify-between">
                        <p class="text-sm text-gray-700">Select multiple entries to remove them from this contest.</p>
                        <form id="clear-selected-entries" method="POST"
                              action="{{ route('admin.registrations.entries.clear', $contest) }}"
                              onsubmit="return confirm('Remove all selected entries? This cannot be undone.')">
                            @csrf
                            @method('DELETE')
                            <button type="submit"
                                    class="rounded-md border border-red-700 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50">
                                Clear selected entries
                            </button>
                        </form>
                    </div>
                @endif
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th scope="col" class="px-4 py-3 text-left">
                                    @if (! in_array($contest->status, ['locked', 'published'], true))
                                        <input type="checkbox" id="select-page-entries"
                                               class="rounded border-gray-300"
                                               aria-label="Select all entries on this page">
                                    @endif
                                </th>
                                <th scope="col" aria-sort="{{ $sort === 'division' ? ($direction === 'asc' ? 'ascending' : 'descending') : 'none' }}"
                                    class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wide text-gray-500">
                                    <a href="{{ request()->fullUrlWithQuery(['sort' => 'division', 'direction' => $sort === 'division' && $direction === 'asc' ? 'desc' : 'asc', 'page' => 1]) }}">Division</a>
                                </th>
                                <th scope="col" aria-sort="{{ $sort === 'entry' ? ($direction === 'asc' ? 'ascending' : 'descending') : 'none' }}"
                                    class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wide text-gray-500">
                                    <a href="{{ request()->fullUrlWithQuery(['sort' => 'entry', 'direction' => $sort === 'entry' && $direction === 'asc' ? 'desc' : 'asc', 'page' => 1]) }}">Complete Name</a>
                                </th>
                                <th scope="col" aria-sort="{{ $sort === 'registration' ? ($direction === 'asc' ? 'ascending' : 'descending') : 'none' }}"
                                    class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wide text-gray-500">
                                    <a href="{{ request()->fullUrlWithQuery(['sort' => 'registration', 'direction' => $sort === 'registration' && $direction === 'asc' ? 'desc' : 'asc', 'page' => 1]) }}">Registration ID</a>
                                </th>
                                <th scope="col" aria-sort="{{ $sort === 'school' ? ($direction === 'asc' ? 'ascending' : 'descending') : 'none' }}"
                                    class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wide text-gray-500">
                                    <a href="{{ request()->fullUrlWithQuery(['sort' => 'school', 'direction' => $sort === 'school' && $direction === 'asc' ? 'desc' : 'asc', 'page' => 1]) }}">School</a>
                                </th>
                                <th scope="col" aria-sort="{{ $sort === 'coach' ? ($direction === 'asc' ? 'ascending' : 'descending') : 'none' }}"
                                    class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wide text-gray-500">
                                    <a href="{{ request()->fullUrlWithQuery(['sort' => 'coach', 'direction' => $sort === 'coach' && $direction === 'asc' ? 'desc' : 'asc', 'page' => 1]) }}">Coach</a>
                                </th>
                                @if (! $contest->category->usesStationName())
                                    <th scope="col" aria-sort="{{ $sort === 'paper' ? ($direction === 'asc' ? 'ascending' : 'descending') : 'none' }}"
                                        class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wide text-gray-500">
                                        <a href="{{ request()->fullUrlWithQuery(['sort' => 'paper', 'direction' => $sort === 'paper' && $direction === 'asc' ? 'desc' : 'asc', 'page' => 1]) }}">School paper</a>
                                    </th>
                                    @if ($contest->category->type === 'school_paper')
                                        <th scope="col" aria-sort="{{ $sort === 'school_head' ? ($direction === 'asc' ? 'ascending' : 'descending') : 'none' }}"
                                            class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wide text-gray-500">
                                            <a href="{{ request()->fullUrlWithQuery(['sort' => 'school_head', 'direction' => $sort === 'school_head' && $direction === 'asc' ? 'desc' : 'asc', 'page' => 1]) }}">School head</a>
                                        </th>
                                    @endif
                                @else
                                    <th scope="col" aria-sort="{{ $sort === 'station' ? ($direction === 'asc' ? 'ascending' : 'descending') : 'none' }}"
                                        class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wide text-gray-500">
                                        <a href="{{ request()->fullUrlWithQuery(['sort' => 'station', 'direction' => $sort === 'station' && $direction === 'asc' ? 'desc' : 'asc', 'page' => 1]) }}">Station</a>
                                    </th>
                                @endif
                                <th scope="col" aria-sort="{{ $sort === 'code' ? ($direction === 'asc' ? 'ascending' : 'descending') : 'none' }}"
                                    class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wide text-gray-500">
                                    <a href="{{ request()->fullUrlWithQuery(['sort' => 'code', 'direction' => $sort === 'code' && $direction === 'asc' ? 'desc' : 'asc', 'page' => 1]) }}">Blind code</a>
                                </th>
                                <th scope="col" class="min-w-48 px-6 py-3 text-left text-xs font-medium uppercase tracking-wide text-gray-500">Signature</th>
                                <th scope="col" class="px-6 py-3 text-right text-xs font-medium uppercase tracking-wide text-gray-500">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 bg-white">
                            @forelse ($contestants as $contestant)
                                <tr>
                                    <td class="px-4 py-4">
                                        @if (! in_array($contest->status, ['locked', 'published'], true))
                                            <input type="checkbox" name="contestants[]" value="{{ $contestant->id }}"
                                                   form="clear-selected-entries" class="entry-selection rounded border-gray-300"
                                                   aria-label="Select {{ $contestant->full_name }}">
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $contestant->division->name }}</td>
                                    <td class="px-6 py-4 text-sm text-gray-900">
                                        <div class="font-medium uppercase">{{ $contestant->full_name }}</div>
                                        @if ($contestant->absent_at)
                                            <p class="mt-1 text-xs font-medium text-red-700">
                                                Absent · {{ $contestant->absent_at->format('Y-m-d H:i') }}
                                                @if ($contestant->absentBy)
                                                    · {{ $contestant->absentBy->name }}
                                                @endif
                                            </p>
                                            <p class="text-xs text-gray-600">Reason: {{ $contestant->absence_reason }}</p>
                                        @endif
                                        @if ($contestant->teamMembers->isNotEmpty())
                                            <ul class="mt-2 space-y-2 text-xs text-gray-500">
                                                @foreach ($contestant->teamMembers as $member)
                                                    <li class="space-y-1">
                                                        <div>
                                                            {{ $member->name }} — Role: {{ $member->role }}
                                                            · {{ $member->gender ?? 'Gender not recorded' }}
                                                            · {{ $member->school ?? 'School not recorded' }}
                                                        </div>
                                                        @if ($member->absent_at)
                                                            <p class="font-medium text-red-700">
                                                                Absent · {{ $member->absent_at->format('Y-m-d H:i') }}
                                                                @if ($member->absentBy)
                                                                    · {{ $member->absentBy->name }}
                                                                @endif
                                                            </p>
                                                            <p class="text-gray-600">Reason: {{ $member->absence_reason }}</p>
                                                        @elseif (! in_array($contest->status, ['locked', 'published'], true) && $contestant->full_name !== 'NO ENTRY')
                                                            <details class="text-gray-700">
                                                                <summary class="cursor-pointer font-medium text-red-700">Mark member absent</summary>
                                                                <form method="POST"
                                                                      action="{{ route('admin.registrations.team-members.absent', [$contest, $contestant, $member]) }}"
                                                                      class="mt-2 space-y-2">
                                                                    @csrf
                                                                    <label class="block">
                                                                        Reason
                                                                        <textarea name="reason" required maxlength="2000" rows="2"
                                                                                  class="mt-1 block w-full rounded-md border-gray-300 text-xs shadow-sm"></textarea>
                                                                    </label>
                                                                    <button type="submit"
                                                                            class="rounded-md border border-red-700 px-2 py-1 font-medium text-red-700 hover:bg-red-50">
                                                                        Confirm absence
                                                                    </button>
                                                                </form>
                                                            </details>
                                                        @endif
                                                    </li>
                                                @endforeach
                                            </ul>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-4 font-mono text-sm text-gray-700">
                                        {{ $contestant->registration_id }}
                                    </td>
                                    <td class="px-6 py-4 text-sm text-gray-700">
                                        @if ($contest->category->type === 'group')
                                            {{ $contestant->teamMembers->pluck('school')->filter()->unique()->implode(', ') ?: $contestant->school }}
                                        @else
                                            {{ $contestant->school }}
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 text-sm text-gray-700">{{ $contestant->coach }}</td>
                                    @if (! $contest->category->usesStationName())
                                        <td class="px-6 py-4 text-sm text-gray-700">{{ $contestant->school_paper_name }}</td>
                                    @endif
                                    @if ($contest->category->type === 'school_paper')
                                        <td class="px-6 py-4 text-sm text-gray-700">{{ $contestant->school_head }}</td>
                                    @endif
                                    @if ($contest->category->usesStationName())
                                        <td class="px-6 py-4 text-sm text-gray-700">{{ $contestant->station_name }}</td>
                                    @endif
                                    <td class="whitespace-nowrap px-6 py-4 font-mono text-sm text-gray-700">
                                        {{ $contestant->full_name === 'NO ENTRY' ? '—' : ($contest->category->type === 'group' ? ($contestant->phaseCodes->firstWhere('phase', 1)?->code ?? $contestant->pen_name) : $contestant->pen_name) }}
                                    </td>
                                    <td class="px-6 py-4">
                                        @if ($contest->category->type === 'group')
                                            <div class="space-y-1">
                                                @foreach ($contestant->teamMembers as $member)
                                                    <div class="team-member-signature h-8 w-40 border-b border-gray-500"></div>
                                                @endforeach
                                            </div>
                                        @else
                                            <div class="h-8 w-40 border-b border-gray-500"></div>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-4 text-right text-sm">
                                        @if (! in_array($contest->status, ['locked', 'published'], true))
                                            <div class="flex flex-col items-end gap-2">
                                                <div class="flex items-center justify-end gap-3">
                                                    <a href="{{ route('admin.registrations.edit', [$contest, $contestant]) }}"
                                                       class="font-medium text-indigo-700 hover:text-indigo-900">
                                                        Edit
                                                    </a>
                                                    @if ($contest->category->type === 'group' && $contestant->full_name !== 'NO ENTRY')
                                                        <a href="{{ route('admin.registrations.coach-schools.edit', [$contest, $contestant]) }}" class="font-medium text-indigo-700 hover:text-indigo-900">Coach schools</a>
                                                    @endif
                                                    <form method="POST" action="{{ route('admin.registrations.destroy', [$contest, $contestant]) }}"
                                                          onsubmit="return confirm('Remove this entry and its roster and blind codes? Entries with scores or results cannot be removed.')">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="font-medium text-red-700 hover:text-red-900">
                                                            Clear entry
                                                        </button>
                                                    </form>
                                                </div>
                                                @if ($contest->category->type === 'individual' && $contestant->full_name !== 'NO ENTRY')
                                                    @if (! $contestant->absent_at)
                                                        <details class="text-left">
                                                            <summary class="cursor-pointer font-medium text-red-700">Mark absent</summary>
                                                            <form method="POST"
                                                                  action="{{ route('admin.registrations.absent', [$contest, $contestant]) }}"
                                                                  class="mt-2 w-64 space-y-2">
                                                                @csrf
                                                                <label class="block text-xs text-gray-700">
                                                                    Required reason
                                                                    <textarea name="reason" required maxlength="2000" rows="2"
                                                                              class="mt-1 block w-full rounded-md border-gray-300 text-xs shadow-sm"></textarea>
                                                                </label>
                                                                <button type="submit"
                                                                        class="rounded-md border border-red-700 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50">
                                                                    Confirm absence
                                                                </button>
                                                            </form>
                                                        </details>
                                                    @endif
                                                    <details class="text-left">
                                                        <summary class="cursor-pointer font-medium text-red-800">Disqualification actions</summary>
                                                        <div class="mt-2 w-64 space-y-3">
                                                            <form method="POST"
                                                                  action="{{ route('admin.registrations.disqualify-no-entry', [$contest, $contestant]) }}"
                                                                  onsubmit="return confirm('Remove this entry and mark its division as NO ENTRY? This cannot be undone.')">
                                                                @csrf
                                                                <button type="submit"
                                                                        class="rounded-md border border-red-800 px-2 py-1 text-xs font-medium text-red-800 hover:bg-red-50">
                                                                    Disqualify and mark NO ENTRY
                                                                </button>
                                                            </form>
                                                            <form method="POST"
                                                                  action="{{ route('admin.registrations.disqualify-replacement', [$contest, $contestant]) }}"
                                                                  onsubmit="return confirm('Remove this disqualified entry to allow a replacement?')"
                                                                  class="space-y-2">
                                                                @csrf
                                                                <label class="flex items-start gap-2 text-left text-xs text-gray-700">
                                                                    <input type="checkbox" name="regional_director_letter_submitted" value="1" required
                                                                           class="mt-0.5 rounded border-gray-300">
                                                                    <span>I confirm the letter signed by the Regional Director has been submitted.</span>
                                                                </label>
                                                                <button type="submit"
                                                                        class="rounded-md border border-red-800 px-2 py-1 text-xs font-medium text-red-800 hover:bg-red-50">
                                                                    Remove for replacement
                                                                </button>
                                                            </form>
                                                        </div>
                                                    </details>
                                                @endif
                                            </div>
                                        @else
                                            <span class="text-gray-500">Locked</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="10" class="px-6 py-8 text-sm text-gray-600">
                                        No entries registered for this contest.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if ($contestants->hasPages())
                    <div class="border-t border-gray-200 px-6 py-4">{{ $contestants->links() }}</div>
                @endif
            </div>
        </div>
    </div>
    <script>
        const selectPageEntries = document.getElementById('select-page-entries');
        if (selectPageEntries) {
            selectPageEntries.addEventListener('change', (event) => {
                document.querySelectorAll('.entry-selection').forEach((checkbox) => {
                    checkbox.checked = event.target.checked;
                });
            });
        }
    </script>
</x-app-layout>
