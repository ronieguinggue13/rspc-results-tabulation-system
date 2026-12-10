<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ $contest->category->name }}
            @if ($phase !== null)
                · Phase {{ $phase }}
            @endif
        </h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            @if ($errors->any())
                <div class="mb-4 rounded-md bg-red-50 p-4 text-sm text-red-800">
                    <ul class="list-disc pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST"
                  action="{{ route('judge.score-sheets.update', ['contest' => $contest, 'phase' => $phase]) }}"
                  class="space-y-6">
                @csrf

                @foreach ($contestants as $contestant)
                    @php
                        $blindCode = $phase === null
                            ? $contestant->pen_name
                            : ($contestant->phaseCodes->first()?->code ?? $contestant->pen_name);
                    @endphp
                    <section class="overflow-hidden rounded-lg bg-white shadow-sm" data-contestant-row>
                        <div class="border-b border-gray-200 px-5 py-4">
                            <h3 class="font-semibold text-gray-900">{{ $blindCode }}</h3>
                        </div>
                        <div class="space-y-4 px-5 py-5">
                            @foreach ($criteria as $criterion)
                                @php
                                    $key = $contestant->id.'-'.$criterion->id;
                                    $existing = $scoreRows->get($key);
                                @endphp
                                <label class="block">
                                    <span class="flex justify-between text-sm text-gray-700">
                                        <span>
                                            {{ $criterion->group_name ? $criterion->group_name.' · ' : '' }}{{ $criterion->name }}
                                            <span class="text-gray-500">({{ rtrim(rtrim(number_format((float) $criterion->weight_percent, 2, '.', ''), '0'), '.') }}%)</span>
                                        </span>
                                        <span>Max {{ rtrim(rtrim(number_format((float) $criterion->max_points, 2, '.', ''), '0'), '.') }}</span>
                                    </span>
                                    <input type="number"
                                           name="scores[{{ $contestant->id }}][{{ $criterion->id }}]"
                                           value="{{ old("scores.{$contestant->id}.{$criterion->id}", $existing?->raw_score) }}"
                                           min="0"
                                           max="{{ $criterion->max_points }}"
                                           step="0.01"
                                           data-criterion-input
                                           data-max="{{ $criterion->max_points }}"
                                           data-weight="{{ $criterion->weight_percent }}"
                                           {{ $sheet?->status === 'submitted' ? 'disabled' : '' }}
                                           class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:max-w-xs">
                                </label>
                            @endforeach
                            <p class="text-right text-sm font-medium text-gray-700">
                                Weighted total: <span data-weighted-total>0.00</span>
                            </p>
                        </div>
                    </section>
                @endforeach

                <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <a href="{{ route('judge.score-sheets.index') }}"
                       class="rounded-md border border-gray-300 px-4 py-2 text-center text-sm font-medium text-gray-700">
                        Back
                    </a>
                    @if ($sheet?->status !== 'submitted')
                        <button type="submit" name="action" value="draft"
                                class="rounded-md border border-indigo-700 px-4 py-2 text-sm font-medium text-indigo-700">
                            Save draft
                        </button>
                        <button type="submit" name="action" value="submit"
                                class="rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-800"
                                onclick="return confirm('Submit this score sheet? It cannot be edited afterward.')">
                            Submit
                        </button>
                    @endif
                </div>
            </form>
        </div>
    </div>

    @push('scripts')
        <script>
            document.querySelectorAll('[data-contestant-row]').forEach((row) => {
                const inputs = row.querySelectorAll('[data-criterion-input]');
                const total = row.querySelector('[data-weighted-total]');

                const recompute = () => {
                    let weighted = 0;

                    inputs.forEach((input) => {
                        const raw = Number(input.value);
                        const max = Number(input.dataset.max);
                        const weight = Number(input.dataset.weight);

                        if (Number.isFinite(raw) && Number.isFinite(max) && max > 0) {
                            weighted += (raw / max) * weight;
                        }
                    });

                    total.textContent = weighted.toFixed(2);
                };

                inputs.forEach((input) => input.addEventListener('input', recompute));
                recompute();
            });
        </script>
    @endpush
</x-app-layout>
