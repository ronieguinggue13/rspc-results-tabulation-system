<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Contest;
use App\Models\Contestant;
use App\Models\FinalResult;
use App\Models\TimeRecord;
use App\Services\Tabulation\TimeDeductionCalculator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ContestantPenaltyService
{
    public function __construct(private readonly TimeDeductionCalculator $timeCalculator) {}

    public function save(
        Contest $contest,
        Contestant $contestant,
        array $input,
        int $userId,
        string $ipAddress
    ): void {
        if (in_array($contest->status, ['locked', 'published'], true)) {
            throw ValidationException::withMessages([
                'contest' => 'Time records and disqualifications cannot change after lock.',
            ]);
        }

        $seconds = (int) ($input['seconds_over_under'] ?? 0);
        $type = $this->timeType($contest);
        $timeResult = $type === null
            ? [
                'deduction_points' => 0,
                'deduction_target' => null,
                'ineligible_awards' => [],
            ]
            : $this->timeCalculator->calculate($type, $seconds);

        $disqualified = (bool) ($input['is_disqualified'] ?? false);
        $reason = $disqualified
            ? ($input['dq_reason'] ?? null)
            : (($input['dq_reason'] ?? null) === 'copyrighted_music_in_infomercial'
                ? 'copyrighted_music_in_infomercial'
                : null);

        DB::transaction(function () use (
            $contest,
            $contestant,
            $seconds,
            $timeResult,
            $disqualified,
            $reason,
            $userId,
            $ipAddress
        ): void {
            $oldTime = TimeRecord::query()
                ->where('contest_id', $contest->id)
                ->where('contestant_id', $contestant->id)
                ->first();
            $oldFinal = FinalResult::query()
                ->where('contest_id', $contest->id)
                ->where('contestant_id', $contestant->id)
                ->first();

            $timeRecord = TimeRecord::query()->updateOrCreate(
                [
                    'contest_id' => $contest->id,
                    'contestant_id' => $contestant->id,
                ],
                [
                    'seconds_over_under' => $seconds,
                    'deduction_points' => $timeResult['deduction_points'],
                ]
            );

            $final = FinalResult::query()->updateOrCreate(
                [
                    'contest_id' => $contest->id,
                    'contestant_id' => $contestant->id,
                ],
                [
                    'is_disqualified' => $disqualified,
                    'dq_reason' => $reason,
                ]
            );

            AuditLog::create([
                'user_id' => $userId,
                'action' => 'updated_contestant_penalty',
                'model' => Contestant::class,
                'model_id' => (string) $contestant->id,
                'old' => [
                    'time' => $oldTime ? $oldTime->only(['seconds_over_under', 'deduction_points']) : null,
                    'final' => $oldFinal ? $oldFinal->only(['is_disqualified', 'dq_reason']) : null,
                ],
                'new' => [
                    'time' => $timeRecord->only(['seconds_over_under', 'deduction_points']),
                    'final' => $final->only(['is_disqualified', 'dq_reason']),
                    'deduction_target' => $timeResult['deduction_target'],
                    'ineligible_awards' => $timeResult['ineligible_awards'],
                ],
                'ip' => $ipAddress,
            ]);
        });
    }

    private function timeType(Contest $contest): ?string
    {
        $name = strtolower($contest->category->name);

        return match (true) {
            str_contains($name, 'radio script') => 'radio',
            str_contains($name, 'tv script') => 'tv',
            str_contains($name, 'collaborative desktop') => 'collaborative_desktop_publishing',
            default => null,
        };
    }
}
