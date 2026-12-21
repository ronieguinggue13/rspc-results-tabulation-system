<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Contest;
use App\Models\Contestant;
use App\Models\Division;
use App\Models\LearnerContestant;
use App\Models\LearnerEventHistory;
use App\Models\PhaseCode;
use App\Models\SchoolPaper;
use App\Models\TeamMember;
use App\Services\Tabulation\PhaseCodeGenerator;
use App\Support\CoachList;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;

class ContestantRegistrationService
{
    public function __construct(private readonly PhaseCodeGenerator $phaseCodeGenerator) {}

    public function register(Contest $contest, array $data): Contestant
    {
        if ($contest->category->type === 'school_paper') {
            return $this->registerSchoolPaper($contest, $data)['entry'];
        }

        return $this->registerSingle($contest, $data);
    }

    public function registerSchoolPaper(Contest $contest, array $data): array
    {
        return DB::transaction(function () use ($contest, $data): array {
            $contests = Contest::query()
                ->whereHas('category', fn ($query) => $query->where('type', 'school_paper'))
                ->with('category')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $origin = $contests->firstWhere('id', $contest->id);
            if ($origin === null) {
                throw ValidationException::withMessages(['contest' => 'The school-paper event is no longer available.']);
            }
            $this->ensureRegistrarAssigned($origin);

            $name = trim($data['school_paper_name']);
            if (Str::upper($name) === 'NO ENTRY') {
                throw ValidationException::withMessages([
                    'school_paper_name' => 'NO ENTRY is reserved for empty divisions.',
                ]);
            }
            $paper = SchoolPaper::query()->firstOrCreate(
                ['name_key' => SchoolPaper::nameKey($name)],
                ['name' => $name, 'blind_code' => 'P1-SP-'.Str::upper(Str::random(16))]
            );
            $created = [];
            $skipped = [];
            $entry = null;

            foreach ($contests as $target) {
                $label = $target->category->name.' ('.$target->level.' / '.$target->language.')';
                $existing = $target->contestants()->where('school_paper_id', $paper->id)->first();
                if ($existing !== null) {
                    $entry ??= $existing;
                    $skipped[] = $label.': already registered';

                    continue;
                }
                if (in_array($target->status, ['locked', 'published'], true)) {
                    $skipped[] = $label.': registration closed';

                    continue;
                }
                if ($target->contestants()->count() >= 60) {
                    $skipped[] = $label.': 60-entry blind-code limit reached';

                    continue;
                }

                $targetData = $data;
                if ($target->id !== $origin->id) {
                    unset($targetData['registration_id']);
                }
                $createdEntry = $this->registerSingle($target, $targetData, $paper);
                $entry = $target->id === $origin->id ? $createdEntry : ($entry ?? $createdEntry);
                $created[] = $label;
            }

            if ($entry === null) {
                throw ValidationException::withMessages([
                    'contest' => 'No school-paper events are available. '.implode('; ', $skipped),
                ]);
            }

            return ['entry' => $entry, 'created' => $created, 'skipped' => $skipped];
        });
    }

