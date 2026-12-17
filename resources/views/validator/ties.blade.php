<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800">Rank-sum tie decisions · {{ $contest->category->name }}</h2></x-slot>
    <div class="py-8"><div class="mx-auto max-w-4xl space-y-4 px-4">
        @if (session('status'))<p class="rounded-md bg-green-50 p-4 text-green-800">{{ session('status') }}</p>@endif
        @if ($errors->any())<div class="rounded-md bg-red-50 p-4 text-red-800"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <p class="text-sm text-gray-600">{{ $contest->level }} / {{ $contest->language }}. Record the judge's decision or the validator's decision. Ranks 1 to 3 must be unique; any remaining entries in the tie share rank 4. A change to scores, assignments, or the tied results invalidates saved decisions.</p>
        @forelse ($ties as $sum => $group)
            @php($start = $results->filter(fn ($result): bool => $result->rank_sum !== null && $result->rank_sum < $sum)->count() + 1)
            <form method="POST" action="{{ route('validator.ties.resolve', [$contest, (int) $sum]) }}" class="space-y-4 rounded-lg bg-white p-6 shadow-sm">
                @csrf
                <h3 class="font-semibold">Rank sum {{ $sum }} · available ranks {{ $start }}–{{ $start + $group->count() - 1 }}</h3>
                @foreach ($group as $result)
                    <label class="block text-sm">
                        {{ $result->contestant->pen_name }}
                        @if ($contest->category->type === 'individual')
                            <span class="text-gray-500">
                                @foreach ($contest->individualPhases() as $phase)
                                    · Phase {{ $phase }} rank {{ $result->contestant->phaseResults->firstWhere('phase', $phase)?->rank ?? '—' }}
                                @endforeach
                            </span>
                        @endif
                        <select name="ranks[{{ $result->contestant_id }}]" required class="ml-3 rounded-md border-gray-300">
                            <option value="">Choose rank</option>
                            @for ($rank = $start; $rank <= min(4, $start + $group->count() - 1); $rank++)
                                <option value="{{ $rank }}" @selected((string) old('ranks.'.$result->contestant_id) === (string) $rank)>{{ $rank }}</option>
                            @endfor
                        </select>
                    </label>
                @endforeach
                <label class="block text-sm">Decision made by
                    <select name="decision_source" required class="mt-1 block rounded-md border-gray-300">
                        <option value="">Choose</option><option value="judge">Judge</option><option value="validator">Validator</option>
                    </select>
                </label>
                <label class="block text-sm">Decision details (include the judge's name when applicable)
                    <textarea name="note" required maxlength="2000" class="mt-1 block w-full rounded-md border-gray-300"></textarea>
                </label>
                <button class="rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white">Save tie decision</button>
            </form>
        @empty
            <p class="rounded-lg bg-white p-6 text-sm text-gray-600">No unresolved rank-sum ties. Recompute or attempt confirmation to check current results.</p>
        @endforelse
        @foreach ($decisions as $decision)
            <section class="rounded-lg bg-white p-6 shadow-sm">
                <h3 class="font-semibold">Saved decision · rank sum {{ $decision->rank_sum }}</h3>
                <p class="mt-1 text-sm">Decision source: {{ ucfirst($decision->decision_source) }} · {{ $decision->note }}</p>
                @foreach ($results->where('rank_sum', $decision->rank_sum) as $result)
                    <p class="mt-1 text-sm">{{ $result->contestant->pen_name }} · Rank {{ $result->final_rank ?? '—' }}</p>
                @endforeach
                @if (! in_array($contest->status, ['locked', 'published'], true))
                    <form method="POST" action="{{ route('validator.ties.reopen', [$contest, $decision->rank_sum]) }}" class="mt-3">
                        @csrf
                        @method('DELETE')
                        <button class="rounded-md border border-amber-700 px-3 py-2 text-sm text-amber-700">Reopen decision</button>
                    </form>
                @endif
            </section>
        @endforeach
    </div></div>
</x-app-layout>
