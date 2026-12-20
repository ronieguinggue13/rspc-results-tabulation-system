<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Reports</h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            <section class="rounded-lg bg-white p-6 shadow-sm" x-data="{ contestType: '' }">
                <h3 class="font-semibold text-gray-900">Official contest results</h3>
                <div class="mt-4"><x-contest-type-filter x-model="contestType" /></div>
                <a href="{{ route('admin.reports.id-cards') }}"
                   class="mt-4 inline-flex rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-800">
                    Open ID Card Printing
                </a>
                <a href="{{ route('admin.reports.masterlists') }}"
                   class="mt-4 ml-2 inline-flex rounded-md border border-indigo-700 px-4 py-2 text-sm font-medium text-indigo-700 hover:bg-indigo-50">
                    Edit Masterlists
                </a>
                <a href="{{ route('admin.reports.top-five') }}" target="_blank"
                   class="mt-4 ml-2 inline-flex rounded-md border border-indigo-700 px-4 py-2 text-sm font-medium text-indigo-700 hover:bg-indigo-50">
                    Print Top 5 Results
                </a>
                <a href="{{ route('admin.reports.memo-ready', ['range' => 'top1']) }}" target="_blank"
                   class="mt-4 ml-2 inline-flex rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-800">
                    Memo-ready Results · Top 1
                </a>
                <a href="{{ route('admin.reports.memo-ready', ['range' => 'top3-5']) }}" target="_blank"
                   class="mt-4 ml-2 inline-flex rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-800">
                    Memo-ready Results · Top 3 Individual / Top 5 Group
                </a>
                <a href="{{ route('admin.reports.memo-ready', ['range' => 'top5']) }}" target="_blank"
                   class="mt-4 ml-2 inline-flex rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-800">
                    Memo-ready Results · Top 5 Both
                </a>
                <a href="{{ route('admin.reports.national-qualifiers') }}"
                   class="mt-4 ml-2 inline-flex rounded-md border border-indigo-700 px-4 py-2 text-sm font-medium text-indigo-700 hover:bg-indigo-50">
                    National Qualifier List
                </a>
                <div class="mt-4 divide-y divide-gray-200">
                    @foreach ($contests as $contest)
                        <article data-contest-type="{{ $contest->category->type }}" x-show="!contestType || contestType === $el.dataset.contestType"
                                 class="flex flex-col gap-3 py-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <p class="font-medium text-gray-900">{{ $contest->category->name }}</p>
                                <p class="text-sm text-gray-600">{{ $contest->level }} / {{ $contest->language }}</p>
                            </div>
                            <div class="flex gap-3 text-sm">
                                <a class="font-medium text-indigo-700" href="{{ route('admin.reports.contest.preview', $contest) }}">Preview</a>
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

            <section class="rounded-lg bg-white p-6 shadow-sm">
                <h3 class="font-semibold text-gray-900">School and school-paper masterlist</h3>
                <p class="mt-1 text-sm text-gray-600">Schools and associated school-paper names from registered entries.</p>
                <div class="mt-4 overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-left text-sm">
                        <thead class="bg-gray-50 text-xs uppercase text-gray-600">
                            <tr>
                                <th class="px-3 py-2">School</th>
                                <th class="px-3 py-2">School paper(s)</th>
                                <th class="px-3 py-2">Participants / entries</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            @forelse ($schoolReport['schools'] as $school)
                                <tr>
                                    <td class="px-3 py-2">{{ $school['school'] }}</td>
                                    <td class="px-3 py-2">{{ $school['school_papers'] === [] ? '—' : implode(', ', $school['school_papers']) }}</td>
                                    <td class="px-3 py-2">{{ $school['entry_count'] }}</td>
                                </tr>
                            @empty
                                <tr><td class="px-3 py-3 text-gray-500" colspan="3">No registered schools found.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="rounded-lg bg-white p-6 shadow-sm">
                <h3 class="font-semibold text-gray-900">School performance by level</h3>
                <p class="mt-1 text-sm text-gray-600">Placement points use published results and the configured first-, second-, and third-place values. School-paper results do not contribute placement points, consistent with overall standings.</p>
                <div class="mt-4 overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-left text-sm">
                        <thead class="bg-gray-50 text-xs uppercase text-gray-600">
                            <tr>
                                <th class="px-3 py-2">School</th>
                                <th class="px-3 py-2">Level</th>
                                <th class="px-3 py-2">Entries</th>
                                <th class="px-3 py-2">1st</th>
                                <th class="px-3 py-2">2nd</th>
                                <th class="px-3 py-2">3rd</th>
                                <th class="px-3 py-2">Points</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            @forelse ($schoolReport['performance'] as $performance)
                                <tr>
                                    <td class="px-3 py-2">{{ $performance['school'] }}</td>
                                    <td class="px-3 py-2">{{ $performance['level'] }}</td>
                                    <td class="px-3 py-2">{{ $performance['entry_count'] }}</td>
                                    <td class="px-3 py-2">{{ $performance['first_places'] }}</td>
                                    <td class="px-3 py-2">{{ $performance['second_places'] }}</td>
                                    <td class="px-3 py-2">{{ $performance['third_places'] }}</td>
                                    <td class="px-3 py-2">{{ number_format($performance['placement_points'], 2) }}</td>
                                </tr>
                            @empty
                                <tr><td class="px-3 py-3 text-gray-500" colspan="7">No school entries found.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="rounded-lg bg-white p-6 shadow-sm">
                <h3 class="font-semibold text-gray-900">Recent print history</h3>
                <p class="mt-1 text-sm text-gray-600">Timestamps record when each printable document was generated.</p>
                <div class="mt-4 overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-left text-sm">
                        <thead class="bg-gray-50 text-xs uppercase text-gray-600">
                            <tr>
                                <th class="px-3 py-2">Document</th>
                                <th class="px-3 py-2">Contest</th>
                                <th class="px-3 py-2">Contest status</th>
                                <th class="px-3 py-2">Generated at</th>
                                <th class="px-3 py-2">Account</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            @forelse ($printLogs as $printLog)
                                <tr>
                                    <td class="px-3 py-2">{{ $printLog->document_type === 'official_results' ? 'Official results' : 'Registration list' }}</td>
                                    <td class="px-3 py-2">{{ $printLog->contest ? $printLog->contest->category->name.' · '.$printLog->contest->level.' · '.$printLog->contest->language : '—' }}</td>
                                    <td class="px-3 py-2">{{ $printLog->contest_status }}</td>
                                    <td class="px-3 py-2">{{ $printLog->generated_at->format('Y-m-d H:i:s T') }}</td>
                                    <td class="px-3 py-2">{{ $printLog->account_name }}</td>
                                </tr>
                            @empty
                                <tr><td class="px-3 py-3 text-gray-500" colspan="5">No print history is available.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </div>
</x-app-layout>
