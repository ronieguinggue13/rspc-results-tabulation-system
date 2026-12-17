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
                <h3 class="font-semibold text-gray-900">Schools</h3>
                <p class="mt-1 text-sm text-gray-600">Select spelling variants and enter the name to keep. Matching registrations and group members will be reassigned to that school name.</p>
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
                                    <td class="px-3 py-2">{{ $school['entry_count'] }}</td>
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

            <section class="rounded-lg bg-white p-6 shadow-sm">
                <h3 class="font-semibold text-gray-900">Group event roles / tasks</h3>
                <p class="mt-1 text-sm text-gray-600">Role values are comma-separated on team members. Renaming a role updates only the matching role token.</p>
                <div class="mt-4 overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-left text-sm">
                        <thead class="bg-gray-50 text-xs uppercase text-gray-600">
                            <tr>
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
                                    <td class="px-3 py-2">{{ $role['name'] }}</td>
                                    <td class="px-3 py-2">{{ $role['schools'] === [] ? '—' : implode(', ', $role['schools']) }}</td>
                                    <td class="px-3 py-2">{{ $role['entry_count'] }}</td>
                                    <td class="px-3 py-2">
                                        <form id="{{ $formId }}" method="POST" action="{{ route('admin.reports.masterlists.update', 'role') }}">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="old_name" value="{{ $role['name'] }}">
                                        </form>
                                        <input type="text" name="new_name" value="{{ $role['name'] }}" form="{{ $formId }}" required maxlength="255"
                                               class="w-64 rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                    </td>
                                    <td class="px-3 py-2">
                                        <button type="submit" form="{{ $formId }}" class="font-medium text-indigo-700 hover:text-indigo-900">Save</button>
                                    </td>
                                </tr>
                            @empty
                                <tr><td class="px-3 py-3 text-gray-500" colspan="5">No group event roles or tasks found.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="rounded-lg bg-white p-6 shadow-sm">
                <h3 class="font-semibold text-gray-900">Coaches</h3>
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
                                    <td class="px-3 py-2">{{ $coach['schools'] === [] ? '—' : implode(', ', $coach['schools']) }}</td>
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
