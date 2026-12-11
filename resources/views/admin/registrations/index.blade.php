<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Contest registrations</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            @if (session('status'))
                <div class="mb-4 rounded-md bg-green-50 p-4 text-sm text-green-800" role="status">
                    {{ session('status') }}
                </div>
            @endif

            @if ($report = session('import_report'))
                <section class="mb-6 space-y-4 rounded-lg bg-white p-6 shadow-sm" aria-label="Import report">
                    <div>
                        <h3 class="font-semibold text-gray-900">Import report</h3>
                        <p class="mt-1 text-sm text-gray-600">
                            {{ $report['imported'] }} imported · {{ $report['failed'] }} failed ·
                            {{ $report['rows_processed'] }} non-empty rows processed
                        </p>
                    </div>

                    @if ($report['errors'] !== [])
                        <ul class="space-y-1 text-sm text-red-800">
                            @foreach ($report['errors'] as $error)
                                <li>Sheet {{ $error['sheet'] }}, row {{ $error['row'] ?? '—' }}: {{ $error['message'] }}</li>
                            @endforeach
                        </ul>
                        @if ($report['failed'] > count($report['errors']))
                            <p class="text-xs text-gray-500">Showing the first {{ count($report['errors']) }} row errors.</p>
                        @endif
                    @endif

                    @if ($report['warnings'] !== [])
                        <ul class="space-y-1 text-sm text-amber-800">
                            @foreach ($report['warnings'] as $warning)
                                <li>Sheet {{ $warning['sheet'] }}, row {{ $warning['row'] }}: {{ $warning['message'] }}</li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endif

            <div class="overflow-hidden rounded-lg bg-white shadow-sm">
                <div class="border-b border-gray-200 px-6 py-5">
                    <h3 class="text-lg font-semibold text-gray-900">Import Enclosure 1A</h3>
                    <p class="mt-1 text-sm text-gray-600">
                        Workbook headings: Level, Category, Medium, Name, Gender, Coach, School, Division.
                        Individual and group contests are supported; school-paper entries must be registered separately.
                    </p>
                    <p class="mt-1 text-xs text-amber-700">
                        Group rows are imported as team entries without roster members; add rosters before tabulation.
                    </p>
                    <form method="POST" action="{{ route('admin.registrations.import') }}" enctype="multipart/form-data" class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-end">
                        @csrf
                        <div class="flex-1">
                            <label for="import-file" class="block text-sm font-medium text-gray-700">Excel workbook (.xlsx or .xls)</label>
                            <input id="import-file" type="file" name="file" accept=".xlsx,.xls" required
                                   class="mt-1 block w-full text-sm text-gray-700 file:mr-4 file:rounded-md file:border-0 file:bg-gray-100 file:px-4 file:py-2 file:text-sm file:font-medium">
                            @error('file')
                                <p class="mt-1 text-sm text-red-700">{{ $message }}</p>
                            @enderror
                        </div>
                        <button type="submit" class="rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-800">
                            Import workbook
                        </button>
                    </form>
                </div>

                <div class="border-b border-gray-200 px-6 py-4">
                    <h3 class="text-lg font-semibold text-gray-900">Select a contest</h3>
                </div>

                <div class="divide-y divide-gray-200">
                    @forelse ($contests as $contest)
                        <article class="flex flex-col gap-3 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <h4 class="font-medium text-gray-900">
                                    {{ $contest->category->name }}
                                    @if ($contest->category->type === 'school_paper')
                                        <span class="ml-2 rounded-full bg-violet-100 px-2 py-1 text-xs font-semibold text-violet-800">
                                            School Paper · 1 Phase
                                        </span>
                                    @elseif ($contest->category->type === 'individual')
                                        <span class="ml-2 rounded-full bg-blue-100 px-2 py-1 text-xs font-semibold text-blue-800">
                                            Individual · 3 Phases
                                        </span>
                                    @else
                                        <span class="ml-2 rounded-full bg-amber-100 px-2 py-1 text-xs font-semibold text-amber-800">
                                            Group · 1 Phase
                                        </span>
                                    @endif
                                </h4>
                                <p class="text-sm text-gray-600">
                                    {{ $contest->level }} / {{ $contest->language }} · {{ $contest->contestants_count }} entries
                                </p>
                            </div>
                            <div class="flex gap-4">
                                <a class="text-sm font-medium text-indigo-700 hover:text-indigo-900"
                                   href="{{ route('admin.registrations.show', $contest) }}">
                                    View entries
                                </a>
                                <a class="text-sm font-medium text-indigo-700 hover:text-indigo-900"
                                   href="{{ route('admin.registrations.create', $contest) }}">
                                    Register entry
                                </a>
                            </div>
                        </article>
                    @empty
                        <p class="px-6 py-8 text-sm text-gray-600">No contests are configured.</p>
                    @endforelse
                </div>

                @if ($contests->hasPages())
                    <div class="border-t border-gray-200 px-6 py-4">{{ $contests->links() }}</div>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
