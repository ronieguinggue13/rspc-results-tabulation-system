<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Editable Masterlists</h2>
            <a href="{{ route('admin.reports.index') }}" class="text-sm font-medium text-indigo-700 hover:text-indigo-900">Back to Reports</a>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8"
             x-data="{ tab: 'schools', choose(value) { this.tab = value; sessionStorage.setItem('masterlist-tab', value); history.replaceState(null, '', location.pathname + location.search + '#' + value); } }"
             x-init="const tabs = ['schools', 'papers', 'learners', 'teams', 'group-roles', 'coaches']; const saved = sessionStorage.getItem('masterlist-tab'); tab = tabs.includes(location.hash.slice(1)) ? location.hash.slice(1) : (tabs.includes(saved) ? saved : 'schools'); sessionStorage.setItem('masterlist-tab', tab)">
            @if (session('status'))
                <div class="rounded-md bg-green-50 p-4 text-sm text-green-800" role="status">{{ session('status') }}</div>
            @endif
            @if ($errors->any())
                <div class="rounded-md bg-red-50 p-4 text-sm text-red-800" role="alert">
                    <ul class="list-inside list-disc">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <nav class="flex flex-wrap gap-2" aria-label="Masterlist sections">
                @foreach (['schools' => 'Schools and offices', 'papers' => 'School papers', 'learners' => 'Learners', 'teams' => 'Teams', 'group-roles' => 'Roles / tasks', 'coaches' => 'Coaches / advisers'] as $tabId => $tabLabel)
                    <button type="button" @click="choose('{{ $tabId }}')" :aria-pressed="tab === '{{ $tabId }}'"
                            :class="tab === '{{ $tabId }}' ? 'bg-indigo-700 text-white' : 'bg-white text-indigo-700'"
                            class="rounded-md border border-indigo-700 px-4 py-2 text-sm font-medium">{{ $tabLabel }}</button>
                @endforeach
            </nav>

            <section x-show="tab === 'schools'" class="rounded-lg bg-white p-6 shadow-sm">
                <h3 class="font-semibold text-gray-900">Schools and offices</h3>
                <details class="mt-4">
                    <summary class="inline-block cursor-pointer rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white">Add school / office</summary>
                    <form method="POST" action="{{ route('admin.reports.masterlists.store', 'school') }}" class="mt-3 flex flex-wrap items-end gap-3">
                        @csrf
                        <label class="text-sm">School / office name
                            <input name="name" required maxlength="255" class="mt-1 block rounded-md border-gray-300">
                        </label>
                        <button class="rounded-md border border-indigo-700 px-4 py-2 text-sm text-indigo-700">Add school</button>
                    </form>
                </details>
                <p class="mt-1 text-sm text-gray-600">Select spelling variants and enter the name to keep. Matching registrations, group members and Academy TWGs will be reassigned to that name.</p>
                <form id="merge-schools" method="POST" action="{{ route('admin.reports.masterlists.schools.merge') }}">
                    @csrf
                    @method('PATCH')
                </form>
                <div class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-end">
                    <div class="flex-1">
                        <label for="canonical-school-name" class="block text-sm font-medium text-gray-700">Merge selected schools into</label>
                        <input id="canonical-school-name" form="merge-schools" name="canonical_name" required maxlength="255"
                               class="mt-1 block w-full max-w-xl rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                               placeholder="Canonical school name">
                    </div>
                    <button type="submit" form="merge-schools"
                            class="rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-800">
                        Merge selected schools
                    </button>
                </div>
                <div class="mt-4 overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-left text-sm">
                        <thead class="bg-gray-50 text-xs uppercase text-gray-600">
                            <tr>
                                <th class="px-3 py-2">Select</th>
                                <th class="px-3 py-2">School name</th>
                                <th class="px-3 py-2">Division</th>
                                <th class="px-3 py-2">Participants / entries</th>
                                <th class="px-3 py-2">Rename</th>
                                <th class="px-3 py-2">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            @forelse ($masterlists['schools'] as $index => $school)
                                @php($formId = 'rename-school-'.$index)
                                <tr>
                                    <td class="px-3 py-2">
                                        <input type="checkbox" name="schools[]" value="{{ $school['name'] }}" form="merge-schools"
                                               class="rounded border-gray-300" aria-label="Select {{ $school['name'] }} for merging">
                                    </td>
                                    <td class="px-3 py-2">{{ $school['name'] }}</td>
                                    <td class="px-3 py-2">{{ implode(', ', $school['divisions']) }}</td>
                                    <td class="px-3 py-2">
                                        {{ $school['entry_count'] }}
                                        <details class="mt-1">
                                            <summary class="cursor-pointer font-medium text-indigo-700">Show participants / entries</summary>
                                            @forelse ($school['breakdown'] as $entry)
                                                <div class="mt-2">
                                                    {{ $entry['name'] }} — {{ $entry['type'] }}@if ($entry['event']) ({{ $entry['event'] }})@endif
                                                    @if (isset($entry['registration']))
                                                        @if ($entry['registration']['open'])
                                                            <a class="font-medium text-indigo-700" href="{{ route('admin.registrations.edit', [$entry['registration']['contest_id'], $entry['registration']['contestant_id']]) }}">Edit</a>
                                                        @endif
                                                        <a class="font-medium text-indigo-700" href="{{ route('admin.registrations.show', $entry['registration']['contest_id']) }}">Manage / remove</a>
                                                    @endif
                                                </div>
                                            @empty
                                                <div class="mt-2 text-gray-500">No participants or entries.</div>
                                            @endforelse
                                        </details>
                                    </td>
                                    <td class="px-3 py-2">
                                        <form id="{{ $formId }}" method="POST" action="{{ route('admin.reports.masterlists.update', 'school') }}">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="old_name" value="{{ $school['name'] }}">
                                        </form>
                                        <input type="text" name="new_name" value="{{ $school['name'] }}" form="{{ $formId }}" required maxlength="255"
                                               class="w-64 rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                    </td>
                                    <td class="px-3 py-2">
                                        <button type="submit" form="{{ $formId }}" class="font-medium text-indigo-700 hover:text-indigo-900">Save</button>
                                        @if ($school['entry_count'] === 0)
                                            <form method="POST" action="{{ route('admin.reports.masterlists.schools.remove') }}" class="mt-2" onsubmit="return confirm('Remove this unused school or office?')">
                                                @csrf
                                                @method('DELETE')
                                                <input type="hidden" name="name" value="{{ $school['name'] }}">
                                                <button type="submit" class="font-medium text-red-700 hover:text-red-900">Remove unused</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td class="px-3 py-3 text-gray-500" colspan="6">No school entries found.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            <section x-show="tab === 'papers'" class="rounded-lg bg-white p-6 shadow-sm">
                <h3 class="font-semibold text-gray-900">School papers</h3>
                <p class="mt-1 text-sm text-gray-600">Renaming a school paper updates its registered entries for that school. For group entries, the paper name is shared by the whole team.</p>
                <div class="mt-4 overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-left text-sm">
                        <thead class="bg-gray-50 text-xs uppercase text-gray-600">
                            <tr>
                                <th class="px-3 py-2">School</th>
                                <th class="px-3 py-2">School paper</th>
                                <th class="px-3 py-2">Entries</th>
                                <th class="px-3 py-2">Rename</th>
                                <th class="px-3 py-2">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            @forelse ($masterlists['school_papers'] as $index => $paper)
                                @php($formId = 'rename-paper-'.$index)
                                <tr>
                                    <td class="px-3 py-2">{{ $paper['school'] }}</td>
                                    <td class="px-3 py-2">{{ $paper['name'] }}</td>
                                    <td class="px-3 py-2">{{ $paper['entry_count'] }}</td>
                                    <td class="px-3 py-2">
                                        <form id="{{ $formId }}" method="POST" action="{{ route('admin.reports.masterlists.update', 'school-paper') }}">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="school" value="{{ $paper['school'] }}">
                                            <input type="hidden" name="old_name" value="{{ $paper['name'] }}">
                                        </form>
                                        <input type="text" name="new_name" value="{{ $paper['name'] }}" form="{{ $formId }}" required maxlength="255"
                                               class="w-64 rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                    </td>
                                    <td class="px-3 py-2">
                                        <button type="submit" form="{{ $formId }}" class="font-medium text-indigo-700 hover:text-indigo-900">Save</button>
                                    </td>
                                </tr>
                            @empty
                                <tr><td class="px-3 py-3 text-gray-500" colspan="5">No school-paper entries found.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            <section x-show="tab === 'learners'" class="rounded-lg bg-white p-6 shadow-sm">
                <h3 class="font-semibold text-gray-900">Learner-contestants</h3>
                <details class="mt-4">
                    <summary class="inline-block cursor-pointer rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white">Add learner</summary>
                    <form method="POST" action="{{ route('admin.reports.masterlists.store', 'learner') }}" class="mt-3 flex flex-wrap items-end gap-3">
                        @csrf
                        <label class="text-sm">Learner name
                            <input name="name" required maxlength="255" class="mt-1 block rounded-md border-gray-300">
                        </label>
                        <label class="text-sm">LRN (optional)
                            <input name="lrn" inputmode="numeric" pattern="[0-9]{12}" maxlength="12" class="mt-1 block rounded-md border-gray-300">
                        </label>
                        <label class="text-sm">Academy number (optional)
                            <input name="academy_number" maxlength="255" class="mt-1 block rounded-md border-gray-300">
                        </label>
                        <button class="rounded-md border border-indigo-700 px-4 py-2 text-sm text-indigo-700">Add learner</button>
                    </form>
                    <p class="mt-2 text-xs text-gray-500">The learner can be selected when creating a registration.</p>
                </details>
                <p class="mt-1 text-sm text-gray-600">Renaming updates matching individual learner names and group roster member names across registrations.</p>
                <div class="mt-4 overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-left text-sm">
                        <thead class="bg-gray-50 text-xs uppercase text-gray-600">
                            <tr>
                                <th class="px-3 py-2">Learner-contestant</th>
                                <th class="px-3 py-2">School(s)</th>
                                <th class="px-3 py-2">Entries</th>
                                <th class="px-3 py-2">Rename</th>
                                <th class="px-3 py-2">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            @forelse ($masterlists['learners'] as $index => $learner)
                                @php($formId = 'rename-learner-'.$index)
                                <tr>
                                    <td class="px-3 py-2">{{ $learner['name'] }}</td>
                                    <td class="px-3 py-2">{{ $learner['schools'] === [] ? '—' : implode(', ', $learner['schools']) }}</td>
                                    <td class="px-3 py-2">
                                        {{ $learner['entry_count'] }}
                                        @if (! empty($learner['records']))
                                            <details class="mt-1">
                                                <summary class="cursor-pointer font-medium text-indigo-700">Edit learner details / registrations</summary>
                                                @foreach ($learner['records'] as $record)
                                                    <div class="mt-3 min-w-72 rounded-md border border-gray-200 p-3">
                                                        <p>{{ $record['event'] }} — {{ $record['name'] }}</p>
                                                        <form method="POST" action="{{ route('admin.reports.masterlists.learners.details', array_filter(['contestant' => $record['contestant_id'], 'teamMember' => $record['member_id']])) }}" class="mt-2 space-y-2">
                                                            @csrf
                                                            @method('PATCH')
                                                            <label class="block">LRN
                                                                <input name="lrn" value="{{ $record['lrn'] }}" inputmode="numeric" pattern="[0-9]{12}" maxlength="12" class="block w-full rounded-md border-gray-300">
                                                            </label>
                                                            <label class="block">Academy number
                                                                <input name="academy_number" value="{{ $record['academy_number'] }}" maxlength="255" class="block w-full rounded-md border-gray-300">
                                                            </label>
                                                            <button type="submit" class="font-medium text-indigo-700">Save learner details</button>
                                                        </form>
                                                        @if ($record['open'])
                                                            <a class="mt-2 inline-block font-medium text-indigo-700" href="{{ route('admin.registrations.edit', [$record['contest_id'], $record['contestant_id']]) }}">Edit registration</a>
                                                        @endif
                                                        <a class="mt-2 inline-block font-medium text-indigo-700" href="{{ route('admin.registrations.show', $record['contest_id']) }}">Manage / remove registration</a>
                                                    </div>
                                                @endforeach
                                            </details>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2">
                                        <form id="{{ $formId }}" method="POST" action="{{ route('admin.reports.masterlists.update', 'learner') }}">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="old_name" value="{{ $learner['name'] }}">
                                        </form>
                                        <input type="text" name="new_name" value="{{ $learner['name'] }}" form="{{ $formId }}" required maxlength="255"
                                               class="w-64 rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                    </td>
                                    <td class="px-3 py-2">
                                        <button type="submit" form="{{ $formId }}" class="font-medium text-indigo-700 hover:text-indigo-900">Save</button>
                                    </td>
                                </tr>
                            @empty
                                <tr><td class="px-3 py-3 text-gray-500" colspan="5">No learner-contestants found.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            <section x-show="tab === 'teams'" class="rounded-lg bg-white p-6 shadow-sm">
                <h3 class="font-semibold text-gray-900">Teams</h3>
                <p class="mt-1 text-sm text-gray-600">Manage team registrations using the existing contest safeguards.</p>
                @forelse ($masterlists['teams'] as $team)
                    <div class="mt-3 flex flex-wrap items-center gap-3 border-t border-gray-100 pt-3 text-sm">
                        <span>{{ $team['name'] }} — {{ $team['event'] }}</span>
                        @if ($team['open'])
                            <a class="font-medium text-indigo-700" href="{{ route('admin.registrations.edit', [$team['contest_id'], $team['contestant_id']]) }}">Edit team</a>
                        @endif
                        <a class="font-medium text-indigo-700" href="{{ route('admin.registrations.show', $team['contest_id']) }}">Manage / remove team</a>
                    </div>
                @empty
                    <p class="mt-3 text-sm text-gray-500">No team registrations found.</p>
                @endforelse
            </section>

            @if ($unusedLearners->isNotEmpty())
                <section x-show="tab === 'learners'" class="rounded-lg bg-white p-6 shadow-sm">
                    <h3 class="font-semibold text-gray-900">Learners without registrations or history</h3>
                    <p class="mt-1 text-sm text-gray-600">Learners with Academy records cannot be removed here.</p>
                    @foreach ($unusedLearners as $unusedLearner)
                        <div class="mt-3 border-t border-gray-100 pt-3 text-sm">
                            <span>{{ $unusedLearner->full_name }}</span>
                            <details class="mt-2">
                                <summary class="cursor-pointer font-medium text-indigo-700">Edit learner</summary>
                                <form method="POST" action="{{ route('admin.reports.masterlists.learners.update', $unusedLearner) }}" class="mt-2 flex flex-wrap items-end gap-3">
                                    @csrf
                                    @method('PATCH')
                                    <label>Name <input name="name" value="{{ $unusedLearner->full_name }}" required maxlength="255" class="block rounded-md border-gray-300"></label>
                                    <label>LRN <input name="lrn" value="{{ $unusedLearner->lrn }}" inputmode="numeric" pattern="[0-9]{12}" maxlength="12" class="block rounded-md border-gray-300"></label>
                                    <label>Academy number <input name="academy_number" value="{{ $unusedLearner->academy_number }}" maxlength="255" class="block rounded-md border-gray-300"></label>
                                    <button class="font-medium text-indigo-700">Save learner</button>
                                </form>
                            </details>
                            <form method="POST" action="{{ route('admin.reports.masterlists.learners.remove', $unusedLearner) }}" class="mt-2" onsubmit="return confirm('Remove this unused learner?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="font-medium text-red-700">Remove unused learner</button>
                            </form>
                        </div>
                    @endforeach
                </section>
            @endif

            <section id="group-roles" x-show="tab === 'group-roles'" class="rounded-lg bg-white p-6 shadow-sm">
                <h3 class="font-semibold text-gray-900">Group event roles / tasks</h3>
                <details class="mt-4">
                    <summary class="inline-block cursor-pointer rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white">Add role / task</summary>
                    <form method="POST" action="{{ route('admin.reports.masterlists.store', 'role') }}" class="mt-3 flex flex-wrap items-end gap-3">
                        @csrf
                        <label class="text-sm">Role / task name
                            <input name="name" required maxlength="255" pattern="[^,]+" class="mt-1 block rounded-md border-gray-300">
                        </label>
                        <button class="rounded-md border border-indigo-700 px-4 py-2 text-sm text-indigo-700">Add role</button>
                    </form>
                    <p class="mt-2 text-xs text-gray-500">Saved roles are available across all group categories.</p>
                </details>
                <p class="mt-1 text-sm text-gray-600">Includes registered broadcasting and publishing team roles. The category filter changes the list only: renames and merges update matching role tokens across all group categories, levels and media.</p>
                <p class="mt-1 text-sm text-gray-600">Each role is a single comma-free token; other roles assigned to a team member are preserved.</p>
                <p class="mt-1 text-sm text-amber-800">Changing roles may affect special-award eligibility and automatic qualifiers. Published award snapshots do not change automatically and must be republished if needed.</p>
                <form method="GET" action="{{ route('admin.reports.masterlists') }}#group-roles" class="mt-4 flex flex-wrap items-end gap-3">
                    <label class="text-sm" for="role-category">Filter roles by category
                        <select id="role-category" name="role_category_id" class="mt-1 block rounded-md border-gray-300">
                            <option value="">All group categories</option>
                            @foreach ($roleCategories as $category)
                                <option value="{{ $category->id }}" @selected($roleCategoryId === $category->id)>{{ $category->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button class="rounded-md border border-indigo-700 px-3 py-2 text-sm text-indigo-700">Filter roles</button>
                </form>
                @foreach (['single' => 'Single-role assignments', 'multiple' => 'Multi-role assignments'] as $assignmentType => $heading)
                    <details class="mt-4 rounded-md border border-gray-200 p-3">
                        <summary class="cursor-pointer font-medium text-indigo-700">{{ $heading }} ({{ count($masterlists['role_assignments'][$assignmentType]) }})</summary>
                        <div class="mt-2 overflow-x-auto">
                            <table class="min-w-full text-left text-sm">
                                <thead><tr><th class="px-3 py-2">Learner-contestant</th><th class="px-3 py-2">School</th><th class="px-3 py-2">Event</th><th class="px-3 py-2">Role(s) / task(s)</th></tr></thead>
                                <tbody>
                                    @forelse ($masterlists['role_assignments'][$assignmentType] as $assignment)
                                        <tr>
                                            <td class="px-3 py-2">{{ $assignment['name'] }}</td>
                                            <td class="px-3 py-2">{{ $assignment['school'] }}</td>
                                            <td class="px-3 py-2">{{ $assignment['event'] }}</td>
                                            <td class="px-3 py-2">{{ implode(', ', $assignment['roles']) }}</td>
                                        </tr>
                                    @empty
                                        <tr><td class="px-3 py-2 text-gray-500" colspan="4">No assignments found.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </details>
                @endforeach
                <form id="merge-roles" method="POST" action="{{ route('admin.reports.masterlists.roles.merge') }}" onsubmit="return confirm('Merge these roles across all group categories? This may affect special awards and qualifiers.')">
                    @csrf
                    @method('PATCH')
                    @if ($roleCategoryId)<input type="hidden" name="role_category_id" value="{{ $roleCategoryId }}">@endif
                </form>
                <div class="mt-4 flex flex-wrap items-end gap-3">
                    <label for="canonical-role-name" class="text-sm">Merge selected roles into
                        <input id="canonical-role-name" form="merge-roles" name="canonical_name" required maxlength="255" pattern="[^,]+" class="mt-1 block rounded-md border-gray-300" placeholder="Role to keep">
                    </label>
                    <button type="submit" form="merge-roles" class="rounded-md bg-indigo-700 px-4 py-2 text-sm text-white">Merge selected roles</button>
                </div>
                <div class="mt-4 overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-left text-sm">
                        <thead class="bg-gray-50 text-xs uppercase text-gray-600">
                            <tr>
                                <th class="px-3 py-2">Select</th>
                                <th class="px-3 py-2">Role / task</th>
                                <th class="px-3 py-2">School(s)</th>
                                <th class="px-3 py-2">Learner-contestants</th>
                                <th class="px-3 py-2">Rename</th>
                                <th class="px-3 py-2">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            @forelse ($masterlists['roles'] as $index => $role)
                                @php($formId = 'rename-role-'.$index)
                                <tr>
                                    <td class="px-3 py-2">
                                        <input type="checkbox" name="roles[]" value="{{ $role['name'] }}" form="merge-roles" class="rounded border-gray-300" aria-label="Select {{ $role['name'] }} for merging">
                                    </td>
                                    <td class="px-3 py-2">{{ $role['name'] }}</td>
                                    <td class="px-3 py-2">{{ $role['schools'] === [] ? '—' : implode(', ', $role['schools']) }}</td>
                                    <td class="px-3 py-2">{{ $role['entry_count'] }}</td>
                                    <td class="px-3 py-2">
                                        <form id="{{ $formId }}" method="POST" action="{{ route('admin.reports.masterlists.update', 'role') }}" onsubmit="return confirm('Rename this role across all group categories? This may affect special awards and qualifiers.')">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="old_name" value="{{ $role['name'] }}">
                                            @if ($roleCategoryId)<input type="hidden" name="role_category_id" value="{{ $roleCategoryId }}">@endif
                                        </form>
                                        <input type="text" name="new_name" value="{{ $role['name'] }}" form="{{ $formId }}" required maxlength="255" pattern="[^,]+"
                                               class="w-64 rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                    </td>
                                    <td class="px-3 py-2">
                                        <button type="submit" form="{{ $formId }}" class="font-medium text-indigo-700 hover:text-indigo-900">Save</button>
                                    </td>
                                </tr>
                            @empty
                                <tr><td class="px-3 py-3 text-gray-500" colspan="6">No group event roles or tasks found.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            <section x-show="tab === 'coaches'" class="rounded-lg bg-white p-6 shadow-sm">
                <h3 class="font-semibold text-gray-900">Coaches and school paper advisers</h3>
                <details class="mt-4">
                    <summary class="inline-block cursor-pointer rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white">Add coach / adviser</summary>
                    <form method="POST" action="{{ route('admin.reports.masterlists.store', 'coach') }}" class="mt-3 flex flex-wrap items-end gap-3">
                        @csrf
                        <label class="text-sm">Coach / adviser name
                            <input name="name" required maxlength="255" pattern="[^;]+" class="mt-1 block rounded-md border-gray-300">
                        </label>
                        <label class="text-sm">School (optional)
                            <input name="school" maxlength="255" list="masterlist-school-options" class="mt-1 block rounded-md border-gray-300">
                        </label>
                        <datalist id="masterlist-school-options">
                            @foreach ($masterlists['schools'] as $school)
                                <option value="{{ $school['name'] }}"></option>
                            @endforeach
                        </datalist>
                        <button class="rounded-md border border-indigo-700 px-4 py-2 text-sm text-indigo-700">Add coach</button>
                    </form>
                </details>
                <p class="mt-1 text-sm text-gray-600">Each coach has one school across all registrations, independent of team-member schools. Conflicting existing schools are unassigned until corrected.</p>
                <div class="mt-4 overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-left text-sm">
                        <thead class="bg-gray-50 text-xs uppercase text-gray-600">
                            <tr>
                                <th class="px-3 py-2">Coach</th>
                                <th class="px-3 py-2">Coach school</th>
                                <th class="px-3 py-2">Entries</th>
                                <th class="px-3 py-2">Rename</th>
                                <th class="px-3 py-2">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            @forelse ($masterlists['coaches'] as $index => $coach)
                                @php($formId = 'rename-coach-'.$index)
                                <tr>
                                    <td class="px-3 py-2">{{ $coach['name'] }}</td>
                                    <td class="px-3 py-2">
                                        <form method="POST" action="{{ route('admin.reports.masterlists.coaches.school') }}" class="space-y-2">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="name" value="{{ $coach['name'] }}">
                                            <input type="hidden" name="expected_school" value="{{ $coach['school'] }}">
                                            <input name="school" value="{{ $coach['school'] }}" maxlength="255" aria-label="School for {{ $coach['name'] }}" placeholder="Unassigned" class="w-56 rounded-md border-gray-300">
                                            <div>
                                                <button class="font-medium text-indigo-700">Keep this school</button>
                                                <button type="submit" name="school" value="" class="ml-2 font-medium text-red-700">Remove school</button>
                                            </div>
                                        </form>
                                    </td>
                                    <td class="px-3 py-2">
                                        {{ $coach['entry_count'] }}
                                        <details class="mt-1">
                                            <summary class="cursor-pointer font-medium text-indigo-700">Show school breakdown</summary>
                                            @forelse ($coach['school_breakdown'] as $school)
                                                <div class="mt-2">{{ $school['name'] }} — {{ $school['entry_count'] }} entries</div>
                                            @empty
                                                <div class="mt-2 text-gray-500">No school assigned.</div>
                                            @endforelse
                                        </details>
                                    </td>
                                    <td class="px-3 py-2">
                                        <form id="{{ $formId }}" method="POST" action="{{ route('admin.reports.masterlists.update', 'coach') }}">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="old_name" value="{{ $coach['name'] }}">
                                        </form>
                                        <input type="text" name="new_name" value="{{ $coach['name'] }}" form="{{ $formId }}" required maxlength="255"
                                               class="w-64 rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                    </td>
                                    <td class="px-3 py-2">
                                        <button type="submit" form="{{ $formId }}" class="font-medium text-indigo-700 hover:text-indigo-900">Save</button>
                                        @if ($coach['entry_count'] === 0)
                                            <form method="POST" action="{{ route('admin.reports.masterlists.coaches.remove') }}" class="mt-2" onsubmit="return confirm('Remove this unused coach?')">
                                                @csrf
                                                @method('DELETE')
                                                <input type="hidden" name="name" value="{{ $coach['name'] }}">
                                                <button type="submit" class="font-medium text-red-700">Remove unused coach</button>
                                            </form>
                                        @endif
                                        <details class="mt-2">
                                            <summary class="cursor-pointer font-medium text-indigo-700">Manage registrations</summary>
                                            @foreach ($coach['records'] ?? [] as $record)
                                                <div class="mt-2">
                                                    {{ $record['name'] }} — {{ $record['event'] }}
                                                    @if ($record['open'])
                                                        <a class="font-medium text-indigo-700" href="{{ route('admin.registrations.edit', [$record['contest_id'], $record['contestant_id']]) }}">Edit</a>
                                                    @endif
                                                    <a class="font-medium text-indigo-700" href="{{ route('admin.registrations.show', $record['contest_id']) }}">Manage / remove</a>
                                                </div>
                                            @endforeach
                                        </details>
                                    </td>
                                </tr>
                            @empty
                                <tr><td class="px-3 py-3 text-gray-500" colspan="5">No coaches found.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </div>
</x-app-layout>
