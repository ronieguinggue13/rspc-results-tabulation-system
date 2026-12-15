<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Settings and audit trail</h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            @if (session('status'))
                <div class="rounded-md bg-green-50 p-4 text-sm text-green-800" role="status">
                    {{ session('status') }}
                </div>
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

            <form method="POST" action="{{ route('admin.settings.placement-points') }}"
                  class="rounded-lg bg-white p-6 shadow-sm">
                @csrf
                <h3 class="font-semibold text-gray-900">Overall standings placement points</h3>
                <p class="mt-1 text-sm text-gray-600">Default values are 10 for first, 7 for second, and 5 for third.</p>
                <div class="mt-4 grid gap-4 sm:grid-cols-3">
                    <label class="text-sm text-gray-700">
                        1st place
                        <input type="number" name="first" value="{{ old('first', $points[1] ?? 10) }}"
                               min="0" step="0.01" required class="mt-1 block w-full rounded-md border-gray-300">
                    </label>
                    <label class="text-sm text-gray-700">
                        2nd place
                        <input type="number" name="second" value="{{ old('second', $points[2] ?? 7) }}"
                               min="0" step="0.01" required class="mt-1 block w-full rounded-md border-gray-300">
                    </label>
                    <label class="text-sm text-gray-700">
                        3rd place
                        <input type="number" name="third" value="{{ old('third', $points[3] ?? 5) }}"
                               min="0" step="0.01" required class="mt-1 block w-full rounded-md border-gray-300">
                    </label>
                </div>
                <button type="submit" class="mt-4 rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white">
                    Save placement points
                </button>
            </form>

            <section class="rounded-lg bg-white p-6 shadow-sm">
                <h3 class="font-semibold text-gray-900">User accounts</h3>
                <p class="mt-1 text-sm text-gray-600">
                    Create registrar, validator, judge, proctor, delegation official, tabulator, viewer, RTWG admin, or super admin accounts.
                </p>

                <form method="POST" action="{{ route('admin.settings.users.store') }}"
                      class="mt-4 grid gap-4 rounded-md border border-gray-200 p-4 sm:grid-cols-2">
                    @csrf
                    <label class="text-sm text-gray-700">
                        Name
                        <input type="text" name="name" value="{{ old('name') }}" required
                               class="mt-1 block w-full rounded-md border-gray-300">
                    </label>
                    <label class="text-sm text-gray-700">
                        Email
                        <input type="email" name="email" value="{{ old('email') }}" required
                               class="mt-1 block w-full rounded-md border-gray-300">
                    </label>
                    <label class="text-sm text-gray-700">
                        Password
                        <input type="password" name="password" required
                               class="mt-1 block w-full rounded-md border-gray-300">
                    </label>
                    <label class="text-sm text-gray-700">
                        Confirm password
                        <input type="password" name="password_confirmation" required
                               class="mt-1 block w-full rounded-md border-gray-300">
                    </label>
                    <fieldset class="sm:col-span-2">
                        <legend class="text-sm font-medium text-gray-700">Roles</legend>
                        <div class="mt-2 flex flex-wrap gap-4">
                            @foreach ($roles as $role)
                                <label class="flex items-center gap-2 text-sm text-gray-700">
                                    <input type="checkbox" name="roles[]" value="{{ $role->name }}"
                                           class="rounded border-gray-300">
                                    {{ $role->name }}
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                    <button type="submit" class="sm:col-span-2 justify-self-start rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white">
                        Create account
                    </button>
                </form>

                <div class="mt-6 overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-3 text-left font-medium text-gray-700">Name</th>
                                <th class="px-4 py-3 text-left font-medium text-gray-700">Email</th>
                                <th class="px-4 py-3 text-left font-medium text-gray-700">Roles</th>
                                <th class="px-4 py-3 text-right font-medium text-gray-700">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($users as $user)
                                <tr>
                                    <td class="px-4 py-3 font-medium text-gray-900">{{ $user->name }}</td>
                                    <td class="px-4 py-3 text-gray-600">{{ $user->email }}</td>
                                    <td class="px-4 py-3 text-gray-600">{{ implode(', ', $user->getRoleNames()->all()) }}</td>
                                    <td class="px-4 py-3">
                                        <details class="text-right">
                                            <summary class="cursor-pointer text-sm font-medium text-indigo-700">Manage</summary>
                                            <form method="POST" action="{{ route('admin.settings.users.update', $user) }}"
                                                  class="mt-3 grid gap-3 text-left">
                                                @csrf
                                                @method('PUT')
                                                <input type="text" name="name" value="{{ $user->name }}" required
                                                       class="rounded-md border-gray-300">
                                                <input type="email" name="email" value="{{ $user->email }}" required
                                                       class="rounded-md border-gray-300">
                                                <input type="password" name="password" placeholder="New password (optional)"
                                                       class="rounded-md border-gray-300">
                                                <input type="password" name="password_confirmation" placeholder="Confirm password"
                                                       class="rounded-md border-gray-300">
                                                <div class="flex flex-wrap gap-3">
                                                    @foreach ($roles as $role)
                                                        <label class="flex items-center gap-2">
                                                            <input type="checkbox" name="roles[]" value="{{ $role->name }}"
                                                                   @checked($user->hasRole($role->name))
                                                                   class="rounded border-gray-300">
                                                            {{ $role->name }}
                                                        </label>
                                                    @endforeach
                                                </div>
                                                <button type="submit" class="justify-self-start rounded-md border border-indigo-700 px-3 py-2 text-sm font-medium text-indigo-700">
                                                    Save
                                                </button>
                                            </form>
                                            @if ($user->hasRole('judge'))
                                                <div class="mt-4 border-t border-gray-200 pt-3 text-left">
                                                    <h4 class="text-sm font-semibold text-gray-900">Judge event assignments</h4>
                                                    @if (! $user->judge)
                                                        <p class="mt-2 text-sm text-amber-800">Save this account to create its judge profile before assigning events.</p>
                                                    @else
                                                        @php
                                                            $assignedEvents = $user->judge->contests->pluck('category.name')->unique()->sort()->values();
                                                        @endphp
                                                        <p class="mt-1 text-xs text-gray-600">
                                                            Assigned in: {{ $assignedEvents->isEmpty() ? 'No events' : $assignedEvents->implode(', ') }}.
                                                            Some configurations or phases may be unassigned.
                                                        </p>
                                                        @if ($events->isEmpty())
                                                            <p class="mt-2 text-sm text-gray-500">No events with contest configurations are available.</p>
                                                        @else
                                                            <form method="POST" action="{{ route('admin.settings.users.events', $user) }}" class="mt-3">
                                                                @csrf
                                                                <label class="block text-sm text-gray-700">
                                                                    Add events
                                                                    <select name="events[]" multiple size="5" required class="mt-1 block w-full rounded-md border-gray-300 text-sm">
                                                                        @foreach ($events as $event)
                                                                            <option value="{{ $event->id }}">{{ $event->name }} · {{ \App\Models\ContestCategory::majorContestGroups()[$event->type] ?? $event->type }}</option>
                                                                        @endforeach
                                                                    </select>
                                                                </label>
                                                                <p class="mt-1 text-xs text-gray-500">
                                                                    Adds existing levels, media and phases; validated or locked phases are skipped.
                                                                    New contests are not automatically assigned by this action. Existing assignments remain.
                                                                </p>
                                                                <button type="submit" class="mt-2 rounded-md border border-indigo-700 px-3 py-2 text-sm font-medium text-indigo-700">
                                                                    Assign events
                                                                </button>
                                                            </form>
                                                        @endif
                                                    @endif
                                                </div>
                                            @endif
                                            @if ($user->id !== auth()->id())
                                                <form method="POST" action="{{ route('admin.settings.users.destroy', $user) }}"
                                                      class="mt-3 text-left"
                                                      onsubmit="return confirm('Delete this user account?')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="text-sm font-medium text-red-700">Delete account</button>
                                                </form>
                                            @endif
                                        </details>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    @if ($users->hasPages())
                        <div class="mt-4">{{ $users->links() }}</div>
                    @endif
                </div>
            </section>

            <section class="overflow-hidden rounded-lg bg-white shadow-sm">
                <div class="border-b border-gray-200 px-6 py-4">
                    <h3 class="font-semibold text-gray-900">Audit log</h3>
                </div>
                <div class="divide-y divide-gray-200">
                    @forelse ($logs as $log)
                        <article class="px-6 py-4">
                            <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                                <p class="font-medium text-gray-900">{{ str_replace('_', ' ', ucfirst($log->action)) }}</p>
                                <time class="text-xs text-gray-500">{{ $log->created_at->toDateTimeString() }}</time>
                            </div>
                            <p class="mt-1 text-sm text-gray-600">
                                {{ $log->model }} · ID {{ $log->model_id }}
                                @if ($log->user)
                                    · {{ $log->user->name }}
                                @endif
                                @if ($log->ip)
                                    · IP {{ $log->ip }}
                                @endif
                            </p>
                        </article>
                    @empty
                        <p class="px-6 py-8 text-sm text-gray-600">No audit entries are recorded.</p>
                    @endforelse
                </div>
                @if ($logs->hasPages())
                    <div class="border-t border-gray-200 px-6 py-4">{{ $logs->links() }}</div>
                @endif
            </section>
        </div>
    </div>
</x-app-layout>
