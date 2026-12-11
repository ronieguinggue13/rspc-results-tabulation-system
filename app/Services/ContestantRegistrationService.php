<?php

namespace App\Services;

use App\Models\Contest;
use App\Models\Contestant;
use App\Models\PhaseCode;
use App\Services\Tabulation\PhaseCodeGenerator;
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
        return DB::transaction(function () use ($contest, $data): Contestant {
            $lockedContest = Contest::query()
                ->with('category')
                ->lockForUpdate()
                ->findOrFail($contest->id);

            $user = Auth::user();

            if (
                $user
                && $user->hasRole('registrar')
                && ! $user->hasAnyRole(['super_admin', 'RTWG_admin'])
                && ! $lockedContest->registrars()->where('users.id', $user->id)->exists()
            ) {
                throw ValidationException::withMessages([
                    'contest' => 'This registrar is not assigned to the contest.',
                ]);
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

            if ($lockedContest->category->type === 'school_paper') {
                if ($divisionEntries->count() >= 5) {
                    throw ValidationException::withMessages([
                        'division_id' => 'A division may submit up to five entries in this school-paper section.',
                    ]);
                }
            } elseif ($divisionEntries->exists()) {
                throw ValidationException::withMessages([
                    'division_id' => 'This division already has an entry in this contest.',
                ]);
            }

            $contestant = $lockedContest->contestants()->create([
                'division_id' => $data['division_id'],
                'full_name' => $data['full_name'],
                'pen_name' => (string) Str::uuid(),
                'gender' => $data['gender'] ?? null,
                'school' => $data['school'],
                'coach' => $data['coach'],
                'school_paper_name' => $data['school_paper_name'] ?? null,
            ]);

            $teamMembers = $data['team_members'] ?? [];

            if ($lockedContest->category->type === 'group' && $teamMembers !== []) {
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

            return $contestant;
        });
    }
}