    private function registerSingle(Contest $contest, array $data, ?SchoolPaper $paper = null): Contestant
    {
        return DB::transaction(function () use ($contest, $data, $paper): Contestant {
            $lockedContest = Contest::query()
                ->with('category')
                ->lockForUpdate()
                ->findOrFail($contest->id);

            if ($paper === null) {
                $this->ensureRegistrarAssigned($lockedContest);
            }

            if (in_array($lockedContest->status, ['locked', 'published'], true)) {
                throw ValidationException::withMessages([
                    'contest' => 'Registration is closed for locked or published contests.',
                ]);
            }

            if ($lockedContest->contestants()->count() >= 60) {
                throw ValidationException::withMessages([
                    'division_id' => 'This contest has reached its 60-entry limit for blind phase codes.',
                ]);
            }

            $divisionEntries = $lockedContest->contestants()
                ->where('division_id', $data['division_id']);

            if ($lockedContest->category->type !== 'school_paper' && $divisionEntries->exists()) {
                throw ValidationException::withMessages([
                    'division_id' => 'This division already has an entry in this contest.',
                ]);
            }

            $isGroup = $lockedContest->category->type === 'group';
            $teamMembers = $isGroup
                ? $this->prepareTeamMembers($data['team_members'] ?? [])
                : [];
            $learner = $lockedContest->category->type !== 'individual'
                ? null
                : (! empty($data['learner_contestant_id'])
                    ? $this->selectedLearner((int) $data['learner_contestant_id'], $data['full_name'], $data['lrn'] ?? null)
                    : $this->resolveLearner($data['lrn'] ?? null, $data['full_name']));
            $teamSchool = $isGroup ? $this->teamSchool($teamMembers) : null;
            $coach = $isGroup
                ? CoachList::format(CoachList::parse($data['coach']))
                : $data['coach'];
            if ($isGroup && $coach === '') {
                throw ValidationException::withMessages([
                    'coach' => 'At least one team coach is required.',
                ]);
            }

            $contestant = $lockedContest->contestants()->create([
                'registration_id' => $data['registration_id'] ?? $this->generateRegistrationId($lockedContest),
                'school_paper_id' => $paper?->id,
                'learner_contestant_id' => $learner?->id,
                'conference_name' => $data['conference_name'] ?? null,
                'division_id' => $data['division_id'],
                'full_name' => Str::upper(
                    $lockedContest->category->type === 'school_paper'
                        ? ($data['school_paper_name'] ?? '')
                        : $data['full_name']
                ),
                'pen_name' => (string) Str::uuid(),
                'gender' => $isGroup ? null : ($data['gender'] ?? null),
                'school' => $isGroup ? $teamSchool : $data['school'],
                'coach' => $coach,
                'school_paper_name' => $data['school_paper_name'] ?? null,
                'school_head' => $data['school_head'] ?? null,
                'station_name' => $data['station_name'] ?? null,
            ]);

            if ($isGroup && $teamMembers !== []) {
                $contestant->teamMembers()->createMany($teamMembers);
            }

            $phaseCodes = $this->phaseCodeGenerator->generateForContest($lockedContest);
            $phaseOneCode = $phaseCodes->first(
                fn (PhaseCode $phaseCode): bool => $phaseCode->contestant_id === $contestant->id
                    && $phaseCode->phase === 1
            );

            if ($phaseOneCode === null) {
                throw new LogicException('A phase-one blind code was not generated for the registered entry.');
            }

            $contestant->pen_name = $phaseOneCode->code;
            $contestant->saveOrFail();

            if ($learner !== null && $learner->lrn !== null) {
                $this->recordEventHistory($learner, $contestant, $lockedContest);
            }
            if ($isGroup) {
                $this->recordTeamMemberHistory($contestant, $lockedContest);
            }

            return $contestant;
        });
    }

