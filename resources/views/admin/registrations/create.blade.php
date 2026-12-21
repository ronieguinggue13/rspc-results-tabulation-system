<x-app-layout>
    @php($editing = isset($contestant))
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ $editing ? 'Edit registered entry' : 'Register entry' }}
        </h2>
        <p class="mt-1 text-sm text-gray-600">
            {{ $contest->category->name }}
            @if ($contest->category->type === 'school_paper')
                · School Paper · 1 Phase
            @elseif ($contest->category->type === 'individual' && count($contest->individualPhases()) > 1)
                · Individual · 3 Phases
            @elseif ($contest->category->type === 'individual')
                · Individual · 1 Phase
            @else
                · Group · 1 Phase
            @endif
            · {{ $contest->level }} / {{ $contest->language }}
        </p>
    </x-slot>

    <div class="py-8">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8">
            @if ($errors->any())
                <div class="mb-6 rounded-md bg-red-50 p-4 text-sm text-red-800" role="alert">
                    <p class="font-medium">Please correct the following:</p>
                    <ul class="mt-2 list-inside list-disc">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if ($contest->category->type === 'school_paper')
                @php($selectedSchool = old('school', $contestant->school ?? ''))
                @php($schoolIndex = array_search($selectedSchool, $registrationSuggestions['schools'], true))
                @php($schoolSelection = $schoolIndex !== false ? (string) $schoolIndex : ($selectedSchool !== '' ? 'new' : ''))
            @endif
            <form method="POST"
                  action="{{ $editing ? route('admin.registrations.update', [$contest, $contestant]) : route('admin.registrations.store', $contest) }}"
                  @if ($contest->category->type === 'school_paper')
                      x-data="{
                          papers: @js($registrationSuggestions['paper_details']),
                          schools: @js($registrationSuggestions['schools']),
                          selection: @js($schoolSelection),
                          newSchool: @js($schoolSelection === 'new' ? $selectedSchool : ''),
                          fillPaper(name) {
                              const paper = this.papers.find(item => item.name.trim().toLocaleLowerCase() === name.trim().toLocaleLowerCase());
                              if (!paper) return;
                              this.$refs.division.value = paper.division_id;
                              this.$refs.schoolHead.value = paper.school_head;
                              this.$refs.coach.value = paper.coach;
                              const index = this.schools.findIndex(school => school.trim().toLocaleLowerCase() === paper.school.trim().toLocaleLowerCase());
                              this.selection = index >= 0 ? String(index) : 'new';
                              this.newSchool = index >= 0 ? '' : paper.school;
                          }
                      }"
                  @elseif ($contest->category->type === 'individual')
                      x-data
                  @endif
                  class="space-y-6 rounded-lg bg-white p-6 shadow-sm">
                @csrf
                @if ($editing)
                    @method('PUT')
                @endif

                @if ($contest->category->type === 'school_paper' && ! $editing)
                    <p class="text-sm text-gray-600">This registration applies to all available school-paper events, across levels and languages, using one blind code. Closed or full events will be reported.</p>
                @endif

                <div>
                    <label for="registration_id" class="block text-sm font-medium text-gray-700">Registration ID</label>
                    <input id="registration_id" name="registration_id"
                           value="{{ old('registration_id', $contestant->registration_id ?? '') }}"
                           maxlength="50"
                           placeholder="Leave blank to generate automatically"
                           class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    <p class="mt-1 text-xs text-gray-500">Unique learner-contestant registration identifier.</p>
                </div>

                <div>
                    <label for="division_id" class="block text-sm font-medium text-gray-700">Division</label>
                    <select id="division_id" name="division_id" @if ($contest->category->type === 'school_paper') x-ref="division" @endif required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">Select a division</option>
                        @foreach ($divisions as $division)
                            <option value="{{ $division->id }}" @selected(old('division_id', $contestant->division_id ?? '') == $division->id)>
                                {{ $division->code }} — {{ $division->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                @if ($contest->category->type !== 'school_paper')
                    @if ($contest->category->type === 'individual' && ! $editing)
                        <div>
                            <label for="learner-profile" class="block text-sm font-medium text-gray-700">Existing learner profile (optional)</label>
                            <select id="learner-profile" name="learner_contestant_id" class="mt-1 block w-full rounded-md border-gray-300"
                                    @change="if ($el.value) { $el.form.elements.full_name.value = $el.selectedOptions[0].dataset.name; $el.form.elements.lrn.value = $el.selectedOptions[0].dataset.lrn; }">
                                <option value="">Enter a new learner</option>
                                @foreach ($learnerProfiles as $profile)
                                    <option value="{{ $profile->id }}" data-name="{{ $profile->full_name }}" data-lrn="{{ $profile->lrn }}" @selected(old('learner_contestant_id') == $profile->id)>
                                        {{ $profile->full_name }} — {{ $profile->lrn ?: ($profile->academy_number ?: 'No LRN') }} (#{{ $profile->id }})
                                    </option>
                                @endforeach
                            </select>
                            <p class="mt-1 text-xs text-gray-500">The name and LRN must match the selected profile.</p>
                        </div>
                    @endif
                    <div>
                        <label for="full_name" class="block text-sm font-medium text-gray-700">
                            {{ match ($contest->category->type) {
                                'group' => 'Team entry name',
                                default => 'Contestant name',
                            } }}
                        </label>
                        <input id="full_name" name="full_name" value="{{ old('full_name', $contestant->full_name ?? '') }}" required maxlength="255"
                               style="text-transform: uppercase"
                               class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    </div>
                @endif

                @if ($contest->category->type === 'individual')
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="lrn" class="block text-sm font-medium text-gray-700">Learner Reference Number (LRN)</label>
                            <input id="lrn" name="lrn" value="{{ old('lrn', $editing ? $contestant->learnerContestant?->lrn : '') }}"
                                   inputmode="numeric" pattern="[0-9]{12}" maxlength="12"
                                   class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        </div>
                        <div>
                            <label for="conference_name" class="block text-sm font-medium text-gray-700">Current RSPC conference/event name</label>
                            <input id="conference_name" name="conference_name" value="{{ $conferenceName }}"
                                   maxlength="255" placeholder="e.g. RSPC 2026"
                                   class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        </div>
                    </div>
                    <p class="-mt-4 text-xs text-gray-500">Enter the 12-digit LRN to link this learner's current contest and prior RSPC history.</p>
                @endif

                @if (! $contest->category->usesStationName())
                    <div>
                        <label for="school_paper_name" class="block text-sm font-medium text-gray-700">
                            School paper name
                            @if ($contest->category->type !== 'school_paper')
                                <span class="font-normal text-gray-500">(optional)</span>
                            @endif
                        </label>
                        <input id="school_paper_name" name="school_paper_name" value="{{ old('school_paper_name', $contestant->school_paper_name ?? '') }}"
                               @required($contest->category->type === 'school_paper') maxlength="255"
                               @if ($contest->category->type === 'school_paper') list="school-paper-suggestions" @change="fillPaper($event.target.value)" @endif
                               class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        @if ($contest->category->type === 'school_paper')
                            <p class="mt-1 text-xs text-gray-500">Choose or finish typing an existing paper name to fill its latest registration details.</p>
                            <datalist id="school-paper-suggestions">
                                @foreach ($registrationSuggestions['papers'] as $paper)
                                    <option value="{{ $paper }}"></option>
                                @endforeach
                            </datalist>
                        @endif
                    </div>
                @endif

                @if ($contest->category->type === 'school_paper')
                    <div>
                        <label for="school_head" class="block text-sm font-medium text-gray-700">School head</label>
                        <input id="school_head" name="school_head" value="{{ old('school_head', $contestant->school_head ?? '') }}" x-ref="schoolHead" maxlength="255"
                               class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    </div>
                @endif

                @if ($contest->category->usesStationName())
                    <div>
                        <label for="station_name" class="block text-sm font-medium text-gray-700">Station name</label>
                        <input id="station_name" name="station_name" value="{{ old('station_name', $contestant->station_name ?? '') }}" required maxlength="255"
                               class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    </div>
                @endif

                @if ($contest->category->type !== 'group')
                    <div>
                    <label for="gender" class="block text-sm font-medium text-gray-700">Gender</label>
                    <input id="gender" name="gender" value="{{ old('gender', $contestant->gender ?? '') }}" maxlength="30"
                           class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    </div>

                    @if ($contest->category->type === 'school_paper')
                        <div>
                            <label for="school-select" class="block text-sm font-medium text-gray-700">School</label>
                            <select id="school-select" x-model="selection" required
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                <option value="">Select a school</option>
                                @foreach ($registrationSuggestions['schools'] as $school)
                                    <option value="{{ $loop->index }}">{{ $school }}</option>
                                @endforeach
                                <option value="new">Add a new school</option>
                            </select>
                            <input type="hidden" name="school" :value="schools[Number(selection)]" :disabled="selection === '' || selection === 'new'">
                            <div x-show="selection === 'new'">
                                <label for="school" class="mt-3 block text-sm font-medium text-gray-700">New school name</label>
                                <input id="school" name="school" value="{{ $schoolSelection === 'new' ? $selectedSchool : '' }}" x-model="newSchool" maxlength="255"
                                       :disabled="selection !== 'new'" :required="selection === 'new'"
                                       class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                <p class="mt-1 text-xs text-gray-500">The school will be available for future registrations after this entry is saved.</p>
                            </div>
                        </div>
                    @else
                        <div>
                            <label for="school" class="block text-sm font-medium text-gray-700">School</label>
                            <input id="school" name="school" value="{{ old('school', $contestant->school ?? '') }}" required maxlength="255" list="school-suggestions"
                                   class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        </div>
                    @endif

                    <div>
                    <label for="coach" class="block text-sm font-medium text-gray-700">{{ $contest->category->type === 'school_paper' ? 'Coach / school paper adviser' : 'Coach' }}</label>
                    <input id="coach" name="coach" value="{{ old('coach', $contestant->coach ?? '') }}" required maxlength="255"
                           list="coach-suggestions" @if ($contest->category->type === 'school_paper') x-ref="coach" @endif
                           class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    </div>
                @endif

                @if ($contest->category->type === 'group')
                    <section x-data="{ members: @js(old('team_members', $teamMembers)) }" class="space-y-4 border-t border-gray-200 pt-5">
                        <div>
                            <label for="conference_name" class="block text-sm font-medium text-gray-700">Current RSPC conference/event name</label>
                            <input id="conference_name" name="conference_name" value="{{ $conferenceName }}"
                                   maxlength="255" placeholder="e.g. RSPC 2026"
                                   class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <div>
                                <h3 class="text-sm font-medium text-gray-900">Team members</h3>
                                <p class="text-xs text-gray-500">Add each learner-contestant's LRN, gender, school, and role or assigned task. Separate multiple roles or tasks with commas. For individual broadcast awards, use numbered assignments such as Anchor 1, News Presenter 2, or Reporter 4; assign each number to one member only.</p>
                            </div>
                            <button type="button" @click="members.push({ name: '', role: '', gender: '', school: '', lrn: '', learner_contestant_id: '' })"
                                    class="text-sm font-medium text-indigo-700 hover:text-indigo-900">
                                Add member
                            </button>
                        </div>

                        <div>
                            <label for="coach" class="block text-sm font-medium text-gray-700">Team coach(es)</label>
                            <input id="coach" name="coach" value="{{ old('coach', $contestant->coach ?? '') }}" required maxlength="255"
                                   placeholder="Separate multiple coaches with semicolons" list="coach-suggestions"
                                   class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                            @if ($editing)
                                <a href="{{ route('admin.registrations.coach-schools.edit', [$contest, $contestant]) }}" class="mt-2 inline-block text-sm font-medium text-indigo-700">Manage each coach's school</a>
                                <p class="mt-1 text-xs text-gray-500">Save changes to the coach list before managing schools. Each coach has one school across all registrations.</p>
                            @else
                                <p class="mt-1 text-xs text-gray-500">After saving, manage each coach's school separately from team-member schools.</p>
                            @endif
                        </div>

                        <template x-for="(member, index) in members" :key="index">
                            <div class="grid gap-3 border-b border-gray-100 pb-4 sm:grid-cols-2">
                                <template x-if="!member.id">
                                    <label class="block text-xs font-medium text-gray-700 sm:col-span-2">Existing learner profile (optional)
                                        <select x-model="member.learner_contestant_id" :name="`team_members[${index}][learner_contestant_id]`" class="mt-1 block w-full rounded-md border-gray-300"
                                                @change="if ($el.value) { member.name = $el.selectedOptions[0].dataset.name; member.lrn = $el.selectedOptions[0].dataset.lrn; }">
                                            <option value="">Enter a new learner</option>
                                            @foreach ($learnerProfiles as $profile)
                                                <option value="{{ $profile->id }}" data-name="{{ $profile->full_name }}" data-lrn="{{ $profile->lrn }}">
                                                    {{ $profile->full_name }} — {{ $profile->lrn ?: ($profile->academy_number ?: 'No LRN') }} (#{{ $profile->id }})
                                                </option>
                                            @endforeach
                                        </select>
                                    </label>
                                </template>
                                <div>
                                    <label :for="`member-name-${index}`" class="block text-xs font-medium text-gray-700">Member name</label>
                                    <input type="hidden" :name="`team_members[${index}][id]`" :value="member.id || ''">
                                    <input :id="`member-name-${index}`" x-model="member.name" :name="`team_members[${index}][name]`" required maxlength="255"
                                           class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                </div>
                                <div>
                                    <label :for="`member-role-${index}`" class="block text-xs font-medium text-gray-700">Role(s) / assigned task(s)</label>
                                    <input :id="`member-role-${index}`" x-model="member.role" :name="`team_members[${index}][role]`" required maxlength="255"
                                           placeholder="e.g. Anchor, Reporter" list="role-task-suggestions"
                                           class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                </div>
                                <div>
                                    <label :for="`member-gender-${index}`" class="block text-xs font-medium text-gray-700">Gender</label>
                                    <select :id="`member-gender-${index}`" x-model="member.gender" :name="`team_members[${index}][gender]`" required
                                            class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                        <option value="">Select gender</option>
                                        <option value="Male">Male</option>
                                        <option value="Female">Female</option>
                                    </select>
                                </div>
                                <div>
                                    <label :for="`member-school-${index}`" class="block text-xs font-medium text-gray-700">School</label>
                                    <input :id="`member-school-${index}`" x-model="member.school" :name="`team_members[${index}][school]`" required maxlength="255" list="school-suggestions"
                                           class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                </div>
                                <div>
                                    <label :for="`member-lrn-${index}`" class="block text-xs font-medium text-gray-700">Learner Reference Number (LRN)</label>
                                    <input :id="`member-lrn-${index}`" x-model="member.lrn" :name="`team_members[${index}][lrn]`"
                                           inputmode="numeric" pattern="[0-9]{12}" maxlength="12"
                                           class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                </div>
                            </div>
                        </template>
                    </section>
                @endif
                <datalist id="coach-suggestions">
                    @foreach ($coachSuggestions as $coach)
                        <option value="{{ $coach }}"></option>
                    @endforeach
                </datalist>
                <datalist id="role-task-suggestions">
                    @foreach ($roleSuggestions as $role)
                        <option value="{{ $role }}"></option>
                    @endforeach
                </datalist>
                <datalist id="school-suggestions">
                    @foreach ($schoolSuggestions as $school)
                        <option value="{{ $school }}"></option>
                    @endforeach
                </datalist>

                <div class="flex items-center justify-between border-t border-gray-200 pt-5">
                    <a href="{{ route('admin.registrations.show', $contest) }}" class="text-sm text-gray-600 hover:text-gray-900">Cancel</a>
                    <button type="submit" class="rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-800">
                        {{ $editing ? 'Update entry' : 'Save registration' }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
