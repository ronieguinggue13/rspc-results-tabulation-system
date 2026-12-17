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

            <div data-code-filter>
            <label class="mb-4 block text-sm font-medium text-gray-700">
                Filter by blind / number code
                <input type="search" data-code-search class="mt-1 block rounded-md border-gray-300 text-sm">
            </label>
            <form method="POST"
                  action="{{ route('judge.score-sheets.update', ['contest' => $contest, 'phase' => $phase]) }}"
                  class="space-y-6">
                @csrf

                @foreach ($contestants as $contestant)
                    @php
                        $codePhase = $phase ?? ($contest->category->type === 'group' ? 1 : null);
                        $blindCode = $codePhase === null
                            ? $contestant->pen_name
                            : ($contestant->phaseCodes->firstWhere('phase', $codePhase)?->code ?? $contestant->pen_name);
                    @endphp
                    <section class="overflow-hidden rounded-lg bg-white shadow-sm" data-contestant-row data-code-row="{{ $blindCode }}">
                        <div class="border-b border-gray-200 px-5 py-4">
                            <h3 class="font-semibold text-gray-900">{{ $blindCode }}</h3>
                        </div>
                        <div class="space-y-4 px-5 py-5">
                            @php
                                $sectionCriteria = $criteria->filter(fn ($criterion) => \App\Support\ScoreComponents::usesPublishingSections($contest, $criterion));
                            @endphp
                            @if ($sectionCriteria->isNotEmpty())
                                <x-score-publishing-sections :contestant="$contestant" :criteria="$sectionCriteria"
                                    :score-rows="$scoreRows" :component-rows="$componentRows" :disabled="$sheet?->status === 'submitted'" />
                            @endif
                            @foreach ($criteria->diff($sectionCriteria) as $criterion)
                                @php
                                    $key = $contestant->id.'-'.$criterion->id;
                                    $existing = $scoreRows->get($key);
                                @endphp
                                <x-score-criterion-input :contest="$contest" :contestant="$contestant" :criterion="$criterion"
                                                         :score="$existing" :component-rows="$componentRows"
                                                         :disabled="$sheet?->status === 'submitted'" />
                            @endforeach
                            <p class="text-right text-sm font-medium text-gray-700">
                                Total score: <span data-score-total>0.00</span>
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
    </div>

</x-app-layout>