    public function importGroupRoster(Contest $contest, array $data): Contestant
    {
        return DB::transaction(function () use ($contest, $data): Contestant {
            $lockedContest = Contest::query()
                ->with('category')
                ->lockForUpdate()
                ->findOrFail($contest->id);

            $this->ensureRegistrarAssigned($lockedContest);

            if (
                $lockedContest->category->type !== 'group'
                || in_array($lockedContest->status, ['locked', 'published'], true)
            ) {
                throw ValidationException::withMessages([
                    'contest' => 'Group roster rows can only be imported into an open group contest.',
                ]);
            }

            $existingEntry = $lockedContest->contestants()
                ->where('division_id', $data['division_id'])
                ->lockForUpdate()
                ->first();

            if ($existingEntry === null) {
                if (collect($data['team_members'])->contains(fn (array $member): bool => ! empty($member['team_member_id']))) {
                    throw ValidationException::withMessages([
                        'team_members' => 'Team member IDs can only update members on an existing team. Remove the IDs to import a new team.',
                    ]);
                }

                return $this->register($lockedContest, $data);
            }

            $data['team_members'] = $this->prepareTeamMembers($data['team_members']);

            if (
                ! empty($data['registration_id'])
                && $existingEntry->registration_id !== $data['registration_id']
            ) {
                throw ValidationException::withMessages([
                    'registration_id' => 'This division already has a group entry with a different registration ID.',
                ]);
            }

            $memberIds = collect($data['team_members'])
                ->pluck('team_member_id')
                ->filter()
                ->map(fn ($id): int => (int) $id);
            if ($memberIds->count() !== $memberIds->unique()->count()) {
                throw ValidationException::withMessages([
                    'team_members' => 'Each imported roster row must have a unique Team Member ID.',
                ]);
            }

            if ($memberIds->isNotEmpty()) {
                $matchingIds = $existingEntry->teamMembers()
                    ->whereIn('id', $memberIds)
                    ->pluck('id')
                    ->map(fn ($id): int => (int) $id);

                if ($matchingIds->count() !== $memberIds->count()) {
                    throw ValidationException::withMessages([
                        'team_members' => 'One or more Team Member IDs do not belong to this group entry.',
                    ]);
                }
            }

            foreach ($data['team_members'] as $memberData) {
                $teamMemberId = $memberData['team_member_id'] ?? null;
                unset($memberData['team_member_id']);

                if ($teamMemberId !== null && $teamMemberId !== '') {
                    $existingEntry->teamMembers()
                        ->whereKey($teamMemberId)
                        ->firstOrFail()
                        ->fill($memberData)
                        ->saveOrFail();

                    continue;
                }

                $matchingMember = $existingEntry->teamMembers()
                    ->whereRaw('LOWER(TRIM(name)) = ?', [strtolower(trim($memberData['name']))])
                    ->where('gender', $memberData['gender'])
                    ->whereRaw('LOWER(TRIM(school)) = ?', [strtolower(trim($memberData['school']))])
                    ->first();

                if ($matchingMember) {
                    $matchingMember->fill($memberData)->saveOrFail();
                } else {
                    $existingEntry->teamMembers()->create($memberData);
                }
            }

            if (isset($data['team_entry_name']) && trim($data['team_entry_name']) !== '') {
                $existingEntry->full_name = Str::upper(trim($data['team_entry_name']));
            }
            $teamSchool = $this->teamSchool(
                $existingEntry->teamMembers()->get(['school'])->map(fn ($member): array => [
                    'school' => $member->school,
                ])->all()
            );
            $existingEntry->gender = null;
            $existingEntry->school = $teamSchool;
            $existingEntry->conference_name = $data['conference_name'] ?? $existingEntry->conference_name;
            $existingEntry->coach = $data['coach'] ?? $existingEntry->coach;
            $existingEntry->saveOrFail();
            $this->recordTeamMemberHistory($existingEntry, $lockedContest);

            return $existingEntry;
        });
    }

