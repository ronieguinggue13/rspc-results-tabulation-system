<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl">Official Results Preview</h2></x-slot>
    <div class="mx-auto max-w-7xl space-y-6 p-6">
        <h3 class="font-semibold">{{ $contest->category->name }} · {{ $contest->level }} · {{ $contest->language }}</h3>
        <p>Contest status: {{ ucfirst($contest->status) }}. Unpublished results are provisional.</p>
        <p>Announced ranks affect official reports only. Calculated results, standings and automatic qualification remain unchanged. Equal ranks are allowed.</p>
        @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
        @if ($errors->any())<div role="alert">{{ $errors->first() }}</div>@endif
        <div class="flex gap-4">
            <a href="{{ route('admin.reports.contest.pdf', $contest) }}">Download PDF</a>
            <a href="{{ route('admin.reports.contest.xlsx', $contest) }}">Download Excel</a>
            <a href="{{ route('admin.reports.index') }}">Back to reports</a>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead><tr><th>Announced rank</th><th>Division</th><th>Blind code</th><th>Entry / members</th><th>Rank sum / score</th></tr></thead>
                <tbody>
                    @forelse ($results as $result)
                        @php($entry = $result->contestant)
                        <tr class="border-t">
                            <td>{{ $entry->announcedRankOverride?->rank ?? $result->final_rank }}</td>
                            <td>{{ $entry->division->code }}</td>
                            <td>{{ $contest->category->type === 'group' ? ($entry->phaseCodes->firstWhere('phase', 1)?->code ?? $entry->pen_name) : $entry->pen_name }}</td>
                            <td>{{ $entry->full_name }}
                                @if ($contest->category->type === 'group')
                                    @foreach ($entry->teamMembers as $member)<div>{{ $member->name }} — {{ $member->role }}</div>@endforeach
                                @endif
                            </td>
                            <td>{{ $result->rank_sum }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5">No eligible results in the top five.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @role('super_admin')
            <h3 class="font-semibold">Override announced ranks</h3>
            <p>Leave the override empty to use the calculated rank. An override applies to the whole team; it does not renumber other entries.</p>
            @foreach ($allResults as $result)
                @php($entry = $result->contestant)
                <form method="POST" action="{{ route('admin.reports.contest.rank', [$contest, $entry]) }}" class="flex flex-wrap items-center gap-2">
                    @csrf @method('PATCH')
                    <label for="rank-{{ $entry->id }}">{{ $entry->full_name }} (calculated {{ $result->final_rank }})</label>
                    <input id="rank-{{ $entry->id }}" type="number" name="announced_rank" min="1" max="100000" value="{{ $entry->announcedRankOverride?->rank }}" class="w-24 rounded border-gray-300">
                    <button class="rounded border px-3 py-1" type="submit">Save rank</button>
                </form>
            @endforeach
        @endrole
    </div>
</x-app-layout>
