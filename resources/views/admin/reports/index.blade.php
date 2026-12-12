<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Reports</h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            <section class="rounded-lg bg-white p-6 shadow-sm">
                <h3 class="font-semibold text-gray-900">Official contest results</h3>
                <a href="{{ route('admin.reports.id-cards') }}"
                   class="mt-4 inline-flex rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-800">
                    Open ID Card Printing
                </a>
                <div class="mt-4 divide-y divide-gray-200">
                    @foreach ($contests as $contest)
                        <article class="flex flex-col gap-3 py-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <p class="font-medium text-gray-900">{{ $contest->category->name }}</p>
                                <p class="text-sm text-gray-600">{{ $contest->level }} / {{ $contest->language }}</p>
                            </div>
                            <div class="flex gap-3 text-sm">
                                <a class="font-medium text-indigo-700" href="{{ route('admin.reports.contest.pdf', $contest) }}">PDF</a>
                                <a class="font-medium text-indigo-700" href="{{ route('admin.reports.contest.xlsx', $contest) }}">Excel</a>
                                <a class="font-medium text-indigo-700" target="_blank"
                                   href="{{ route('admin.reports.id-cards', ['contest_id' => $contest->id]) }}">Learner & Coach ID Cards</a>
                            </div>
                        </article>
                    @endforeach
                </div>
            </section>

            <section class="rounded-lg bg-white p-6 shadow-sm">
                <h3 class="font-semibold text-gray-900">Division and overall reports</h3>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    @foreach ($divisions as $division)
                        <article class="rounded-md border border-gray-200 p-4">
                            <p class="font-medium text-gray-900">{{ $division->code }} · {{ $division->name }}</p>
                            <div class="mt-2 flex gap-3 text-sm">
                                <a class="font-medium text-indigo-700" href="{{ route('admin.reports.division.pdf', $division) }}">PDF</a>
                                <a class="font-medium text-indigo-700" href="{{ route('admin.reports.division.xlsx', $division) }}">Excel</a>
                            </div>
                        </article>
                    @endforeach
                </div>
                <div class="mt-6 flex flex-wrap gap-3">
                    <a href="{{ route('admin.reports.id-cards') }}" target="_blank"
                       class="rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white">
                        RTWG, Proctor & Officials ID Cards
                    </a>
                    <a href="{{ route('admin.reports.standings.pdf') }}" class="rounded-md border border-indigo-700 px-4 py-2 text-sm font-medium text-indigo-700">Overall standings PDF</a>
                    <a href="{{ route('admin.reports.standings.xlsx') }}" class="rounded-md border border-indigo-700 px-4 py-2 text-sm font-medium text-indigo-700">Overall standings Excel</a>
                    <a href="{{ route('admin.reports.certificates.pdf') }}" class="rounded-md border border-indigo-700 px-4 py-2 text-sm font-medium text-indigo-700">Certificates list PDF</a>
                    <a href="{{ route('admin.reports.certificates.xlsx') }}" class="rounded-md border border-indigo-700 px-4 py-2 text-sm font-medium text-indigo-700">Certificates list Excel</a>
                </div>
            </section>
        </div>
    </div>
</x-app-layout>