    public function update(Contest $contest, Contestant $contestant, array $data): Contestant
    {
        return DB::transaction(function () use ($contest, $contestant, $data): Contestant {
            $lockedContest = Contest::query()
                ->with('category')
                ->lockForUpdate()
                ->findOrFail($contest->id);

            $this->ensureRegistrarAssigned($lockedContest);

            if (in_array($lockedContest->status, ['locked', 'published'], true)) {
                throw ValidationException::withMessages([
                    'contest' => 'Registration is closed for locked or published contests.',
                ]);
            }

            $lockedContestant = $lockedContest->contestants()
                ->lockForUpdate()
                ->findOrFail($contestant->id);

            if ($lockedContestant->school_paper_id !== null) {
                return $this->updateSharedSchoolPaper($lockedContestant, $data);
            }

            $divisionEntries = $lockedContest->contestants()
                ->where('division_id', $data['division_id'])
                ->where('id', '!=', $lockedContestant->id);

            if ($lockedContest->category->type !== 'school_paper' && $divisionEntries->exists()) {
                throw ValidationException::withMessages([
                    'division_id' => 'This division already has an entry in this contest.',
                ]);
            }

            $isGroup = $lockedContest->category->type === 'group';
            $teamMembers = $isGroup
                ? $this->prepareTeamMembers($data['team_members'] ?? [], true)
                : [];
            if ($isGroup) {
                $teamMembers = $this->preserveExistingTeamMemberData($lockedContestant, $teamMembers);
            }
            $teamSchool = $isGroup ? $this->teamSchool($teamMembers) : null;
            $coach = $isGroup
                ? CoachList::format(CoachList::parse($data['coach']))
                : $data['coach'];
            if ($isGroup && $coach === '') {
                throw ValidationException::withMessages([
                    'coach' => 'At least one team coach is required.',
                ]);
            }

            $existingLearner = $lockedContestant->learnerContestant;
            $newLrn = trim((string) ($data['lrn'] ?? ''));
            if (
                ! $isGroup
                && $existingLearner !== null
                && $newLrn !== trim((string) $existingLearner->lrn)
            ) {
                throw ValidationException::withMessages([
                    'lrn' => 'To replace a learner, remove the old entry first, then register the replacement as a new learner.',
                ]);
            }
            $learner = $lockedContest->category->type === 'individual'
                ? ($newLrn === '' && $existingLearner ? $existingLearner : $this->resolveLearner($data['lrn'] ?? null, $data['full_name']))
                : null;
            if ($learner !== null && $learner->lrn === null) {
                $learner->update(['full_name' => Str::upper(trim($data['full_name']))]);
            }

            $lockedContestant->fill([
                'registration_id' => $data['registration_id'] ?? $lockedContestant->registration_id,
                'learner_contestant_id' => $learner?->id,
                'conference_name' => $data['conference_name'] ?? null,
                'division_id' => $data['division_id'],
                'full_name' => Str::upper(
                    $lockedContest->category->type === 'school_paper'
                        ? ($data['school_paper_name'] ?? $lockedContestant->school_paper_name)
                        : $data['full_name']
                ),
                'gender' => $isGroup ? null : ($data['gender'] ?? null),
                'school' => $isGroup ? $teamSchool : $data['school'],
                'coach' => $coach,
                'school_paper_name' => $data['school_paper_name'] ?? null,
                'school_head' => $data['school_head'] ?? null,
                'station_name' => $data['station_name'] ?? null,
            ])->saveOrFail();

            foreach ($lockedContestant->phaseCodes()->get() as $phaseCode) {
                $letterCode = $this->registrationLetterCode($lockedContestant->registration_id);
                $phaseCode->update([
                    'code' => sprintf('P%d-%s-%04d', $phaseCode->phase, $letterCode, $phaseCode->suffix),
                ]);

                if ($phaseCode->phase === 1) {
                    $lockedContestant->pen_name = $phaseCode->code;
                }
            }

            $lockedContestant->saveOrFail();

            if ($lockedContest->category->type === 'group') {
                $lockedContestant->teamMembers()->delete();
                $lockedContestant->teamMembers()->createMany($teamMembers);
                $this->recordTeamMemberHistory($lockedContestant, $lockedContest);
            } elseif ($learner !== null && $learner->lrn !== null) {
                $this->recordEventHistory($learner, $lockedContestant, $lockedContest);
            }

            return $lockedContestant;
        });
    }

    private function updateSharedSchoolPaper(Contestant $contestant, array $data): Contestant
    {
        $paper = SchoolPaper::query()->lockForUpdate()->findOrFail($contestant->school_paper_id);
        $entries = $paper->contestants()->orderBy('id')->lockForUpdate()->get();
        $name = trim($data['school_paper_name']);
        if (Str::upper($name) === 'NO ENTRY') {
            throw ValidationException::withMessages([
                'school_paper_name' => 'NO ENTRY is reserved for empty divisions.',
            ]);
        }
        $nameKey = SchoolPaper::nameKey($name);

        if (SchoolPaper::query()->where('name_key', $nameKey)->whereKeyNot($paper->id)->exists()) {
            throw ValidationException::withMessages([
                'school_paper_name' => 'Another school paper already uses this name.',
            ]);
        }

        $paper->update(['name' => $name, 'name_key' => $nameKey]);

        foreach ($entries as $entry) {
            $entry->fill([
                'division_id' => $data['division_id'],
                'full_name' => Str::upper($name),
                'gender' => $data['gender'] ?? null,
                'school' => $data['school'],
                'coach' => $data['coach'],
                'school_paper_name' => $name,
                'school_head' => $data['school_head'] ?? null,
            ]);
            if ($entry->id === $contestant->id) {
                $entry->registration_id = $data['registration_id'] ?? $entry->registration_id;
            }
            $entry->saveOrFail();
        }

        return $contestant->refresh();
    }

