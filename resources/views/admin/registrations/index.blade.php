<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Contest registrations</h2>
            <div class="flex flex-wrap items-center gap-3">
                <a href="{{ route('admin.learners.index') }}"
                   class="rounded-md border border-indigo-700 px-4 py-2 text-sm font-medium text-indigo-700 hover:bg-indigo-50">
                    Learner history dashboard
                </a>
                <form method="GET"
                      action="{{ route('admin.registrations.print-batch') }}"
                      target="_blank"
                      class="flex flex-wrap items-center gap-2">
                    <input type="hidden" name="contest_type" value="individual">
                    <label for="header-individual-print-phase" class="text-sm font-medium text-gray-700">Phase</label>
                    <select id="header-individual-print-phase"
                            name="phase"
                            required
                            class="rounded-md border-gray-300 text-sm shadow-sm">
                        @foreach ([1, 2, 3] as $phaseOption)
                            <option value="{{ $phaseOption }}">Phase {{ $phaseOption }}</option>
                        @endforeach
                    </select>
                    <button type="submit"
                            class="rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-800">
                        Print all individual registration lists
                    </button>
                </form>
            </div>
        </div>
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
                        Optional headings: Registration ID, LRN and Conference Name, School Paper or School Paper Name for non-broadcast entries, and Station Name for broadcast entries.
                    </p>
                    <p class="mt-1 text-xs text-amber-700">
                        In group categories, each row is one learner-contestant with member-level LRN, Gender, School, and Role. Coach values from group rows are combined on the team entry. Use the group roster export to round-trip existing member IDs.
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

                <div id="bulk-registration-print" tabindex="-1" class="border-b border-gray-200 px-6 py-4">
                    <h3 class="text-lg font-semibold text-gray-900">Bulk print individual contest documents</h3>
                    <p class="mt-1 text-sm text-gray-600">Print individual contest registration lists or blind codes for a selected phase. Mobile Journalism has Phase 1 only and is omitted from Phase 2 and 3 batch prints. Registrars can print their assigned contests.</p>
                    <div class="mt-4 grid gap-4 lg:grid-cols-2">
                        <form method="GET" action="{{ route('admin.registrations.print-batch') }}" target="_blank"
                              class="flex flex-wrap items-end gap-3 rounded-md border border-gray-200 p-4">
                            <input type="hidden" name="contest_type" value="individual">
                            <label class="block text-sm font-medium text-gray-700">
                                Phase
                                <select name="phase" required class="mt-1 block rounded-md border-gray-300 text-sm shadow-sm">
                                    @foreach ([1, 2, 3] as $phaseOption)
                                        <option value="{{ $phaseOption }}">Phase {{ $phaseOption }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <button type="submit" class="rounded-md border border-indigo-700 px-4 py-2 text-sm font-medium text-indigo-700 hover:bg-indigo-50">
                                Print all individual registration lists
                            </button>
                        </form>
                        <form method="GET" action="{{ route('admin.registrations.print-individual-blind-codes') }}" target="_blank"
                              class="flex flex-wrap items-end gap-3 rounded-md border border-gray-200 p-4">
                            <label class="block text-sm font-medium text-gray-700">
                                Phase
                                <select name="phase" required class="mt-1 block rounded-md border-gray-300 text-sm shadow-sm">
                                    @foreach ([1, 2, 3] as $phaseOption)
                                        <option value="{{ $phaseOption }}">Phase {{ $phaseOption }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <button type="submit" class="rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-800">
                                Print all individual blind codes
                            </button>
                        </form>
                    </div>
                </div>

                <div class="border-b border-gray-200 px-6 py-4">
                    <h3 class="text-lg font-semibold text-gray-900">Print group registration list by event</h3>
                    <p class="mt-1 text-sm text-gray-600">Print the complete registration list for one group event. Each contest starts on a separate printable page.</p>
                    <form method="GET" action="{{ route('admin.registrations.print-group-blind-codes') }}" target="_blank" class="mt-4">
                        <button type="submit"
                                class="rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-800">
                            Print all group blind codes
                        </button>
                    </form>
                    <div class="mt-4 flex flex-wrap gap-3">
                        @foreach ([
                            'TV Script Writing & Broadcasting' => 'TVSB',
                            'Radio Script Writing & Broadcasting' => 'RSWB',
                            'Online Publishing' => 'OP',
                            'Collaborative Desktop Publishing' => 'CDP',
                        ] as $categoryName => $eventCode)
                            <form method="GET"
                                  action="{{ route('admin.registrations.print-batch') }}"
                                  target="_blank">
                                <input type="hidden" name="contest_type" value="group">
                                <input type="hidden" name="category_name" value="{{ $categoryName }}">
                                <input type="hidden" name="phase" value="1">
                                <button type="submit"
                                        class="rounded-md border border-indigo-700 px-4 py-2 text-sm font-medium text-indigo-700 hover:bg-indigo-50">
                                    Print {{ $eventCode }} registration list
                                </button>
                            </form>
                        @endforeach
                    </div>
                </div>

                <div class="border-b border-gray-200 px-6 py-4">
                    <h3 class="text-lg font-semibold text-gray-900">Print school-paper registration lists</h3>
                    <p class="mt-1 text-sm text-gray-600">Print all school-paper contest registration lists. Registrars can print their assigned contests.</p>
                    <a href="{{ route('admin.registrations.print-batch', ['contest_type' => 'school_paper', 'phase' => 1]) }}"
                       target="_blank"
                       class="mt-4 inline-block rounded-md border border-indigo-700 px-4 py-2 text-sm font-medium text-indigo-700 hover:bg-indigo-50">
                        Print all school-paper registration lists
                    </a>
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
                        <x-contest-type-filter :selected="$contestType" />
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
                        <button type="submit" class="rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
                            Filter
                        </button>
                        @if ($search !== '' || $contestType !== '')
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
                    @forelse ($contests as $contest)
                        <article class="flex flex-col gap-3 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
                            <div class="flex items-start gap-3">
                                <input type="checkbox" name="contests[]" value="{{ $contest->id }}"
                                       class="contest-selection mt-1 rounded border-gray-300"
                                       aria-label="Select {{ $contest->category->name }} {{ $contest->level }} {{ $contest->language }}">
                                <div>
                                <h4 class="font-medium text-gray-900">
                                    {{ $contest->category->name }}
                                    @if ($contest->category->type === 'school_paper')
                                        <span class="ml-2 rounded-full bg-violet-100 px-2 py-1 text-xs font-semibold text-violet-800">
                                            School Paper · 1 Phase
                                        </span>
                                    @elseif ($contest->category->type === 'individual' && count($contest->individualPhases()) > 1)
                                        <span class="ml-2 rounded-full bg-blue-100 px-2 py-1 text-xs font-semibold text-blue-800">
                                            Individual · 3 Phases
                                        </span>
                                    @elseif ($contest->category->type === 'individual')
                                        <span class="ml-2 rounded-full bg-blue-100 px-2 py-1 text-xs font-semibold text-blue-800">
                                            Individual · 1 Phase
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
                        <p class="px-6 py-8 text-sm text-gray-600">No contests match the selected filters.</p>
                    @endforelse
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
