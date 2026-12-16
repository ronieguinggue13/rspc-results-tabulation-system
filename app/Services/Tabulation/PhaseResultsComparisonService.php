<?php

namespace App\Services\Tabulation;

use App\Models\Contest;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class PhaseResultsComparisonService
{
    public function __construct(private readonly ContestTabulationService $tabulation) {}

    public function forContest(Contest $contest): array
    {
        $contest->loadMissing(['category', 'phaseVerifications', 'contestants.phaseCodes']);
        $contestants = $contest->contestants->keyBy('id');
        $savedResults = $contest->phaseResults()
            ->orderByRaw('CASE WHEN rank IS NULL THEN 1 ELSE 0 END')
            ->orderBy('rank')
            ->orderBy('contestant_id')
            ->get()
            ->groupBy('phase');
        $phases = [];

        foreach ([1, 2, 3] as $phase) {
            $verified = $contest->isPhaseVerified($phase);
            $error = null;
            $results = [];

            if ($verified) {
                $results = $savedResults->get($phase, collect())->map(fn ($result): array => [
                    'contestant_id' => $result->contestant_id,
                    'rank' => $result->rank,
                    'total_score' => $result->total_score,
                    'is_disqualified' => false,
                ])->all();
            } elseif (! $contest->canScorePhase($phase)) {
                $error = in_array($contest->status, ['locked', 'published'], true)
                    ? 'This phase is not verified and the contest is closed.'
                    : 'Available after Phase '.($phase - 1).' is verified.';
            } else {
                try {
                    $results = $this->tabulation->previewPhase($contest, $phase);
                } catch (ValidationException $exception) {
                    $error = implode(' ', collect($exception->errors())->flatten()->all());
                } catch (InvalidArgumentException $exception) {
                    $error = $exception->getMessage();
                }
            }

            $rows = collect($results)->map(function (array $result) use ($contestants, $phase): array {
                $contestant = $contestants->get($result['contestant_id']);

                return [
                    'code' => $contestant?->phaseCodes->firstWhere('phase', $phase)?->code
                        ?? $contestant?->pen_name
                        ?? "Entry {$result['contestant_id']}",
                    'rank' => $result['rank'],
                    'total_score' => $result['total_score'],
                    'is_disqualified' => $result['is_disqualified'],
                ];
            })->all();

            $phases[] = [
                'phase' => $phase,
                'verified' => $verified,
                'error' => $error,
                'rows' => $rows,
            ];
        }

        return $phases;
    }
}