    public function markNoEntry(Contest $contest, Division $division): Contestant
    {
        return DB::transaction(function () use ($contest, $division): Contestant {
            $lockedContest = $this->lockOpenContest($contest);

            return $this->createNoEntryEntry($lockedContest, $division);
        });
    }

    public function markContestantAbsent(Contest $contest, Contestant $contestant, string $reason): void
    {
        DB::transaction(function () use ($contest, $contestant, $reason): void {
            $lockedContest = $this->lockOpenContest($contest);
            if ($lockedContest->category->type !== 'individual') {
                throw ValidationException::withMessages([
                    'contestant' => 'Mark individual group members absent from their roster entries.',
                ]);
            }

            $lockedContestant = $lockedContest->contestants()
                ->lockForUpdate()
                ->findOrFail($contestant->id);
            if ($lockedContestant->full_name === 'NO ENTRY') {
                throw ValidationException::withMessages([
                    'contestant' => 'A NO ENTRY placeholder cannot be marked absent.',
                ]);
            }

            $this->recordAbsence($lockedContestant, $reason);
        });
    }

    public function markTeamMemberAbsent(
        Contest $contest,
        Contestant $contestant,
        TeamMember $teamMember,
        string $reason
    ): void {
        DB::transaction(function () use ($contest, $contestant, $teamMember, $reason): void {
            $lockedContest = $this->lockOpenContest($contest);
            if ($lockedContest->category->type !== 'group') {
                throw ValidationException::withMessages([
                    'contestant' => 'Only group roster members can be marked absent individually.',
                ]);
            }

            $lockedContestant = $lockedContest->contestants()
                ->lockForUpdate()
                ->findOrFail($contestant->id);
            if ($lockedContestant->full_name === 'NO ENTRY') {
                throw ValidationException::withMessages([
                    'contestant' => 'A NO ENTRY placeholder has no roster members to mark absent.',
                ]);
            }

            $lockedTeamMember = $lockedContestant->teamMembers()
                ->lockForUpdate()
                ->findOrFail($teamMember->id);

            $this->recordAbsence($lockedTeamMember, $reason);
        });
    }

    public function disqualifyAndMarkNoEntry(Contest $contest, Contestant $contestant): Contestant
    {
        return DB::transaction(function () use ($contest, $contestant): Contestant {
            $lockedContest = $this->lockOpenContest($contest);
            $this->ensureIndividualContestant($lockedContest);
            $divisionId = $this->removeContestantEntry(
                $lockedContest,
                $contestant,
                'disqualified_contestant_marked_no_entry',
                ['outcome' => 'NO ENTRY']
            );

            return $this->createNoEntryEntry(
                $lockedContest,
                Division::query()->findOrFail($divisionId)
            );
        });
    }

    public function removeDisqualifiedForReplacement(
        Contest $contest,
        Contestant $contestant,
        bool $regionalDirectorLetterSubmitted
    ): void {
        if (! $regionalDirectorLetterSubmitted) {
            throw ValidationException::withMessages([
                'regional_director_letter_submitted' => 'Confirm the Regional Director’s signed letter has been submitted before removing this entry for replacement.',
            ]);
        }

        DB::transaction(function () use ($contest, $contestant): void {
            $lockedContest = $this->lockOpenContest($contest);
            $this->ensureIndividualContestant($lockedContest);
            $this->removeContestantEntry(
                $lockedContest,
                $contestant,
                'disqualified_contestant_removed_for_replacement',
                [
                    'regional_director_letter_submitted' => true,
                    'regional_director_letter_confirmed_at' => now()->toIso8601String(),
                ]
            );
        });
    }

    public function delete(Contest $contest, Contestant $contestant): void
    {
        DB::transaction(function () use ($contest, $contestant): void {
            $lockedContest = $this->lockOpenContest(
                $contest,
                'Entries cannot be removed from locked or published contests.'
            );
            $this->removeContestantEntry(
                $lockedContest,
                $contestant,
                'deleted_contestant_registration',
                allowNoEntry: true
            );
        });
    }

