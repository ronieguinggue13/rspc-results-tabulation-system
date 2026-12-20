<?php

namespace App\Services;

use App\Models\Contestant;
use App\Models\Judge;
use App\Models\TeamMember;
use App\Support\CoachList;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class AcademyAttendanceService
{
    public static function learnerKey(Contestant|TeamMember $learner): string
    {
        return $learner->learner_contestant_id
            ? 'learner:'.$learner->learner_contestant_id
            : ($learner instanceof TeamMember ? 'member:' : 'contestant:').$learner->id;
    }

    public function judges(): Collection
    {
        return Judge::query()
            ->whereHas('user.roles', fn ($query) => $query->where('name', 'judge')->where('guard_name', 'web'))
            ->with('contests')->get();
    }

    public function rows(Collection $learners, Collection $twgs, ?Collection $judges = null): Collection
    {
        $rows = collect();
        $coaches = [];

        foreach ($learners as $row) {
            $entry = $row['entry'];
            $learner = $row['learner'];
            $categoryCode = $row['contest']->eventLevelMediumCode();
            $typeOrder = match ($row['contest']->category->type) {
                'individual' => 0,
                'group' => 1,
                default => 2,
            };
            $rows->push([
                'participant_key' => self::learnerKey($learner),
                'participant_type' => 'learner',
                'category_ids' => [(int) $row['contest']->category_id],
                'category_code' => $categoryCode,
                'sort_code' => $categoryCode,
                'role' => match ($row['contest']->category->type) {
                    'individual' => 'Writer',
                    'group' => $learner->role ?: 'Role not recorded',
                    default => 'Learner',
                },
                'name' => $this->formatName($learner->name ?? $learner->full_name),
                'number' => $learner->learnerContestant?->lrn,
                'division' => $entry->division->code,
                'division_id' => $entry->division_id,
                'school' => $learner->school ?: $entry->school,
                'type_order' => $typeOrder,
                'role_order' => 0,
            ]);

            foreach (CoachList::parse($entry->coach) as $name) {
                $formattedName = $this->formatName($name);
                $key = json_encode([
                    $entry->division_id,
                    Str::lower(trim((string) $entry->school)),
                    $formattedName,
                ], JSON_THROW_ON_ERROR);
                $coaches[$key] ??= [
                    'participant_key' => 'coach:'.hash('sha256', $key),
                    'participant_type' => 'coach',
                    'category_ids' => [],
                    'codes' => [],
                    'role' => 'Coach',
                    'name' => $formattedName,
                    'number' => null,
                    'division' => $entry->division->code,
                    'division_id' => $entry->division_id,
                    'school' => $entry->school,
                    'role_order' => 1,
                ];
                $coaches[$key]['codes'][$categoryCode] = $typeOrder;
                $coaches[$key]['category_ids'][(int) $row['contest']->category_id] = true;
            }
        }

        foreach ($coaches as $coach) {
            $codes = $coach['codes'];
            uksort($codes, fn (string $first, string $second): int => ($codes[$first] <=> $codes[$second]) ?: strcmp($first, $second));
            unset($coach['codes']);
            $coach['category_ids'] = array_keys($coach['category_ids']);
            $coach['type_order'] = reset($codes);
            $coach['sort_code'] = array_key_first($codes);
            $coach['category_code'] = implode(', ', array_keys($codes));
            $rows->push($coach);
        }

        foreach ($twgs as $twg) {
            $rows->push([
                'participant_key' => 'twg:'.$twg->id,
                'participant_type' => 'twg',
                'category_ids' => $twg->categories->modelKeys(),
                'category_code' => null,
                'sort_code' => '',
                'role' => 'TWG',
                'name' => $this->formatName($twg->name),
                'number' => $twg->employee_number,
                'division' => $twg->division?->code ?? '—',
                'division_id' => $twg->division_id,
                'school' => $twg->school_office ?? '—',
                'type_order' => 3,
                'role_order' => 0,
            ]);
        }

        foreach ($judges ?? collect() as $judge) {
            $rows->push([
                'participant_key' => 'judge:'.$judge->id,
                'participant_type' => 'speaker_external',
                'category_ids' => $judge->contests->pluck('category_id')->unique()->values()->all(),
                'category_code' => null,
                'sort_code' => '',
                'role' => 'Resource Speaker (External)',
                'name' => $this->formatName($judge->name),
                'number' => null,
                'division' => '—',
                'division_id' => null,
                'school' => '—',
                'type_order' => 4,
                'role_order' => 0,
            ]);
        }

        return $rows->sortBy([
            ['type_order', 'asc'],
            ['sort_code', 'asc'],
            ['role_order', 'asc'],
            ['name', 'asc'],
            ['division', 'asc'],
            ['school', 'asc'],
        ])->values();
    }

    public function formatName(string $name): string
    {
        $name = trim($name);
        if (! str_contains($name, ',')) {
            $parts = preg_split('/\s+/u', $name, -1, PREG_SPLIT_NO_EMPTY);
            if (count($parts) > 1) {
                $name = array_pop($parts).', '.implode(' ', $parts);
            }
        }

        return Str::upper($name);
    }
}
