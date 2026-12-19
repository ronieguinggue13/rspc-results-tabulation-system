<?php

namespace App\Services;

use App\Support\CoachList;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class AcademyAttendanceService
{
    public function rows(Collection $learners): Collection
    {
        $rows = collect();
        $coaches = [];

        foreach ($learners as $row) {
            $entry = $row['entry'];
            $learner = $row['learner'];
            $categoryCode = $row['contest']->eventLevelMediumCode();
            $rows->push([
                'category_code' => $categoryCode,
                'role' => 'Learner',
                'name' => $learner->name ?? $learner->full_name,
                'number' => $learner->learnerContestant?->lrn,
                'division' => $entry->division->code,
                'school' => $learner->school ?: $entry->school,
                'role_order' => 0,
            ]);

            foreach (CoachList::parse($entry->coach) as $name) {
                $key = json_encode([
                    $row['contest']->id,
                    $entry->division_id,
                    Str::lower(trim((string) $entry->school)),
                    Str::lower($name),
                ], JSON_THROW_ON_ERROR);
                $coaches[$key] ??= [
                    'category_code' => $categoryCode,
                    'role' => 'Coach (provisional)',
                    'name' => $name,
                    'number' => null,
                    'division' => $entry->division->code,
                    'school' => $entry->school,
                    'role_order' => 1,
                ];
            }
        }

        return $rows->concat(array_values($coaches))->sortBy([
            ['category_code', 'asc'],
            ['role_order', 'asc'],
            ['name', 'asc'],
            ['division', 'asc'],
            ['school', 'asc'],
        ])->values();
    }
}
