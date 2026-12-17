<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Contest;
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

            $changes = ['status' => $newStatus];
            if ($oldStatus === 'locked' && $newStatus === 'ongoing') {
                $changes['validator_confirmed_at'] = null;
                $changes['validator_confirmed_by'] = null;
                $changes['confirmed_results_printed_at'] = null;
            }
            $lockedContest->update($changes);

            $newValues = ['status' => $newStatus];
            if ($reason !== null) {
                $newValues['reason'] = $reason;
            }

            AuditLog::create([
                'user_id' => $userId,
                'action' => "changed_contest_status_from_{$oldStatus}_to_{$newStatus}",
                'model' => Contest::class,
                'model_id' => (string) $lockedContest->id,
                'old' => ['status' => $oldStatus],
                'new' => $newValues,
                'ip' => $ipAddress,
            ]);

            return $lockedContest;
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
