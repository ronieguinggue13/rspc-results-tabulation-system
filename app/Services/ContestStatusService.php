<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Contest;
use App\Models\StandingPublication;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ContestStatusService
{
    public function change(Contest $contest, string $action, int $userId, string $ipAddress, ?string $reason = null): Contest
    {
        $oldStatus = $contest->status;

        $newStatus = match ($action) {
            'lock' => $this->lockStatus($contest),
            'unlock' => $this->unlockStatus($contest),
            'publish' => $this->publishStatus($contest),
        };

        return DB::transaction(function () use (
            $contest,
            $oldStatus,
            $newStatus,
            $userId,
            $ipAddress,
            $reason
        ): Contest {
            $lockedContest = Contest::query()->lockForUpdate()->findOrFail($contest->id);

            if ($lockedContest->status !== $oldStatus) {
                throw ValidationException::withMessages([
                    'contest' => 'The contest status changed before this action completed. Refresh and try again.',
                ]);
            }

            $oldPublicAccess = $lockedContest->public_results_open;
            $changes = ['status' => $newStatus];
            $revokedAwards = [];
            $revokedStandings = [];
            if ($oldStatus === 'published' || $newStatus === 'published') {
                $changes['public_results_open'] = false;
            }
            if ($oldStatus === 'locked' && $newStatus === 'ongoing') {
                $changes['validator_confirmed_at'] = null;
                $changes['validator_confirmed_by'] = null;
                $changes['confirmed_results_printed_at'] = null;
                $revokedAwards = $lockedContest->specialAwardPublications()->pluck('award_title')->all();
                $lockedContest->specialAwardPublications()->delete();
                $standings = StandingPublication::query()->whereHas('contests', fn ($query) => $query->where('contests.id', $lockedContest->id))->get();
                $revokedStandings = $standings->map(fn (StandingPublication $publication): array => [
                    'dashboard_type' => $publication->dashboard_type,
                    'lens' => $publication->lens,
                ])->all();
                foreach ($standings as $publication) {
                    $publication->delete();
                }
            }
            $lockedContest->update($changes);

            $newValues = ['status' => $newStatus];
            if ($reason !== null) {
                $newValues['reason'] = $reason;
            }
            if ($revokedAwards !== []) {
                $newValues['revoked_special_awards'] = $revokedAwards;
            }
            if ($revokedStandings !== []) {
                $newValues['revoked_standings'] = $revokedStandings;
            }

            $oldValues = ['status' => $oldStatus];
            if (array_key_exists('public_results_open', $changes)) {
                $oldValues['public_results_open'] = $oldPublicAccess;
                $newValues['public_results_open'] = false;
            }

            AuditLog::create([
                'user_id' => $userId,
                'action' => "changed_contest_status_from_{$oldStatus}_to_{$newStatus}",
                'model' => Contest::class,
                'model_id' => (string) $lockedContest->id,
                'old' => $oldValues,
                'new' => $newValues,
                'ip' => $ipAddress,
            ]);

            return $lockedContest;
        });
    }

    public function setPublicResultsAccess(Contest $contest, bool $open, int $userId, string $ipAddress): void
    {
        DB::transaction(function () use ($contest, $open, $userId, $ipAddress): void {
            $lockedContest = Contest::query()->lockForUpdate()->findOrFail($contest->id);
            if ($lockedContest->status !== 'published') {
                throw ValidationException::withMessages([
                    'contest' => 'Only published contests can be opened to the public.',
                ]);
            }
            if ($lockedContest->public_results_open === $open) {
                throw ValidationException::withMessages([
                    'contest' => 'Public access is already in the requested state. Refresh and try again.',
                ]);
            }

            $lockedContest->update(['public_results_open' => $open]);
            AuditLog::create([
                'user_id' => $userId,
                'action' => $open ? 'opened_public_results' : 'closed_public_results',
                'model' => Contest::class,
                'model_id' => (string) $lockedContest->id,
                'old' => ['public_results_open' => ! $open],
                'new' => ['public_results_open' => $open],
                'ip' => $ipAddress,
            ]);
        });
    }

    private function lockStatus(Contest $contest): string
    {
        if (! in_array($contest->status, ['draft', 'ongoing'], true)) {
            throw ValidationException::withMessages([
                'action' => 'Only draft or ongoing contests can be locked.',
            ]);
        }

        return 'locked';
    }

    private function unlockStatus(Contest $contest): string
    {
        if (! in_array($contest->status, ['locked', 'published'], true)) {
            throw ValidationException::withMessages([
                'action' => 'Only locked or published contests can be unlocked.',
            ]);
        }

        return $contest->status === 'published' ? 'locked' : 'ongoing';
    }

    private function publishStatus(Contest $contest): string
    {
        if ($contest->status !== 'locked') {
            throw ValidationException::withMessages([
                'action' => 'A contest must be locked before it can be published.',
            ]);
        }

        return 'published';
    }
}
