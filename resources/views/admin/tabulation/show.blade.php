<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Tabulation · {{ $contest->category->name }}
        </h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-full px-4 sm:px-6 lg:px-8">
            @if (session('status'))
                <div class="mb-4 rounded-md bg-green-50 p-4 text-sm text-green-800" role="status">
                    {{ session('status') }}
                </div>
            @endif

            @if ($errors->any())
                <div class="mb-4 rounded-md bg-red-50 p-4 text-sm text-red-800">
                    <ul class="list-disc pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-gray-600">
                    {{ $contest->level }} / {{ $contest->language }} ·
                    {{ $submittedSheets }} submitted judge sheet(s) · Status: <strong>{{ ucfirst($contest->status) }}</strong>
                </p>
                @if (! in_array($contest->status, ['locked', 'published'], true))
                    <div class="flex gap-3">
                        <form method="POST" action="{{ route('admin.tabulation.recompute-now', $contest) }}">
                            @csrf
                            <button type="submit" class="rounded-md border border-indigo-700 px-4 py-2 text-sm font-medium text-indigo-700">
                                Recompute now
                            </button>
                        </form>
                        <form method="POST" action="{{ route('admin.tabulation.recompute', $contest) }}">
                            @csrf
                            <button type="submit" class="rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white">
                                Queue recompute
                            </button>
                        </form>
                    </div>
                @endif
            </div>

            <div class="mb-6 rounded-lg bg-white p-4 shadow-sm">
                <h3 class="text-sm font-semibold text-gray-900">Contest status</h3>
                <div class="mt-3 flex flex-wrap gap-3">
                    @if (in_array($contest->status, ['draft', 'ongoing'], true))
                        <form method="POST" action="{{ route('admin.contest.status', $contest) }}">
                            @csrf
                            <input type="hidden" name="action" value="lock">
                            <input type="hidden" name="confirmed" value="1">
                            <button type="submit"
                                    onclick="return confirm('Lock this contest? Judge and registration changes will be blocked.')"
                                    class="rounded-md border border-red-700 px-4 py-2 text-sm font-medium text-red-700">
                                Lock contest
                            </button>
                        </form>
                    @endif
                    @if (in_array($contest->status, ['locked', 'published'], true))
                        <form method="POST" action="{{ route('admin.contest.status', $contest) }}">
                            @csrf
                            <input type="hidden" name="action" value="unlock">
                            <input type="hidden" name="confirmed" value="1">
                            <button type="submit"
                                    onclick="return confirm('Unlock this contest? This will reopen editing.')"
                                    class="rounded-md border border-amber-700 px-4 py-2 text-sm font-medium text-amber-700">
                                Unlock contest
                            </button>
                        </form>
                    @endif
                    @if ($contest->status === 'locked')
                        <form method="POST" action="{{ route('admin.contest.status', $contest) }}">
                            @csrf
                            <input type="hidden" name="action" value="publish">
                            <input type="hidden" name="confirmed" value="1">
                            <button type="submit"
                                    onclick="return confirm('Publish this contest for the presenter team? Public access remains closed.')"
                                    class="rounded-md bg-green-700 px-4 py-2 text-sm font-medium text-white">
                                Publish contest
                            </button>
                        </form>
                    @endif
                </div>
                @if ($contest->status === 'published')
                    <div class="mt-4 border-t border-gray-200 pt-4">
                        <p class="text-sm text-gray-700">
                            Public results access: <strong>{{ $contest->public_results_open ? 'Open' : 'Closed' }}</strong>.
                            Presenter accounts can view published results regardless of this setting.
                        </p>
                        <form method="POST" action="{{ route('admin.contest.public-results', $contest) }}" class="mt-3">
                            @csrf
                            <input type="hidden" name="action" value="{{ $contest->public_results_open ? 'close' : 'open' }}">
                            <input type="hidden" name="confirmed" value="1">
                            <button type="submit"
                                    onclick="return confirm('{{ $contest->public_results_open ? 'Close public access to these results?' : 'Open these results to the public?' }}')"
                                    class="rounded-md border border-indigo-700 px-4 py-2 text-sm font-medium text-indigo-700">
                                {{ $contest->public_results_open ? 'Close public results' : 'Open public results' }}
                            </button>
                        </form>
                    </div>
                @endif
            </div>

            @if ($contest->category->individualPhases() === [1, 2, 3])
                <section class="mb-6 rounded-lg bg-white p-4 shadow-sm">
                    <h3 class="font-semibold text-gray-900">Final ranking phases</h3>
                    <p class="mt-1 text-sm text-gray-600">
                        {{ $contest->exclude_phase_three ? 'Using Phases 1 and 2 only; Phase 3 scores and verification are not required.' : 'Using Phases 1, 2, and 3.' }}
                        Changing this clears the saved final ranking, points, and tie decisions; Phase 3 data is preserved.
                    </p>
                    @unless (in_array($contest->status, ['locked', 'published'], true))
                        <form method="POST" action="{{ route('admin.tabulation.phases.update', $contest) }}" class="mt-3">
                            @csrf
                            <input type="hidden" name="exclude_phase_three" value="{{ $contest->exclude_phase_three ? '0' : '1' }}">
                            <input type="hidden" name="confirmed" value="1">
                            <button type="submit"
                                    onclick="return confirm('Change the phases used for this contest? The final ranking, points, and tie decisions will be cleared and must be recomputed.')"
                                    class="rounded-md border border-indigo-700 px-4 py-2 text-sm font-medium text-indigo-700">
                                {{ $contest->exclude_phase_three ? 'Use all three phases' : 'Use only Phases 1 and 2' }}
                            </button>
                        </form>
                    @endunless
                </section>
            @endif

            @if ($contest->category->type === 'school_paper')
                <section class="mb-6 rounded-lg bg-white p-6 shadow-sm">
                    <h3 class="font-semibold text-gray-900">Plagiarism offenses</h3>
                    <p class="mt-1 text-sm text-gray-600">
                        1st offense disqualifies; 2nd offense notifies SDS; 3rd offense applies a 3-year ban.
                    </p>
                    <div class="mt-4 space-y-3">
                        @foreach ($contestants as $contestant)
                            @php
                                $offenses = $contestant->schoolPaperOffenses()->latest('offense_count')->get();
                            @endphp
                            <div class="flex flex-col gap-3 rounded-md border border-gray-200 p-4 sm:flex-row sm:items-center sm:justify-between">
                                <div>
                                    <p class="font-medium text-gray-900">{{ $contestant->pen_name }}</p>
                                    <p class="text-sm text-gray-600">
                                        {{ $offenses->count() }} offense(s)
                                        @if ($offenses->isNotEmpty())
                                            · Latest: {{ str_replace('_', ' ', $offenses->first()->action) }}
                                        @endif
                                    </p>
                                </div>
                                <form method="POST" action="{{ route('admin.contestants.school-paper-offense', $contestant) }}"
                                      class="flex items-end gap-3">
                                    @csrf
                                    <label class="text-sm text-gray-700">
                                        Note
                                        <input type="text" name="note" maxlength="2000"
                                               class="mt-1 block rounded-md border-gray-300">
                                    </label>
                                    <button type="submit"
                                            onclick="return confirm('Record the next plagiarism offense for this school-paper entry?')"
                                            class="rounded-md border border-red-700 px-4 py-2 text-sm font-medium text-red-700">
                                        Record offense
                                    </button>
                                </form>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif

            @if ($contest->category->type === 'group')
                <section class="mb-6 rounded-lg bg-white p-6 shadow-sm">
                    <h3 class="font-semibold text-gray-900">Time records and disqualification</h3>
                    <div class="mt-4 space-y-4">
                        @foreach ($contestants as $contestant)
                            @php
                                $timeRecord = $timeRecords->get($contestant->id);
                                $final = $finalResults->get($contestant->id);
                            @endphp
                            <form method="POST"
                                  action="{{ route('admin.contestants.penalty', ['contest' => $contest, 'contestant' => $contestant]) }}"
                                  class="grid gap-3 rounded-md border border-gray-200 p-4 sm:grid-cols-4">
                                @csrf
                                <div>
                                    <p class="text-sm font-medium text-gray-900">{{ $contestant->phaseCodes->firstWhere('phase', 1)?->code ?? $contestant->pen_name }}</p>
                                    @if ($timeRecord)
                                        <p class="text-xs text-gray-500">Deduction: {{ $timeRecord->deduction_points }} points</p>
                                    @endif
                                </div>
                                <label class="text-sm text-gray-700">
                                    Seconds over/under
                                    <input type="number" name="seconds_over_under"
                                           value="{{ old('seconds_over_under', $timeRecord?->seconds_over_under ?? 0) }}"
                                           min="-86400" max="86400"
                                           class="mt-1 block w-full rounded-md border-gray-300">
                                </label>
                                <label class="text-sm text-gray-700">
                                    Disqualification reason
                                    <select name="dq_reason" class="mt-1 block w-full rounded-md border-gray-300">
                                        <option value="">None</option>
                                        <option value="plagiarism" @selected($final?->dq_reason === 'plagiarism')>Plagiarism</option>
                                        <option value="late_laptop_submission" @selected($final?->dq_reason === 'late_laptop_submission')>Late laptop submission</option>
                                        <option value="unauthorized_equipment" @selected($final?->dq_reason === 'unauthorized_equipment')>Unauthorized equipment</option>
                                        <option value="identifying_marks" @selected($final?->dq_reason === 'identifying_marks')>Identifying marks</option>
                                        <option value="copyrighted_music_in_infomercial" @selected($final?->dq_reason === 'copyrighted_music_in_infomercial')>Copyrighted music in infomercial</option>
                                    </select>
                                </label>
                                <div class="flex items-end">
                                    <label class="mb-2 flex items-center gap-2 text-sm text-gray-700">
                                        <input type="checkbox" name="is_disqualified" value="1"
                                               @checked($final?->is_disqualified)
                                               class="rounded border-gray-300">
                                        Disqualified
                                    </label>
                                </div>
                                <button type="submit" class="sm:col-span-4 justify-self-end rounded-md border border-indigo-700 px-4 py-2 text-sm font-medium text-indigo-700">
                                    Save penalty
                                </button>
                            </form>
                        @endforeach
                    </div>
                </section>
            @endif

            @if ($contest->category->type === 'individual')
                <div class="mb-6">
                    <x-phase-results-comparison :phases="$phaseComparison" />
                    <a href="{{ route('admin.tabulation.phases.print', $contest) }}" target="_blank" rel="noopener"
                       class="mt-3 inline-block rounded-md border border-indigo-700 px-4 py-2 text-sm font-medium text-indigo-700">
                        Print verified phase results
                    </a>
                </div>
            @endif

            <div class="mb-6 overflow-x-auto rounded-lg bg-white shadow-sm">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-3 text-left font-medium text-gray-700">Complete Name</th>
                            @foreach ($judgeColumns as $judgeColumn)
                                @php
                                    $judge = $judgeColumn['judge'];
                                    $judgePhase = $judgeColumn['phase'];
                                @endphp
                                <th class="px-4 py-3 text-left font-medium text-gray-700">
                                    {{ $judge->name }}
                                    @if ($judgePhase !== null)
                                        · P{{ $judgePhase }}
                                    @endif
                                    @php
                                        $encoders = $sheetEncoders[$judge->id.'|'.($judgePhase ?? 0)]['encoders'] ?? [];
                                    @endphp
                                    <span class="block text-xs font-normal text-gray-600">
                                        Encoders: {{ $encoders === [] ? 'Not recorded' : implode(', ', $encoders) }}
                                    </span>
                                </th>
                            @endforeach
                            @foreach ($contest->individualPhases() as $phase)
                                @if ($contest->category->type === 'individual')
                                    <th class="px-4 py-3 text-right font-medium text-gray-700">P{{ $phase }} score</th>
                                    <th class="px-4 py-3 text-right font-medium text-gray-700">P{{ $phase }} rank</th>
                                @endif
                            @endforeach
                            <th class="px-4 py-3 text-right font-medium text-gray-700">Rank sum</th>
                            <th class="px-4 py-3 text-right font-medium text-gray-700">Final rank</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 bg-white">
                        @foreach ($contestants as $contestant)
                            @php
                                $blindCode = $contest->category->type === 'individual'
                                    ? ($contestant->phaseCodes->first()?->code ?? $contestant->pen_name)
                                    : ($contest->category->type === 'group'
                                        ? ($contestant->phaseCodes->firstWhere('phase', 1)?->code ?? $contestant->pen_name)
                                        : $contestant->pen_name);
                                $final = $finalResults->get($contestant->id);
                            @endphp
                            <tr>
                                <td class="whitespace-nowrap px-4 py-3 font-medium text-gray-900">
                                    {{ $blindCode }}
                                    @if ($final?->is_disqualified)
                                        <span class="ml-2 text-xs font-semibold text-red-700">DQ</span>
                                    @endif
                                </td>
                                @foreach ($judgeColumns as $judgeColumn)
                                    @php
                                        $judge = $judgeColumn['judge'];
                                        $judgePhase = $judgeColumn['phase'];
                                        $isNoEntry = $contestant->full_name === 'NO ENTRY'
                                            && in_array($contest->category->type, ['individual', 'group'], true);
                                        $judgeTotal = $isNoEntry ? 0 : null;
                                        $criterionScores = [];
                                        if (! $isNoEntry) {
                                            foreach ($criteria as $criterion) {
                                                $score = $scores->get(
                                                    $contestant->id.'|'.$judge->id.'|'.($judgePhase ?? 0).'|'.$criterion->id
                                                );
                                                if ($score) {
                                                    $criterionScores[$criterion->id] = (float) $score->raw_score;
                                                }
                                            }
                                        }
                                        if (! $isNoEntry && count($criterionScores) === $criteria->count()) {
                                            $judgeTotal = 0;
                                            foreach ($criteria as $criterion) {
                                                $judgeTotal += $criterionScores[$criterion->id];
                                            }
                                        }
                                    @endphp
                                    <td class="whitespace-nowrap px-4 py-3 text-right">
                                        {{ $judgeTotal === null ? '—' : number_format($judgeTotal, 2) }}
                                    </td>
                                @endforeach
                                @foreach ($contest->individualPhases() as $phase)
                                    @if ($contest->category->type === 'individual')
                                        @php
                                            $phaseResult = $phaseResults->get($contestant->id.'|'.$phase);
                                        @endphp
                                        <td class="whitespace-nowrap px-4 py-3 text-right">
                                            {{ $phaseResult?->total_score !== null ? number_format((float) $phaseResult->total_score, 2) : '—' }}
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3 text-right">
                                            {{ $phaseResult?->rank ?? '—' }}
                                        </td>
                                    @endif
                                @endforeach
                                <td class="whitespace-nowrap px-4 py-3 text-right">{{ $final?->rank_sum ?? '—' }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right">
                                    @if ($final?->needs_committee_decision)
                                        <span class="text-xs font-semibold text-amber-700">Awaiting tie-breaker</span>
                                    @else
                                        {{ $final?->final_rank ?? '—' }}
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if (in_array($contest->category->type, ['individual', 'group'], true))
                <section class="mb-6 rounded-lg bg-white p-6 shadow-sm" data-checkbox-save-group>
                    <h3 class="font-semibold text-gray-900">Winner selections</h3>
                    <p class="mt-1 text-sm text-gray-600">Select national qualifiers. Enhancement cliniquing selections are managed on the academy page.</p>
                    <a href="{{ route('academy.cliniquing.index', ['contest_id' => $contest->id]) }}" class="mt-2 inline-block text-sm text-indigo-700">Manage enhancement cliniquing</a>
                    <x-checkbox-save-all />
                    <div class="mt-4 space-y-3">
                        @foreach ($contestants as $contestant)
                            @php
                                $result = $finalResults->get($contestant->id);
                                $learners = $contest->category->type === 'group' ? $contestant->teamMembers : collect([$contestant]);
                            @endphp
                            @if ($contestant->full_name !== 'NO ENTRY' && $result && ! $result->is_disqualified && $result->final_rank > 0)
                                @foreach ($learners as $learner)
                                    @php
                                        $isAutomaticallySelected = $contest->category->type === 'individual'
                                            ? isset($automaticSelections['contestants'][$contest->id][$learner->id])
                                            : isset($automaticSelections['team_members'][$contest->id][$learner->id]);
                                    @endphp
                                    <form method="POST" action="{{ route('admin.tabulation.selections', ['contest' => $contest, 'contestant' => $contestant, 'teamMember' => $contest->category->type === 'group' ? $learner : null]) }}"
                                          class="flex flex-wrap items-center gap-4 rounded-md border border-gray-200 p-3 text-sm" data-checkbox-save-form data-checkbox-save-label="{{ $learner->name ?? $learner->full_name }} · {{ $contestant->division->code }}">
                                        @csrf
                                        @method('PATCH')
                                        <span class="font-medium text-gray-900">{{ $learner->name ?? $learner->full_name }} · {{ $contestant->division->code }} · Rank {{ $result->final_rank }}</span>
                                        @if ($learner->is_excluded_from_national_qualifiers)
                                            <span class="text-xs text-amber-700">Removed by a super administrator; restore on the national qualifier list to change selections.</span>
                                        @else
                                            <input type="hidden" name="is_national_qualifier" value="0">
                                            <label><input type="checkbox" name="is_national_qualifier" value="1" @checked($learner->is_national_qualifier || $isAutomaticallySelected) @disabled($isAutomaticallySelected)> National qualifier</label>
                                            @if ($isAutomaticallySelected)
                                                <span class="text-xs text-green-700">Automatically included</span>
                                            @endif
                                            <button type="submit" class="rounded-md bg-indigo-700 px-3 py-2 font-medium text-white">Save</button>
                                        @endif
                                    </form>
                                @endforeach
                            @endif
                        @endforeach
                    </div>
                </section>
            @endif

            @php
                $tiedResults = $finalResults->filter(fn ($result): bool => $result->needs_committee_decision);
            @endphp
            @if ($tiedResults->isNotEmpty())
                <section class="rounded-lg bg-white p-6 shadow-sm">
                    <h3 class="font-semibold text-gray-900">Rank-sum tie decisions required</h3>
                    <a href="{{ route('validator.ties', $contest) }}" class="mt-2 inline-block text-sm font-medium text-indigo-700">Resolve rank-sum ties</a>
                </section>
            @endif
        </div>
    </div>
</x-app-layout>