    private function lockOpenContest(
        Contest $contest,
        string $closedMessage = 'Registration is closed for locked or published contests.'
    ): Contest {
        $lockedContest = Contest::query()
            ->with('category')
            ->lockForUpdate()
            ->findOrFail($contest->id);

        $this->ensureRegistrarAssigned($lockedContest);

        if (in_array($lockedContest->status, ['locked', 'published'], true)) {
            throw ValidationException::withMessages([
                'contest' => $closedMessage,
            ]);
        }

        return $lockedContest;
    }

    private function createNoEntryEntry(Contest $contest, Division $division): Contestant
    {
        if ($contest->contestants()->where('division_id', $division->id)->exists()) {
            throw ValidationException::withMessages([
                'division_id' => 'This division already has an entry or NO ENTRY record.',
            ]);
        }

        return $contest->contestants()->create([
            'registration_id' => $this->generateRegistrationId($contest),
            'division_id' => $division->id,
            'full_name' => 'NO ENTRY',
            'pen_name' => 'NO-ENTRY-'.Str::upper(Str::random(12)),
            'gender' => null,
            'school' => 'NO ENTRY',
            'coach' => 'NO ENTRY',
            'school_paper_name' => null,
            'station_name' => null,
        ]);
    }

    private function ensureIndividualContestant(Contest $contest): void
    {
        if ($contest->category->type !== 'individual') {
            throw ValidationException::withMessages([
                'contestant' => 'These disqualification actions are available for individual learner entries only.',
            ]);
        }
    }

    private function removeContestantEntry(
        Contest $contest,
        Contestant $contestant,
        string $action,
        ?array $new = null,
        bool $allowNoEntry = false
    ): int {
        $lockedContestant = $contest->contestants()
            ->lockForUpdate()
            ->findOrFail($contestant->id);

        if (! $allowNoEntry && $lockedContestant->full_name === 'NO ENTRY') {
            throw ValidationException::withMessages([
                'contestant' => 'A NO ENTRY placeholder cannot be removed using this action.',
            ]);
        }

        if (
            $lockedContestant->scores()->exists()
            || $lockedContestant->phaseResults()->exists()
            || $lockedContestant->finalResult()->exists()
            || $lockedContestant->timeRecord()->exists()
            || $lockedContestant->schoolPaperOffenses()->exists()
        ) {
            throw ValidationException::withMessages([
                'contestant' => 'This entry cannot be removed because scoring or result records already exist.',
            ]);
        }

        AuditLog::query()->create([
            'user_id' => Auth::id(),
            'action' => $action,
            'model' => Contestant::class,
            'model_id' => (string) $lockedContestant->id,
            'old' => [
                'contest_id' => $contest->id,
                'registration_id' => $lockedContestant->registration_id,
                'division_id' => $lockedContestant->division_id,
                'full_name' => $lockedContestant->full_name,
                'pen_name' => $lockedContestant->pen_name,
                'school_paper_name' => $lockedContestant->school_paper_name,
                'station_name' => $lockedContestant->station_name,
            ],
            'new' => $new,
            'ip' => (string) request()->ip(),
        ]);

        $divisionId = $lockedContestant->division_id;
        $lockedContestant->delete();

        return $divisionId;
    }

    private function recordAbsence(Contestant|TeamMember $entry, string $reason): void
    {
        if ($entry->absent_at !== null) {
            throw ValidationException::withMessages([
                'reason' => 'This learner is already marked absent.',
            ]);
        }

        $entry->forceFill([
            'absence_reason' => $reason,
            'absent_at' => now(),
            'absent_by' => Auth::id(),
        ])->saveOrFail();

        AuditLog::query()->create([
            'user_id' => Auth::id(),
            'action' => 'marked_learner_absent',
            'model' => $entry::class,
            'model_id' => (string) $entry->getKey(),
            'old' => null,
            'new' => [
                'absence_reason' => $reason,
                'absent_at' => $entry->absent_at->toIso8601String(),
            ],
            'ip' => (string) request()->ip(),
        ]);
    }

