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
            @if (session('error'))
                <div class="mb-4 rounded-md bg-red-50 p-4 text-sm text-red-800" role="alert">
                    {{ session('error') }}
                </div>
            @endif
            @if ($errors->any())
                <div class="mb-4 rounded-md bg-red-50 p-4 text-sm text-red-800" role="alert">
                    {{ $errors->first() }}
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
                        Workbook headings: Level, Category, Medium, Name, Gender or Sex, Coach, School, Division.
                        Optional headings: Registration ID, School Paper or School Paper Name for non-broadcast entries, and Station Name for broadcast entries.
                    </p>
                    <p class="mt-1 text-xs text-amber-700">
                        In group categories, each row is one learner-contestant with member-level Gender, School, and Role. Coach values from group rows are combined on the team entry. Use the group roster export to round-trip existing member IDs.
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
                    <form method="GET" action="{{ route('admin.registrations.index') }}" class="mt-3 flex flex-col gap-3 sm:flex-row sm:items-end">
                        <div class="flex-1">
                            <label for="contest-search" class="block text-sm font-medium text-gray-700">Filter contests</label>
                            <input id="contest-search" type="search" name="search" value="{{ $search }}"
                                   class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                                   placeholder="Category, level, or medium">
                        </div>
                        <div>
                            <label for="contest-sort" class="block text-sm font-medium text-gray-700">Sort by</label>
                            <select id="contest-sort" name="sort" class="mt-1 block rounded-md border-gray-300 text-sm shadow-sm">
                                @foreach (['category' => 'Category', 'level' => 'Level', 'language' => 'Medium', 'entries' => 'Entries'] as $option => $label)
                                    <option value="{{ $option }}" @selected($sort === $option)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="contest-direction" class="block text-sm font-medium text-gray-700">Order</label>
                            <select id="contest-direction" name="direction" class="mt-1 block rounded-md border-gray-300 text-sm shadow-sm">
                                <option value="asc" @selected($direction === 'asc')>Ascending</option>
                                <option value="desc" @selected($direction === 'desc')>Descending</option>
                            </select>
                        </div>
                        <div>
                            <label for="contest-group-filter" class="block text-sm font-medium text-gray-700">Contest group</label>
                            <select id="contest-group-filter" name="group" class="mt-1 block rounded-md border-gray-300 text-sm shadow-sm">
                                <option value="all" @selected($groupFilter === 'all')>All contest groups</option>
                                @foreach (\App\Models\ContestCategory::majorContestGroups() as $groupType => $groupTitle)
                                    <option value="{{ $groupType }}" @selected($groupFilter === $groupType)>{{ $groupTitle }}</option>
                                @endforeach
                            </select>
                        </div>
                        <button type="submit" class="rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
                            Filter
                        </button>
                        @if ($search !== '' || $groupFilter !== 'all')
                            <a href="{{ route('admin.registrations.index') }}" class="px-2 py-2 text-sm text-gray-600 hover:text-gray-900">Clear</a>
                        @endif
                    </form>
                </div>

                <form method="POST" action="{{ route('admin.registrations.bulk-clear') }}"
                      onsubmit="return confirm('Clear all entries in the selected contests? This cannot be undone.')">
                    @csrf
                    @method('DELETE')
                    <div class="flex flex-col gap-3 border-b border-gray-200 bg-gray-50 px-6 py-3 sm:flex-row sm:items-center sm:justify-between">
                        <label class="flex items-center gap-2 text-sm text-gray-700">
                            <input type="checkbox" id="select-page-contests" class="rounded border-gray-300">
                            Select contests on this page
                        </label>
                        <button type="submit"
                                class="rounded-md border border-red-700 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50">
                            Clear selected contest entries
                        </button>
                    </div>
                    <div class="divide-y divide-gray-200">
                        @php($contestCollection = $contests->getCollection())
                        @foreach (\App\Models\ContestCategory::majorContestGroups() as $groupType => $groupTitle)
                            @php($groupContests = $contestCollection->filter(fn ($contest) => $contest->category->type === $groupType))
                            @if ($groupContests->isNotEmpty())
                                <section>
                                    <h4 class="bg-gray-50 px-6 py-3 text-sm font-semibold text-gray-700">{{ $groupTitle }}</h4>
                                    <div class="divide-y divide-gray-200">
                                        @foreach ($groupContests as $contest)
                                            <article class="flex flex-col gap-3 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
                                                <div class="flex items-start gap-3">
                                                    <input type="checkbox" name="contests[]" value="{{ $contest->id }}"
                                                           class="contest-selection mt-1 rounded border-gray-300"
                                                           aria-label="Select {{ $contest->category->name }} {{ $contest->level }} {{ $contest->language }}">
                                                    <div>
                                                        <h5 class="font-medium text-gray-900">
                                                            {{ $contest->category->name }}
                                                            @if ($groupType === 'school_paper')
                                                                <span class="ml-2 rounded-full bg-violet-100 px-2 py-1 text-xs font-semibold text-violet-800">1 Phase</span>
                                                            @elseif ($groupType === 'individual')
                                                                <span class="ml-2 rounded-full bg-blue-100 px-2 py-1 text-xs font-semibold text-blue-800">3 Phases</span>
                                                            @else
                                                                <span class="ml-2 rounded-full bg-amber-100 px-2 py-1 text-xs font-semibold text-amber-800">1 Phase</span>
                                                            @endif
                                                        </h5>
                                                        <p class="text-sm text-gray-600">
                                                            {{ $contest->level }} / {{ $contest->language }} · {{ $contest->contestants_count }} entries
                                                        </p>
                                                    </div>
                                                </div>
                                                <div class="flex gap-4">
                                                    <a class="text-sm font-medium text-indigo-700 hover:text-indigo-900"
                                                       href="{{ route('admin.registrations.show', $contest) }}">View entries</a>
                                                    <a class="text-sm font-medium text-indigo-700 hover:text-indigo-900"
                                                       href="{{ route('admin.registrations.create', $contest) }}">Register entry</a>
                                                </div>
                                            </article>
                                        @endforeach
                                    </div>
                                </section>
                            @endif
                        @endforeach
                        @if ($contestCollection->isEmpty())
                            <p class="px-6 py-8 text-sm text-gray-600">No contests are configured.</p>
                        @endif
                    </div>
                </form>

                @if ($contests->hasPages())
                    <div class="border-t border-gray-200 px-6 py-4">{{ $contests->links() }}</div>
                @endif
            </div>
        </div>
    </div>
    <script>
        const selectPageContests = document.getElementById('select-page-contests');
        if (selectPageContests) {
            selectPageContests.addEventListener('change', (event) => {
                document.querySelectorAll('.contest-selection').forEach((checkbox) => {
                    checkbox.checked = event.target.checked;
                });
            });
        }
    </script>
</x-app-layout>
