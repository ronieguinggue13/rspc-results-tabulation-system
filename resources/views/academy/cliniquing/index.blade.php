<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800">Enhancement cliniquing selections</h2></x-slot>
    <div class="py-8"><div class="mx-auto max-w-4xl space-y-4 px-4">
        <a href="{{ route('academy.index') }}" class="text-sm text-indigo-700">Caraga Regional Journalism Academy</a>
        @if (session('status'))<p class="rounded-md bg-green-50 p-4 text-green-800">{{ session('status') }}</p>@endif
        @if ($errors->any())<div class="rounded-md bg-red-50 p-4 text-red-800"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <form method="GET" class="rounded-lg bg-white p-4">
            <label class="block text-sm">Contest
                <select name="contest_id" required class="mt-1 block w-full rounded-md border-gray-300">
                    <option value="">Select a contest</option>
                    @foreach ($contests as $option)
                        <option value="{{ $option->id }}" @selected($contest?->id === $option->id)>{{ $option->category->name }} · {{ $option->level }} · {{ $option->language }}</option>
                    @endforeach
                </select>
            </label>
            <button class="mt-3 rounded-md bg-indigo-700 px-4 py-2 text-sm text-white">Show learners</button>
        </form>
        @if ($contest)
            <section class="space-y-3 rounded-lg bg-white p-6" data-checkbox-save-group>
                <p class="text-sm text-gray-600">Save individual learners or all changed checkboxes together. Automatic selections remain included. NSPC placer and Academy alumni markers do not change enrollment.</p>
                <x-checkbox-save-all />
                @forelse ($contest->finalResults as $result)
                    @php
                        $entry = $result->contestant;
                        $learners = $contest->category->type === 'group' ? $entry->teamMembers : collect([$entry]);
                    @endphp
                    @foreach ($learners as $learner)
                        @php
                            $isAutomatic = $contest->category->type === 'individual'
                                ? isset($automaticSelections['contestants'][$contest->id][$learner->id])
                                : isset($automaticSelections['team_members'][$contest->id][$learner->id]);
                        @endphp
                        <form method="POST" action="{{ route('academy.cliniquing.update', ['contest' => $contest, 'contestant' => $entry, 'teamMember' => $contest->category->type === 'group' ? $learner : null]) }}" class="flex flex-wrap items-center gap-4 rounded-md border p-3 text-sm" data-checkbox-save-form data-checkbox-save-label="{{ $learner->name ?? $learner->full_name }} · {{ $entry->division->code }}">
                            @csrf
                            @method('PATCH')
                            <span class="font-medium">{{ $learner->name ?? $learner->full_name }} · {{ $entry->division->code }} · Rank {{ $result->final_rank }}</span>
                            @if ($learner->is_excluded_from_national_qualifiers)
                                <span class="text-xs text-amber-700">Removed by a super administrator; restore on the national qualifier list to change selections.</span>
                            @elseif ($isAutomatic)
                                <span class="text-xs text-green-700">Automatically included</span>
                            @else
                                <input type="hidden" name="is_in_enhancement_cliniquing" value="0">
                                <label><input type="checkbox" name="is_in_enhancement_cliniquing" value="1" @checked($learner->is_in_enhancement_cliniquing)> Enhancement cliniquing</label>
                                <button class="rounded-md bg-indigo-700 px-3 py-2 text-white">Save</button>
                            @endif
                        </form>
                        @if (! $learner->is_excluded_from_national_qualifiers && ($isAutomatic || $learner->is_in_enhancement_cliniquing))
                            @php($participantKey = \App\Services\AcademyAttendanceService::learnerKey($learner))
                            @include('academy.learner-flags', [
                                'participantKey' => $participantKey,
                                'learnerFlag' => $learnerFlags->get($participantKey),
                                'learnerLabel' => $learner->name ?? $learner->full_name,
                            ])
                        @endif
                    @endforeach
                @empty
                    <p class="text-sm text-gray-600">No ranked eligible learners are available.</p>
                @endforelse
            </section>
        @endif
    </div></div>
</x-app-layout>
