<?php

namespace App\Services\Tabulation;

use App\Models\Contest;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class PhaseResultsComparisonService
{
    public function __construct(private readonly ContestTabulationService $tabulation) {}

    public function forContest(Contest $contest, bool $verifiedOnly = false): array
    {
        $contest->loadMissing(['category', 'phaseVerifications.verifier', 'contestants.division', 'contestants.phaseCodes']);
        $contestants = $contest->contestants->keyBy('id');
        $savedResults = $contest->phaseResults()
            ->orderedByRank()
            ->get()
            ->groupBy('phase');
        $phases = [];

        foreach ($contest->individualPhases() as $phase) {
            $verified = $contest->isPhaseVerified($phase);
            $verification = $contest->phaseVerifications->firstWhere('phase', $phase);
            $error = null;
            $results = [];

            if ($verified) {
                $results = $savedResults->get($phase, collect())->map(fn ($result): array => [
                    'contestant_id' => $result->contestant_id,
                    'rank' => $result->rank,
                    'total_score' => $result->total_score,
                    'is_disqualified' => false,
                ])->all();
            } elseif ($verifiedOnly) {
                $error = 'Not verified; results are not included.';
            } elseif (! $contest->canVerifyPhase($phase)) {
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
                    'name' => $contestant?->full_name ?? "Entry {$result['contestant_id']}",
                    'division' => $contestant?->division?->code ?? '—',
                ];
            })->all();

            $phases[] = [
                'phase' => $phase,
                'verified' => $verified,
                'verifier' => $verification?->verifier?->name,
                'verified_at' => $verification?->verified_at,
                'error' => $error,
                'rows' => $rows,
            ];
        }

        return $phases;
    }
}
