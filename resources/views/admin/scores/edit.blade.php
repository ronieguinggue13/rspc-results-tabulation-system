<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Admin Score Entry · {{ $contest->category->name }}
        </h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            @if (session('status'))
                <div class="rounded-md bg-green-50 p-4 text-sm text-green-800">{{ session('status') }}</div>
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

            <form method="POST" action="{{ route('admin.scores.update', $contest) }}"
                  class="space-y-6 rounded-lg bg-white p-6 shadow-sm">
                @csrf
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="text-sm text-gray-700">
                        Judge
                        <select name="judge_id" required class="mt-1 block w-full rounded-md border-gray-300">
                            <option value="">Select judge</option>
                            @foreach ($judges as $judge)
                                <option value="{{ $judge->id }}" @selected(old('judge_id') == $judge->id)>
                                    {{ $judge->name }}
                                </option>
                            @endforeach
                        </select>
                    </label>
                    @if ($contest->category->type === 'individual')
                        <label class="text-sm text-gray-700">
                            Phase
                            <select name="phase" required class="mt-1 block w-full rounded-md border-gray-300">
                                @foreach ($phases as $phaseOption)
                                    <option value="{{ $phaseOption['phase'] }}"
                                            @selected(old('phase') == $phaseOption['phase'])
                                            @disabled(! $phaseOption['available'])>
                                        Phase {{ $phaseOption['phase'] }}@if (! $phaseOption['available']) (previous phase must be verified, or this phase is already verified)@endif
                                    </option>
                                @endforeach
                            </select>
                        </label>
                    @else
                        <p class="self-end rounded-md bg-amber-50 p-3 text-sm text-amber-800">
                            This is a 1-phase group or school-paper contest.
                        </p>
                    @endif
                </div>

                @foreach ($contestants as $contestant)
                    @php
                        $blindCode = $contest->category->type === 'individual'
                            ? $contestant->pen_name
                            : ($contestant->pen_name);
                    @endphp
                    <section class="rounded-md border border-gray-200 p-4" data-contestant-row>
                        <h3 class="font-semibold text-gray-900">{{ $blindCode }}</h3>
                        <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            @foreach ($criteria as $criterion)
                                <label class="text-sm text-gray-700">
                                    {{ $criterion->name }} (0–{{ $criterion->max_points }}, {{ rtrim(rtrim(number_format((float) $criterion->weight_percent, 2, '.', ''), '0'), '.') }}%)
                                    <input type="number"
                                           name="scores[{{ $contestant->id }}][{{ $criterion->id }}]"
                                           value="{{ old("scores.{$contestant->id}.{$criterion->id}") }}"
                                           min="0" max="{{ $criterion->max_points }}" step="0.01"
                                           data-criterion-input
                                           data-max="{{ $criterion->max_points }}"
                                           data-weight="{{ $criterion->weight_percent }}"
                                           class="mt-1 block w-full rounded-md border-gray-300">
                                </label>
                            @endforeach
                        </div>
                        <p class="mt-3 text-right text-sm font-medium text-gray-700">
                            Weighted total: <span data-weighted-total>0.00</span>
                        </p>
                    </section>
                @endforeach

                <div class="flex flex-wrap gap-3">
                    <button type="submit" name="action" value="draft"
                            class="rounded-md border border-indigo-700 px-4 py-2 text-sm font-medium text-indigo-700">
                        Save draft
                    </button>
                    <button type="submit" name="action" value="submit"
                            class="rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white">
                        Submit score sheet
                    </button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
