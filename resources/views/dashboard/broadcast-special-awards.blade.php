<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ ! empty($publishing) ? 'Publishing Special Awards Dashboard' : 'Broadcast Special Awards Dashboard' }}</h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            @if (session('status'))
                <div class="rounded-md bg-green-50 p-4 text-sm text-green-800">{{ session('status') }}</div>
            @endif
            @if ($errors->any())
                <div class="rounded-md bg-red-50 p-4 text-sm text-red-800">
                    <ul class="list-disc pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
            <a href="{{ route(! empty($publishing) ? 'dashboards.publishing-special-awards.print' : 'dashboards.broadcast-special-awards.print') }}" target="_blank" rel="noopener"
               class="inline-flex rounded-md border border-indigo-700 bg-white px-4 py-2 text-sm font-medium text-indigo-700">Print special awards</a>
            <div class="rounded-lg bg-white p-5 text-sm text-gray-600 shadow-sm">
                @if (! empty($publishing))
                Awards use the sum of submitted judges' ranks for the named criterion, separately per contest. Configure the exact named criterion to make an award available; general rubric scores are not substituted.
                @else
                Top 12 awards are ranked separately for each contest configuration. Anchor, News Presenter, and Reporter awards
                use each member's individual scores and require uniquely numbered roles and scores from every submitted, assigned judge sheet;
                older combined scores remain team-level only. Other individual awards use the matching role and team score.
                For the combined ranking, each judge compares individual scores as percentages of their respective criterion maximums; only its top 5 qualify automatically.
                Overall production includes production and delivery/presentation criteria. TV Best Director follows the final team rank.
                @endif
            </div>
            @forelse ($contestAwards as $contestAward)
                @php($contest = $contestAward['contest'])
                <section class="space-y-4 rounded-lg bg-white p-5 shadow-sm">
                    <div class="border-b border-gray-200 pb-4">
                        <h3 class="text-lg font-semibold text-gray-900">{{ $contest->category->name }}</h3>
                        <p class="mt-1 text-sm text-gray-600">
                            {{ $contest->level ?: 'All levels' }} · {{ $contest->language ?: 'All media' }}
                        </p>
                    </div>

                    <div class="grid gap-4 lg:grid-cols-2">
                        @foreach ($contestAward['awards'] as $award)
                            @php($publication = $contest->specialAwardPublications->firstWhere('award_title', $award['title']))
                            <article class="overflow-hidden rounded-md border border-gray-200">
                                <div class="bg-gray-50 px-4 py-3">
                                    <h4 class="font-semibold text-gray-900">{{ $award['display_title'] ?? $award['title'] }}</h4>
                                    <p class="mt-1 text-xs text-gray-600">{{ $award['scope'] }} · {{ $award['metric_label'] }}</p>
                                    <p class="mt-1 text-xs text-gray-600">
                                        {{ $publication ? ($publication->public_access ? 'Published · Public access open' : 'Published · Presenter only') : 'Not published' }}
                                    </p>
                                    @if ($publication)
                                        <p class="mt-1 text-xs text-gray-500">The published results are a snapshot. Unpublish and publish again to refresh them.</p>
                                    @endif
                                    @role('super_admin|RTWG_admin')
                                        <div class="mt-2 flex flex-wrap gap-2">
                                            @if (! $publication)
                                                @if (in_array($contest->status, ['locked', 'published'], true) && $award['configured'] && $award['entries'] !== [])
                                                    <form method="POST" action="{{ route('admin.special-awards.publication', $contest) }}">
                                                        @csrf
                                                        <input type="hidden" name="award_title" value="{{ $award['title'] }}">
                                                        <input type="hidden" name="action" value="publish">
                                                        <input type="hidden" name="confirmed" value="1">
                                                        <button type="submit" onclick="return confirm('Publish this award to presenters? Public access remains closed.')" class="rounded-md bg-indigo-700 px-3 py-1 text-xs font-medium text-white">Publish to presenters</button>
                                                    </form>
                                                @else
                                                    <span class="text-xs text-gray-500">A locked contest and eligible award entries are required to publish.</span>
                                                @endif
                                            @else
                                                <form method="POST" action="{{ route('admin.special-awards.publication', $contest) }}">
                                                    @csrf
                                                    <input type="hidden" name="award_title" value="{{ $award['title'] }}">
                                                    <input type="hidden" name="action" value="{{ $publication->public_access ? 'close' : 'open' }}">
                                                    <input type="hidden" name="confirmed" value="1">
                                                    <button type="submit" onclick="return confirm('Change public access for this award?')" class="rounded-md border border-indigo-700 px-3 py-1 text-xs font-medium text-indigo-700">{{ $publication->public_access ? 'Close public access' : 'Open public access' }}</button>
                                                </form>
                                                <form method="POST" action="{{ route('admin.special-awards.publication', $contest) }}">
                                                    @csrf
                                                    <input type="hidden" name="award_title" value="{{ $award['title'] }}">
                                                    <input type="hidden" name="action" value="unpublish">
                                                    <input type="hidden" name="confirmed" value="1">
                                                    <button type="submit" onclick="return confirm('Unpublish this award?')" class="rounded-md border border-red-700 px-3 py-1 text-xs font-medium text-red-700">Unpublish</button>
                                                </form>
                                            @endif
                                        </div>
                                    @endrole
                                </div>
                                @if ($award['provisional'] ?? false)
                                    <p class="px-4 pt-3 text-sm text-amber-800">Provisional: some assigned judges have not submitted or some candidates have incomplete scores. Only candidates scored by all submitted judges are ranked.</p>
                                @endif
                                @if (! $award['configured'])
                                    <p class="px-4 py-4 text-sm text-amber-800">
                                        The matching rubric criterion or group is not configured for this contest.@if ($award['criterion_name']) Required: {{ $award['criterion_name'] }}.@endif
                                    </p>
                                @elseif ($award['entries'] === [])
                                    <p class="px-4 py-4 text-sm text-gray-500">
                                        No eligible entries yet. The required score sheets must be submitted, and individual candidates need a matching role/task.
                                    </p>
                                @else
                                    <div class="overflow-x-auto">
                                        <table class="min-w-full divide-y divide-gray-200 text-left text-sm">
                                            <thead class="text-xs uppercase text-gray-500">
                                                <tr>
                                                    <th class="px-3 py-2">Top</th>
                                                    <th class="px-3 py-2">Blind code</th>
                                                    <th class="px-3 py-2">{{ $award['scope'] === 'Team' ? 'Team' : 'Learner-contestant' }}</th>
                                                    @if ($award['scope'] !== 'Team')
                                                        <th class="px-3 py-2">Team</th>
                                                        <th class="px-3 py-2">Role / task</th>
                                                    @endif
                                                    <th class="px-3 py-2">School</th>
                                                    <th class="px-3 py-2">Division</th>
                                                    <th class="px-3 py-2">{{ $award['metric_label'] }}</th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-gray-100">
                                                @foreach ($award['entries'] as $entry)
                                                    <tr>
                                                        <td class="px-3 py-2 font-semibold">{{ $entry['award_rank'] }}</td>
                                                        <td class="px-3 py-2">{{ $entry['blind_code'] }}</td>
                                                        <td class="px-3 py-2 font-medium text-gray-900">{{ $entry['name'] }}</td>
                                                        @if ($award['scope'] !== 'Team')
                                                            <td class="px-3 py-2">{{ $entry['team_name'] }}</td>
                                                            <td class="px-3 py-2">{{ $entry['role'] }}</td>
                                                        @endif
                                                        <td class="px-3 py-2">{{ $entry['school'] ?: '—' }}</td>
                                                        <td class="px-3 py-2">
                                                            {{ $entry['division'] }}
                                                            @if ($entry['team_schools'] !== [])
                                                                <div class="mt-1 text-xs text-gray-500">Composite schools: {{ implode(', ', $entry['team_schools']) }}</div>
                                                            @endif
                                                            @if (isset($entry['breakdown']))
                                                                <details class="mt-2">
                                                                    <summary class="inline-flex cursor-pointer rounded-md border border-indigo-700 bg-white px-2 py-1 text-xs font-medium text-indigo-700" aria-label="View overall production breakdown for {{ $entry['division'] }}, {{ $entry['team_name'] }}">View breakdown</summary>
                                                                    <div class="mt-2 min-w-48 text-xs text-gray-700">
                                                                        @foreach ($entry['breakdown'] as $judge)
                                                                            <p class="mt-2 font-semibold">{{ $judge['judge'] }} · Rank {{ $judge['rank'] }}</p>
                                                                            <dl>
                                                                                @foreach ($judge['criteria'] as $item)
                                                                                    <div class="flex justify-between gap-3">
                                                                                        <dt>{{ $item['criterion'] }}</dt>
                                                                                        <dd>{{ number_format($item['score'], 2) }}</dd>
                                                                                    </div>
                                                                                @endforeach
                                                                            </dl>
                                                                            <p class="font-semibold">Subtotal: {{ number_format($judge['subtotal'], 2) }}</p>
                                                                        @endforeach
                                                                        <p class="mt-2 font-semibold">Rank sum: {{ $entry['metric_value'] }}</p>
                                                                    </div>
                                                                </details>
                                                            @endif
                                                        </td>
                                                        <td class="px-3 py-2">
                                                            {{ in_array($award['metric_label'], ['Final team rank', 'Rank sum'], true)
                                                                ? (int) $entry['metric_value']
                                                                : number_format((float) $entry['metric_value'], 2) }}
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                @endif
                            </article>
                        @endforeach
                    </div>
                </section>
            @empty
                <div class="rounded-lg bg-white p-6 text-sm text-gray-600 shadow-sm">
                    No {{ ! empty($publishing) ? 'publishing' : 'radio or TV broadcasting' }} contest configurations have been created.
                </div>
            @endforelse
        </div>
    </div>
</x-app-layout>