    private function registrationLetterCode(?string $registrationId): string
    {
        $registrationId = (string) $registrationId;

        return str_contains($registrationId, '-')
            ? Str::upper(substr($registrationId, 0, (int) strpos($registrationId, '-')))
            : 'RSPC';
    }

    private function generateRegistrationId(Contest $contest): string
    {
        do {
            $contest->load('category');
            $registrationId = $contest->eventLevelMediumCode().'-'.str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT);
        } while (
            Contestant::query()->where('registration_id', $registrationId)->exists()
            || LearnerEventHistory::query()->where('registration_id', $registrationId)->exists()
        );

        return $registrationId;
    }

    private function resolveLearner(?string $lrn, string $fullName): ?LearnerContestant
    {
        $lrn = trim((string) $lrn);
        if ($lrn === '') {
            return null;
        }

        $learner = LearnerContestant::query()->firstOrCreate(
            ['lrn' => $lrn],
            ['full_name' => Str::upper(trim($fullName))]
        );
        if ($learner->full_name !== Str::upper(trim($fullName))) {
            $learner->full_name = Str::upper(trim($fullName));
            $learner->saveOrFail();
        }

        return $learner;
    }

    private function prepareTeamMembers(array $teamMembers, bool $forUpdate = false): array
    {
        return array_map(function (array $member) use ($forUpdate): array {
            $lrn = trim((string) ($member['lrn'] ?? ''));
            if (! empty($member['learner_contestant_id'])) {
                $learner = $this->selectedLearner((int) $member['learner_contestant_id'], $member['name'], $lrn);
                $member['learner_contestant_id'] = $learner->id;
                if ($forUpdate) {
                    $member['_selected_profile'] = true;
                }
            } elseif ($lrn !== '') {
                $learner = $this->resolveLearner($lrn, $member['name']);
                $member['learner_contestant_id'] = $learner?->id;
            }

            unset($member['lrn']);

            return $member;
        }, $teamMembers);
    }

    private function preserveExistingTeamMemberData(Contestant $contestant, array $teamMembers): array
    {
        $existingMembers = $contestant->teamMembers()->with('learnerContestant')->get();
        $matchedIds = [];

        foreach ($teamMembers as &$member) {
            $learnerId = $member['learner_contestant_id'] ?? null;
            $memberId = $member['id'] ?? null;
            $selectedProfile = $member['_selected_profile'] ?? false;
            unset($member['id'], $member['_selected_profile']);
            if ($selectedProfile && $memberId === null
                && $existingMembers->contains(fn (TeamMember $candidate): bool => (int) $candidate->learner_contestant_id === (int) $learnerId)) {
                throw ValidationException::withMessages(['team_members' => 'This learner is already on the team.']);
            }
            if ($memberId !== null && ! $existingMembers->contains('id', (int) $memberId)) {
                throw ValidationException::withMessages(['team_members' => 'A team member no longer belongs to this entry.']);
            }
            $existingMember = $existingMembers->first(function (TeamMember $candidate) use (
                $member,
                $learnerId,
                $memberId,
                &$matchedIds
            ): bool {
                if (isset($matchedIds[$candidate->id])) {
                    return false;
                }

                if ($memberId !== null) {
                    return $candidate->id === (int) $memberId;
                }
                if ($learnerId !== null) {
                    return (int) $candidate->learner_contestant_id === (int) $learnerId;
                }

                return strtolower(trim($candidate->name)) === strtolower(trim($member['name']))
                    && $candidate->gender === $member['gender']
                    && strtolower(trim((string) $candidate->school)) === strtolower(trim($member['school']));
            });

            if ($existingMember === null) {
                if ($memberId !== null) {
                    throw ValidationException::withMessages(['team_members' => 'A team member was selected more than once.']);
                }
                continue;
            }

            if ($learnerId !== null && $existingMember->learner_contestant_id !== null
                && (int) $learnerId !== (int) $existingMember->learner_contestant_id) {
                throw ValidationException::withMessages(['team_members' => 'Edit an existing learner’s LRN in the masterlist instead of replacing their identity.']);
            }
            if ($selectedProfile && $existingMember->learner_contestant_id === null) {
                throw ValidationException::withMessages(['team_members' => 'An existing member without a learner profile cannot be linked here. Edit the learner details in the masterlist.']);
            }
            $matchedIds[$existingMember->id] = true;
            $member['learner_contestant_id'] ??= $existingMember->learner_contestant_id;
            if ($existingMember->learner_contestant_id && $learnerId === null) {
                $learner = $existingMember->learnerContestant;
                if ($learner !== null && $learner->lrn === null) {
                    $learner->update(['full_name' => Str::upper(trim($member['name']))]);
                }
            }
            if ($existingMember->absent_at !== null) {
                $member['absence_reason'] = $existingMember->absence_reason;
                $member['absent_at'] = $existingMember->absent_at;
                $member['absent_by'] = $existingMember->absent_by;
            }
        }
        unset($member);

        return $teamMembers;
    }

    private function selectedLearner(int $id, string $name, ?string $lrn): LearnerContestant
    {
        $learner = LearnerContestant::query()->lockForUpdate()->findOrFail($id);
        $user = Auth::user();
        if ($user && $user->hasRole('registrar') && ! $user->hasAnyRole(['super_admin', 'RTWG_admin'])) {
            $hasEntries = $learner->contestants()->exists() || $learner->teamMembers()->exists();
            $hasAssignedEntry = $learner->contestants()->whereHas('contest.registrars', fn ($query) => $query->where('users.id', $user->id))->exists()
                || $learner->teamMembers()->whereHas('contestant.contest.registrars', fn ($query) => $query->where('users.id', $user->id))->exists();
            if ($hasEntries && ! $hasAssignedEntry) {
                throw ValidationException::withMessages(['learner_contestant_id' => 'This learner is not available for your assigned contests.']);
            }
        }
        if (mb_strtolower(trim($learner->full_name)) !== mb_strtolower(trim($name))
            || trim((string) $learner->lrn) !== trim((string) $lrn)) {
            throw ValidationException::withMessages(['learner_contestant_id' => 'The name and LRN must match the selected learner profile.']);
        }

        return $learner;
    }

    private function recordTeamMemberHistory(Contestant $contestant, Contest $contest): void
    {
        foreach ($contestant->teamMembers()->with('learnerContestant')->get() as $member) {
            if ($member->learnerContestant?->lrn !== null) {
                $this->recordEventHistory($member->learnerContestant, $contestant, $contest);
            }
        }
    }

    private function recordEventHistory(
        LearnerContestant $learner,
        Contestant $contestant,
        Contest $contest
    ): void {
        $conferenceName = trim((string) $contestant->conference_name);
        if ($conferenceName === '') {
            throw ValidationException::withMessages([
                'conference_name' => 'Enter the current RSPC conference name to record learner history.',
            ]);
        }
        $contestName = $contest->category->name.' · '.$contest->level.' · '.$contest->language;
        $history = $learner->eventHistories()
            ->where('conference_name', $conferenceName)
            ->where('contest_name', $contestName)
            ->first() ?? $learner->eventHistories()->make();
        $history->fill([
            'conference_name' => $conferenceName,
            'contest_name' => $contestName,
            'contest_id' => $contest->id,
            'contestant_id' => $contestant->id,
            'registration_id' => $contestant->registration_id,
            'source' => 'registration',
        ])->saveOrFail();
    }

    private function teamSchool(array $teamMembers): string
    {
        $schools = [];

        foreach ($teamMembers as $member) {
            $school = trim((string) ($member['school'] ?? ''));
            if ($school !== '') {
                $schools[strtolower($school)] ??= $school;
            }
        }

        return reset($schools) ?: 'NO SCHOOL';
    }

    private function ensureRegistrarAssigned(Contest $contest): void
    {
        $user = Auth::user();

        if (
            $user
            && $user->hasRole('registrar')
            && ! $user->hasAnyRole(['super_admin', 'RTWG_admin'])
            && ! $contest->registrars()->where('users.id', $user->id)->exists()
        ) {
            throw ValidationException::withMessages([
                'contest' => 'This registrar is not assigned to the contest.',
            ]);
        }
    }
}
