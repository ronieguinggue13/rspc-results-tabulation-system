<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl">National Qualifier List</h2></x-slot>
    <div class="mx-auto max-w-7xl space-y-4 p-6" data-checkbox-save-group data-checkbox-save-confirm="Apply these removal and restoration changes? Removed entries are also excluded from cliniquing and Academy attendance." data-checkbox-save-refresh-note=" Reload the page to refresh the qualifier and removed-entry lists.">
        <h1 class="print-title">National Qualifier List</h1>
        <p>Includes automatic and manually selected qualifiers. Announced rank overrides affect official reports only, not calculated rankings or qualification. Team ranks apply to every member.</p>
        @role('super_admin')
            <p>Role changes update the team roster and can change special-award eligibility. Leave the rank override empty to use the calculated rank.</p>
            <p class="no-print">Removing an entry also removes it from enhancement cliniquing and Academy attendance. Uncheck it under Removed entries to restore its previous selections when eligible.</p>
        @endrole
        @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
        @if ($errors->any())<div role="alert">{{ $errors->first() }}</div>@endif
        <button type="button" onclick="window.print()">Print</button>
        <a href="{{ route('admin.reports.index') }}">Back to reports</a>
        @role('super_admin')<x-checkbox-save-all />@endrole
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead><tr><th>No.</th><th>Learner</th><th>Role / assigned task</th><th>Division</th><th>School</th><th>Contest</th><th>Level / medium</th><th>Announced rank</th>@role('super_admin')<th class="no-print">Remove</th>@endrole</tr></thead>
                <tbody>
                    @forelse ($learners as $row)
                        @php
                            $entry = $row['entry'];
                            $learner = $row['learner'];
                            $contest = $row['contest'];
                            $result = $row['result'];
                        @endphp
                        <tr class="border-t">
                            <td>{{ $loop->iteration }}</td>
                            <td>{{ $learner->name ?? $learner->full_name }}</td>
                            <td>
                                @if ($learner instanceof \App\Models\TeamMember)
                                    {{ $learner->role ?: '—' }}
                                    @role('super_admin')
                                        <form method="POST" action="{{ route('admin.reports.qualifiers.role', [$contest, $entry, $learner]) }}" onsubmit="return confirm('Update the team roster role? This can change special-award eligibility.')">
                                            @csrf @method('PATCH')
                                            <label for="role-{{ $learner->id }}">Change role</label>
                                            <input id="role-{{ $learner->id }}" name="role" required maxlength="255" value="{{ $learner->role }}" class="w-40 rounded border-gray-300">
                                            <button type="submit" class="rounded border px-2 py-1">Save role</button>
                                        </form>
                                    @endrole
                                @else
                                    —
                                @endif
                            </td>
                            <td>{{ $entry->division->name }}</td>
                            <td>{{ $learner->school ?: $entry->school }}</td>
                            <td>{{ $contest->category->name }}</td>
                            <td>{{ $contest->level }} / {{ $contest->language }}</td>
                            <td>
                                {{ $entry->announcedRankOverride?->rank ?? $result?->final_rank ?? '—' }}
                                @role('super_admin')
                                    @if ($result && ! $result->is_disqualified && $result->final_rank > 0)
                                        <form method="POST" action="{{ route('admin.reports.contest.rank', [$contest, $entry]) }}">
                                            @csrf @method('PATCH')
                                            <label for="qualifier-rank-{{ $loop->index }}">Override</label>
                                            <input id="qualifier-rank-{{ $loop->index }}" name="announced_rank" type="number" min="1" max="100000" value="{{ $entry->announcedRankOverride?->rank }}" class="w-20 rounded border-gray-300">
                                            <button type="submit" class="rounded border px-2 py-1">Save rank</button>
                                        </form>
                                    @endif
                                @endrole
                            </td>
                            @role('super_admin')
                                <td class="no-print">
                                    <form method="POST" action="{{ route('admin.reports.qualifiers.exclusion', ['contest' => $contest, 'contestant' => $entry, 'teamMember' => $learner instanceof \App\Models\TeamMember ? $learner : null]) }}" onsubmit="return confirm('Apply this removal? The entry will also be excluded from cliniquing and Academy attendance.')" data-checkbox-save-form data-checkbox-save-label="{{ $learner->name ?? $learner->full_name }} · {{ $contest->category->name }} · {{ $entry->division->code }}">
                                        @csrf @method('PATCH')
                                        <input type="hidden" name="is_excluded_from_national_qualifiers" value="0">
                                        <label><input type="checkbox" name="is_excluded_from_national_qualifiers" value="1"> Remove {{ $learner->name ?? $learner->full_name }}</label>
                                        <button type="submit" class="rounded border px-2 py-1">Save</button>
                                    </form>
                                </td>
                            @endrole
                        </tr>
                    @empty
                        <tr><td colspan="8">No national qualifiers selected.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @role('super_admin')
            <details class="no-print">
                <summary>Removed entries ({{ $excluded->count() }})</summary>
                <p>Uncheck and save to clear the removal. Eligibility and previous selections still apply.</p>
                @forelse ($excluded as $row)
                    @php
                        $entry = $row['entry'];
                        $learner = $row['learner'];
                        $contest = $row['contest'];
                    @endphp
                    <form method="POST" action="{{ route('admin.reports.qualifiers.exclusion', ['contest' => $contest, 'contestant' => $entry, 'teamMember' => $learner instanceof \App\Models\TeamMember ? $learner : null]) }}" class="my-2 rounded border p-2" data-checkbox-save-form data-checkbox-save-label="{{ $learner->name ?? $learner->full_name }} · {{ $contest->category->name }} · {{ $entry->division->code }}">
                        @csrf @method('PATCH')
                        <span>{{ $learner->name ?? $learner->full_name }} · {{ $entry->division->name }} · {{ $contest->category->name }} · {{ $contest->level }} / {{ $contest->language }}</span>
                        <input type="hidden" name="is_excluded_from_national_qualifiers" value="0">
                        <label><input type="checkbox" name="is_excluded_from_national_qualifiers" value="1" checked> Remove {{ $learner->name ?? $learner->full_name }}</label>
                        <button type="submit" class="rounded border px-2 py-1">Save</button>
                    </form>
                @empty
                    <p>No removed entries.</p>
                @endforelse
            </details>
        @endrole
    </div>
    <style>.print-title { display: none; } @media print { header, nav, button, form, a, .no-print { display: none !important; } .print-title { display: block; } }</style>
</x-app-layout>
