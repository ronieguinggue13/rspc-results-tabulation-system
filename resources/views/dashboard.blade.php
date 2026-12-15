<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Dashboard') }}
        </h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            @if ($is_judge_view)
                <p class="text-sm text-gray-600">
                    Showing only contests and phases assigned to you.
                </p>
            @endif

            <section aria-label="Conference overview" class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ([
                    'Contests' => $summary['contest_count'],
                    'Judge sheets scored' => $summary['completed_sheets'].' / '.$summary['assigned_sheets'],
                    'Locked contests' => $summary['locked_contests'],
                ] as $label => $value)
                    <article class="rounded-lg bg-white p-5 shadow-sm">
                        <h3 class="text-sm font-medium text-gray-500">{{ $label }}</h3>
                        <p class="mt-2 text-2xl font-semibold text-gray-900">{{ $value }}</p>
                    </article>
                @endforeach

                @unless ($is_judge_view)
                    <article class="rounded-lg bg-white p-5 shadow-sm">
                        <h3 class="text-sm font-medium text-gray-500">Pending ties</h3>
                        <p class="mt-2 text-2xl font-semibold text-gray-900">{{ $summary['pending_ties'] }}</p>
                    </article>
                @endunless
            </section>

            <section class="overflow-hidden rounded-lg bg-white shadow-sm" x-data="{ contestType: '' }">
                <div class="border-b border-gray-200 px-6 py-4">
                    <h3 class="text-lg font-semibold text-gray-900">Contest progress</h3>
                    <p class="mt-1 text-sm text-gray-600">Judge sheets scored are submitted sheets.</p>
                    <x-contest-type-filter x-model="contestType" />
                </div>

                @if (count($contests) > 0)
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wide text-gray-500">Contest</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wide text-gray-500">Level / language</th>
                                    @if ($is_judge_view)
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wide text-gray-500">Assigned phases</th>
                                    @endif
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wide text-gray-500">Judge sheets</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wide text-gray-500">Status</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wide text-gray-500">Progress</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 bg-white">
                                @foreach ($contests as $contest)
                                    <tr data-contest-type="{{ $contest['category_type'] }}" x-show="!contestType || contestType === $el.dataset.contestType">
                                        <td class="whitespace-nowrap px-6 py-4 text-sm font-medium text-gray-900">
                                            {{ $contest['category'] }}
                                            @if ($contest['category_type'] === 'school_paper')
                                                <span class="ml-2 rounded-full bg-violet-100 px-2 py-1 text-xs font-semibold text-violet-800">
                                                    School Paper
                                                </span>
                                            @endif
                                        </td>
                                        <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600">
                                            {{ $contest['level'] }} / {{ $contest['language'] }}
                                            @if ($contest['category_type'] === 'school_paper')
                                                · 1 phase
                                            @endif
                                        </td>
                                        @if ($is_judge_view)
                                            <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600">{{ implode(', ', $contest['assigned_phases']) }}</td>
                                        @endif
                                        <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600">
                                            {{ $contest['completed_sheets'] }} / {{ $contest['assigned_sheets'] }}
                                        </td>
                                        <td class="whitespace-nowrap px-6 py-4 text-sm capitalize text-gray-600">{{ $contest['status'] }}</td>
                                        <td class="px-6 py-4 text-sm text-gray-600">
                                            {{ $contest['progress_percent'] === null ? 'No assigned sheets' : $contest['progress_percent'].'% scored' }}
                                            <details class="mt-2">
                                                <summary class="cursor-pointer font-medium text-indigo-700">View progress charts</summary>
                                                <div class="mt-3 min-w-72">
                                                    <x-judge-sheet-progress :progress="$contest['sheet_progress']" />
                                                </div>
                                            </details>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <p class="px-6 py-8 text-sm text-gray-600">
                        No contests are available for your account.
                    </p>
                @endif
            </section>
        </div>
    </div>
</x-app-layout>
