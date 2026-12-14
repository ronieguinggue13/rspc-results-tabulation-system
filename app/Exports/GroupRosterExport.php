<?php

namespace App\Exports;

use App\Models\Contest;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;

class GroupRosterExport implements FromCollection, WithHeadings
{
    public function __construct(private readonly Contest $contest) {}

    public function collection(): Collection
    {
        $this->contest->loadMissing('category');

        return $this->contest->contestants()
            ->with(['division', 'teamMembers.learnerContestant'])
            ->orderBy('division_id')
            ->get()
            ->flatMap(fn ($contestant): Collection => $contestant->teamMembers->map(
                fn ($member): array => [
                    'level' => $this->contest->level,
                    'category' => $this->contest->category->name,
                    'medium' => $this->contest->language,
                    'name' => $member->name,
                    'gender' => $member->gender ?? $contestant->gender,
                    'coach' => $contestant->coach,
                    'school' => $member->school ?: $contestant->school,
                    'division' => $contestant->division->code,
                    'registration_id' => $contestant->registration_id,
                    'team_entry_name' => $contestant->full_name,
                    'team_member_id' => $member->id,
                    'role' => $member->role,
                    'school_paper_name' => $contestant->school_paper_name,
                    'station_name' => $contestant->station_name,
                    'lrn' => $member->learnerContestant?->lrn,
                    'conference_name' => $contestant->conference_name,
                ]
            ))
            ->values();
    }

    public function headings(): array
    {
        return [
            'Level',
            'Category',
            'Medium',
            'Name',
            'Gender',
            'Coach',
            'School',
            'Division',
            'Registration ID',
            'Team Entry Name',
            'Team Member ID',
            'Role',
            'School Paper Name',
            'Station Name',
            'LRN',
            'Conference Name',
        ];
    }
}
