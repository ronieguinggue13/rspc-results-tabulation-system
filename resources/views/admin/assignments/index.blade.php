<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Contest Assignments</h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8" x-data="{ contestType: '' }">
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

            <div class="rounded-lg bg-white p-4 shadow-sm">
                <x-contest-type-filter x-model="contestType" />
            </div>
            @foreach ($contests as $contest)
                @php
                    $assignedJudgeIds = $contest->judges->mapWithKeys(
                        fn ($judge): array => [$judge->id.'-'.$judge->pivot->phase => true]
                    );
                    $assignedRegistrarIds = $contest->registrars->pluck('id')->all();
                @endphp
                <form method="POST" action="{{ route('admin.assignments.update', $contest) }}"
                      data-contest-type="{{ $contest->category->type }}" x-show="!contestType || contestType === $el.dataset.contestType"
                      class="rounded-lg bg-white p-6 shadow-sm">
                    @csrf
                    <div class="mb-4">
                        <h3 class="font-semibold text-gray-900">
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
                        </h3>
                        <p class="text-sm text-gray-600">{{ $contest->level }} / {{ $contest->language }}</p>
                    </div>

                    <div class="grid gap-6 lg:grid-cols-2">
                        <fieldset>
                            <legend class="font-medium text-gray-900">Judge assignments</legend>
                            <div class="mt-3 space-y-2">
                                @foreach ($judges as $judge)
                                    @if ($contest->category->type === 'individual')
                                        @foreach ([1, 2, 3] as $phase)
                                            <label class="flex items-center gap-3 text-sm text-gray-700">
                                                <input type="checkbox"
                                                       name="judges[{{ $loop->parent->index * 3 + $loop->index }}][judge_id]"
                                                       value="{{ $judge->id }}"
                                                       @checked($assignedJudgeIds->has($judge->id.'-'.$phase))>
                                                <input type="hidden"
                                                       name="judges[{{ $loop->parent->index * 3 + $loop->index }}][phase]"
                                                       value="{{ $phase }}">
                                                {{ $judge->name }} · Phase {{ $phase }}
                                            </label>
                                        @endforeach
                                    @else
                                        <label class="flex items-center gap-3 text-sm text-gray-700">
                                            <input type="checkbox"
                                                   name="judges[{{ $loop->index }}][judge_id]"
                                                   value="{{ $judge->id }}"
                                                   @checked($assignedJudgeIds->has($judge->id.'-'))>
                                            <input type="hidden"
                                                   name="judges[{{ $loop->index }}][phase]"
                                                   value="0">
                                            {{ $judge->name }} · 1 Phase
                                        </label>
                                    @endif
                                @endforeach
                            </div>
                        </fieldset>

                        <fieldset>
                            <legend class="font-medium text-gray-900">Registrar assignments</legend>
                            <div class="mt-3 space-y-2">
                                @forelse ($registrars as $registrar)
                                    <label class="flex items-center gap-3 text-sm text-gray-700">
                                        <input type="checkbox" name="registrars[]"
                                               value="{{ $registrar->id }}"
                                               @checked(in_array($registrar->id, $assignedRegistrarIds, true))>
                                        {{ $registrar->name }} · {{ $registrar->email }}
                                    </label>
                                @empty
                                    <p class="text-sm text-gray-500">No registrar accounts exist.</p>
                                @endforelse
                            </div>
                        </fieldset>
                    </div>

                    <button type="submit" class="mt-5 rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white">
                        Save assignments
                    </button>
                </form>
            @endforeach
        </div>
    </div>
</x-app-layout>
