<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800">{{ $activity->name }}</h2></x-slot>
    <div class="py-8"><div class="mx-auto max-w-7xl space-y-4 px-4">
        <a href="{{ route('academy.activities.index') }}" class="text-sm text-indigo-700">All Academy activities</a>
        @if (session('status'))<p class="rounded-md bg-green-50 p-4 text-green-800">{{ session('status') }}</p>@endif
        @if ($errors->any())<div class="rounded-md bg-red-50 p-4 text-red-800"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <section class="rounded-lg bg-white p-6 shadow-sm">
            <h3 class="font-semibold">{{ $activity->name }} @if ($currentId === $activity->id)<span class="text-sm text-gray-600">(current)</span>@endif</h3>
            <p class="mt-2 text-sm">{{ $activity->start_date->format('F j, Y') }} – {{ $activity->end_date->format('F j, Y') }} · {{ $activity->venue }}</p>
            @if ($currentId !== $activity->id)
                <form method="POST" action="{{ route('academy.activities.current', $activity) }}" class="mt-3">@csrf<button class="rounded-md border border-indigo-700 px-3 py-1 text-sm text-indigo-700">Set as current</button></form>
            @endif
            @role('super_admin')
                <a href="{{ route('academy.certificates.activity', $activity) }}" class="mt-3 inline-block rounded-md border border-indigo-700 px-3 py-1 text-sm text-indigo-700">Certificates from attendance</a>
            @endrole
        </section>
        <section class="rounded-lg bg-white p-6 shadow-sm">
            <h3 class="font-semibold">Check daily attendance</h3>
            <p class="mt-2 text-sm text-gray-600">The roster follows current cliniquing selections, their coaches, enrolled TWGs and judges as external resource speakers. Saving marks checked attendees present and unchecked attendees absent for this date, including rows hidden by the table filter. Select all includes the entire roster. Unmarked dates do not qualify for certificates.</p>
            <form method="GET" action="{{ route('academy.activities.show', $activity) }}" class="mt-3 flex flex-wrap items-end gap-3">
                <label class="text-sm">Attendance date<input type="date" name="date" required min="{{ $activity->start_date->toDateString() }}" max="{{ $activity->end_date->toDateString() }}" value="{{ $date }}" class="mt-1 block rounded-md border-gray-300"></label>
                <button class="rounded-md border border-indigo-700 px-3 py-2 text-sm text-indigo-700">View day</button>
                <details class="w-full">
                    <summary class="inline-block cursor-pointer rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white">Choose daily attendance columns</summary>
                    @include('academy.activities.partials.attendance-columns', ['columns' => $dailyColumns])
                    <button type="submit" formaction="{{ route('academy.activities.attendance-sheet', $activity) }}" formtarget="_blank" class="mt-3 rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white">Preview attendance sheet</button>
                </details>
            </form>
            @php
                $restoreMealSelection = old('_meal_selection') === '1';
                $selectedMealParticipants = $restoreMealSelection
                    ? (is_array(old('participants')) ? old('participants') : [])
                    : $rows->pluck('participant_key')->all();
            @endphp
            <form method="POST" action="{{ route('academy.activities.meal-attendance-sheet', $activity) }}" target="_blank" class="mt-3"
                  x-data="{ selected: @js($selectedMealParticipants), all: @js($rows->pluck('participant_key')->all()), mismatch: false }"
                  @submit="if (selected.length !== Number($refs.participantCount.value)) { $event.preventDefault(); mismatch = true; } else { mismatch = false; $refs.participantsJson.value = JSON.stringify(selected); $refs.participantsJson.disabled = false; $el.querySelectorAll('[data-meal-participant]').forEach(input => input.removeAttribute('name')); }">
                @csrf
                <input type="hidden" name="_meal_selection" value="1">
                <input type="hidden" name="participants_json" x-ref="participantsJson" disabled>
                <details @if ($restoreMealSelection) open @endif>
                    <summary class="inline-block cursor-pointer rounded-md border border-indigo-700 px-4 py-2 text-sm font-medium text-indigo-700">Choose meal attendance columns</summary>
                    @include('academy.activities.partials.attendance-columns', ['columns' => $mealColumns, 'selectedColumns' => $restoreMealSelection ? (is_array(old('columns')) ? old('columns') : []) : null])
                    <label class="mt-4 block text-sm font-medium text-gray-700">Number of participants
                        <input type="number" name="participant_count" x-ref="participantCount" min="0" max="{{ $rows->count() }}" required value="{{ $restoreMealSelection ? old('participant_count') : $rows->count() }}" class="mt-1 block w-32 rounded-md border-gray-300">
                    </label>
                    <p hidden :hidden="!mismatch" role="alert" class="mt-2 text-sm text-red-700">Select exactly the number of participants entered.</p>
                    <fieldset class="mt-3">
                        <legend class="text-sm font-medium text-gray-700">Select exactly that many participants</legend>
                        <p class="mt-1 text-sm text-gray-600"><span x-text="selected.length">{{ count($selectedMealParticipants) }}</span> selected. Selection affects only this meal sheet.</p>
                        <div class="mt-2 flex gap-3 text-sm">
                            <button type="button" @click="selected = all.slice()" class="font-medium text-indigo-700">Select all</button>
                            <button type="button" @click="selected = []" class="font-medium text-indigo-700">Clear selection</button>
                        </div>
                        <div class="mt-2 max-h-64 space-y-2 overflow-y-auto rounded-md border border-gray-200 p-3">
                            @forelse ($rows as $row)
                                <label class="block text-sm text-gray-700">
                                    <input type="checkbox" name="participants[]" value="{{ $row['participant_key'] }}" data-meal-participant x-model="selected" @checked(in_array($row['participant_key'], $selectedMealParticipants, true))>
                                    {{ $row['name'] }} — {{ $row['role'] }} · {{ $row['division'] }} · {{ $row['school'] }}
                                </label>
                            @empty
                                <p class="text-sm text-gray-600">No attendees in this activity.</p>
                            @endforelse
                        </div>
                    </fieldset>
                    <button class="mt-3 rounded-md border border-indigo-700 px-4 py-2 text-sm font-medium text-indigo-700">Preview meal attendance sheet</button>
                </details>
            </form>
            <noscript><p class="mt-3 text-sm text-red-800">JavaScript is required to save attendance.</p></noscript>
            <form method="POST" action="{{ route('academy.activities.attendance', $activity) }}" class="mt-4"
                  x-data x-init="$nextTick(() => { $refs.selectAll.checked = $el.querySelectorAll('[data-attendee]').length > 0 &amp;&amp; Array.from($el.querySelectorAll('[data-attendee]')).every(input => input.checked) })"
                  @submit="$refs.selection.value = JSON.stringify(Array.from($el.querySelectorAll('[data-attendee]:checked'), input => input.value)); $refs.enhanced.value = '1'">
                @csrf
                <input type="hidden" name="date" value="{{ $date }}">
                <input type="hidden" name="fingerprint" value="{{ $fingerprint }}">
                <input type="hidden" name="present" value="[]" x-ref="selection">
                <input type="hidden" name="enhanced" value="0" x-ref="enhanced">
                <label class="text-sm font-medium"><input type="checkbox" x-ref="selectAll" @change="$el.form.querySelectorAll('[data-attendee]').forEach(input => input.checked = $el.checked)"> Select all attendees for this day</label>
                <div class="mt-3 overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead><tr><th class="px-3 py-2 text-left">Present</th><th class="px-3 py-2 text-left">Name</th><th class="px-3 py-2 text-left">Role</th><th class="px-3 py-2 text-left">Division / school</th><th class="px-3 py-2 text-left">Saved status</th><th class="px-3 py-2 text-left">Activity roster</th></tr></thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($rows as $row)
                                @php
                                    $status = $statuses->get($row['participant_key']);
                                @endphp
                                <tr>
                                    <td class="px-3 py-2"><input type="checkbox" data-attendee value="{{ $row['participant_key'] }}" aria-label="Present: {{ $row['name'] }}" @checked($status?->present) @change="$refs.selectAll.checked = Array.from($el.form.querySelectorAll('[data-attendee]')).every(input => input.checked)"></td>
                                    <td class="px-3 py-2">{{ $row['name'] }}</td>
                                    <td class="px-3 py-2">{{ $row['role'] }}</td>
                                    <td class="px-3 py-2">{{ $row['division'] }} · {{ $row['school'] }}</td>
                                    <td class="px-3 py-2">{{ $status ? ($status->present ? 'Present' : 'Absent') : 'Not marked' }}</td>
                                    <td class="px-3 py-2"><button type="submit" form="remove-attendee-{{ $loop->index }}" class="text-red-700" onclick="return confirm('Remove this attendee from this activity?')">Remove</button></td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="px-3 py-4 text-gray-600">No attendees in this activity.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <button type="submit" class="mt-4 rounded-md bg-indigo-700 px-4 py-2 text-sm text-white" @disabled($rows->isEmpty())>Save attendance for {{ $date }}</button>
            </form>
            @foreach ($rows as $row)
                <form id="remove-attendee-{{ $loop->index }}" method="POST" action="{{ route('academy.activities.exclude', $activity) }}">@csrf<input type="hidden" name="participant_key" value="{{ $row['participant_key'] }}"></form>
            @endforeach
        </section>
        <section class="rounded-lg bg-white p-6 shadow-sm">
            <h3 class="font-semibold">Removed from this activity</h3>
            <p class="mt-2 text-sm text-gray-600">Removal does not change other activities or the Academy roster. Restoring retains previously recorded attendance if the person remains on the roster.</p>
            <ul class="mt-3 space-y-2">
                @forelse ($exclusions as $exclusion)
                    <li class="flex items-center gap-3 text-sm">{{ $exclusion->participant_name }}
                        <form method="POST" action="{{ route('academy.activities.restore', $activity) }}">@csrf<input type="hidden" name="participant_key" value="{{ $exclusion->participant_key }}"><button class="text-indigo-700">Restore</button></form>
                    </li>
                @empty
                    <li class="text-sm text-gray-600">No attendees removed.</li>
                @endforelse
            </ul>
        </section>
    </div></div>
</x-app-layout>
