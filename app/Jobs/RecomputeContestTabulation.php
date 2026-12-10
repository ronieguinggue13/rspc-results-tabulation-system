<?php

namespace App\Jobs;

use App\Models\Contest;
use App\Services\Tabulation\ContestTabulationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RecomputeContestTabulation implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly int $contestId) {}

    public function handle(ContestTabulationService $tabulation): void
    {
        $contest = Contest::query()->findOrFail($this->contestId);
        $tabulation->recompute($contest);
    }
}
