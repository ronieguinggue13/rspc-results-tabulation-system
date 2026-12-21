<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Editable Masterlists</h2>
            <a href="{{ route('admin.reports.index') }}" class="text-sm font-medium text-indigo-700 hover:text-indigo-900">Back to Reports</a>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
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

            <section class="rounded-lg bg-white p-6 shadow-sm">
                <h3 class="font-semibold text-gray-900">Schools and offices</h3>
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
                                                <div class="mt-2">{{ $entry['name'] }} — {{ $entry['type'] }}@if ($entry['event']) ({{ $entry['event'] }})@endif</div>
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
                                    </td>
                                </tr>
                            @empty
                                <tr><td class="px-3 py-3 text-gray-500" colspan="6">No school entries found.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="rounded-lg bg-white p-6 shadow-sm">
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

            <section class="rounded-lg bg-white p-6 shadow-sm">
                <h3 class="font-semibold text-gray-900">Learner-contestants</h3>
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
                                    <td class="px-3 py-2">{{ $learner['entry_count'] }}</td>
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

            <section id="group-roles" class="rounded-lg bg-white p-6 shadow-sm">
                <h3 class="font-semibold text-gray-900">Group event roles / tasks</h3>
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

            <section class="rounded-lg bg-white p-6 shadow-sm">
                <h3 class="font-semibold text-gray-900">Coaches and school paper advisers</h3>
                <p class="mt-1 text-sm text-gray-600">Renaming a coach updates all matching registration entries.</p>
                <div class="mt-4 overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-left text-sm">
                        <thead class="bg-gray-50 text-xs uppercase text-gray-600">
                            <tr>
                                <th class="px-3 py-2">Coach</th>
                                <th class="px-3 py-2">School(s)</th>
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
                                        <details>
                                            <summary class="cursor-pointer font-medium text-indigo-700">Show schools ({{ count($coach['school_breakdown']) }})</summary>
                                            @forelse ($coach['school_breakdown'] as $school)
                                                <div class="mt-2">{{ $school['name'] }} — {{ $school['entry_count'] }} entries</div>
                                            @empty
                                                <div class="mt-2 text-gray-500">No school recorded.</div>
                                            @endforelse
                                        </details>
                                    </td>
                                    <td class="px-3 py-2">{{ $coach['entry_count'] }}</td>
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
