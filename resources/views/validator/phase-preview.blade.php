<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ $contest->category->name }} · Phase {{ $phase }} Score Preview
        </h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-5xl space-y-6 px-4 sm:px-6 lg:px-8">
            <section class="rounded-lg bg-white p-6 shadow-sm" data-code-filter>
                <p class="text-sm text-gray-600">
                    {{ $contest->level }} / {{ $contest->language }}
                </p>
                <p class="mt-2 text-sm text-amber-800">
                    Preliminary preview only. These scores are not saved as tabulated results until you verify this phase.
                </p>
                @foreach ($sheetEncoders as $sheet)
                    <p class="mt-1 text-sm text-gray-600">{{ $sheet['judge'] }} sheet encoders: {{ $sheet['encoders'] === [] ? 'Not recorded' : implode(', ', $sheet['encoders']) }}</p>
                @endforeach
                <label class="mt-4 block text-sm font-medium text-gray-700">
                    Filter by blind / number code
                    <input type="search" data-code-search class="mt-1 block rounded-md border-gray-300 text-sm">
                </label>

                <div class="mt-6 overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-600">Rank</th>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-600">Blind code</th>
                                <th scope="col" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-600">Total score</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 bg-white">
                            @foreach ($previewRows as $row)
                                <tr data-code-row="{{ $row['code'] }}">
                                    <td class="whitespace-nowrap px-4 py-3 text-sm text-gray-900">
                                        {{ $row['is_disqualified'] ? 'DQ' : ($row['rank'] ?? '—') }}
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-sm text-gray-900">{{ $row['code'] }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right text-sm text-gray-900">
                                        {{ $row['total_score'] !== null ? number_format((float) $row['total_score'], 2) : '—' }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            <div class="flex flex-wrap gap-3">
                <a href="{{ route('validator.index') }}"
                   class="rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700">
                    Back to validator dashboard
                </a>
                <form method="POST" action="{{ route('validator.phase.verify', [$contest, $phase]) }}">
                    @csrf
                    <button type="submit"
                            onclick="return confirm('Verify these Phase {{ $phase }} results?')"
                            class="rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white">
                        Verify Phase {{ $phase }} Results
                    </button>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
