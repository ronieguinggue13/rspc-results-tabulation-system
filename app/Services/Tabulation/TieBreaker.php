<?php

namespace App\Services\Tabulation;

use InvalidArgumentException;

class TieBreaker
{
    public function compare(array $firstRanks, array $secondRanks): int
    {
        $this->validateRanks($firstRanks);
        $this->validateRanks($secondRanks);

        $highestPlace = max([...array_values($firstRanks), ...array_values($secondRanks)]);

        for ($place = 1; $place <= $highestPlace; $place++) {
            $firstCount = count(array_filter($firstRanks, static fn (int $rank): bool => $rank === $place));
            $secondCount = count(array_filter($secondRanks, static fn (int $rank): bool => $rank === $place));

            if ($firstCount !== $secondCount) {
                return $firstCount > $secondCount ? -1 : 1;
            }
        }

        if ($firstRanks[3] !== $secondRanks[3]) {
            return $firstRanks[3] < $secondRanks[3] ? -1 : 1;
        }

        return 0;
    }

    private function validateRanks(array $ranks): void
    {
        foreach ([1, 2, 3] as $phase) {
            if (! isset($ranks[$phase]) || ! is_int($ranks[$phase]) || $ranks[$phase] < 1) {
                throw new InvalidArgumentException('Tie-break ranks must contain positive integer ranks for phases 1–3.');
            }
        }
    }
}
