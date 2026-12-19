<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $contest->category->name }} · Published Results</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-gray-50 text-gray-900">
    <header class="border-b border-gray-200 bg-white">
        <div class="mx-auto flex max-w-7xl items-center justify-between px-4 py-5 sm:px-6 lg:px-8">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-indigo-700">Regional Schools Press Conference</p>
                <h1 class="mt-1 text-xl font-semibold">{{ $contest->category->name }}</h1>
                <p class="text-sm text-gray-600">{{ $contest->level }} / {{ $contest->language }}</p>
            </div>
            <a href="{{ route('public.results.index') }}" class="text-sm font-medium text-indigo-700 hover:text-indigo-900">All published results</a>
        </div>
    </header>

    <x-page-sections />
    <main data-page-sections-content class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
        <section class="overflow-hidden rounded-lg bg-white shadow-sm">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left font-medium text-gray-700">Rank</th>
                            <th class="px-6 py-3 text-left font-medium text-gray-700">Division</th>
                            <th class="px-6 py-3 text-left font-medium text-gray-700">Blind Code</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($results as $result)
                            <tr>
                                <td class="px-6 py-4 font-semibold">{{ $result->final_rank }}</td>
                                <td class="px-6 py-4">{{ $result->contestant->division->code }}</td>
                                <td class="px-6 py-4 font-medium">{{ $result->contestant->pen_name }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="px-6 py-8 text-center text-gray-600">No ranked results are available.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</body>
</html>
