<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Contestant;
use App\Models\FinalResult;
use App\Models\SchoolPaperOffense;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SchoolPaperOffenseService
{
    public function record(
        Contestant $contestant,
        int $userId,
        string $ipAddress,
        ?string $note = null
    ): SchoolPaperOffense {
        if ($contestant->contest->category->type !== 'school_paper') {
            throw ValidationException::withMessages([
                'contestant' => 'Plagiarism offenses are tracked only for school-paper entries.',
            ]);
        }

        return DB::transaction(function () use ($contestant, $userId, $ipAddress, $note): SchoolPaperOffense {
            $count = (int) SchoolPaperOffense::query()
                ->where('contestant_id', $contestant->id)
                ->max('offense_count');
            $nextCount = $count + 1;
            $action = match ($nextCount) {
                1 => 'disqualified',
                2 => 'notify_sds',
                default => 'three_year_ban',
            };

            $offense = SchoolPaperOffense::create([
                'contestant_id' => $contestant->id,
                'offense_count' => $nextCount,
                'action' => $action,
                'note' => $note,
            ]);

            if ($action === 'disqualified') {
                FinalResult::query()->updateOrCreate(
                    ['contest_id' => $contestant->contest_id, 'contestant_id' => $contestant->id],
                    ['is_disqualified' => true, 'dq_reason' => 'plagiarism']
                );
            }

            AuditLog::create([
                'user_id' => $userId,
                'action' => 'recorded_school_paper_plagiarism_offense',
                'model' => SchoolPaperOffense::class,
                'model_id' => (string) $offense->id,
                'old' => ['offense_count' => $count],
                'new' => ['offense_count' => $nextCount, 'action' => $action],
                'ip' => $ipAddress,
            ]);

            return $offense;
        });
    }
}
