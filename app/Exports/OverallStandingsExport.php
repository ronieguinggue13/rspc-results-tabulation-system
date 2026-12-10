<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;

class OverallStandingsExport implements FromCollection, WithHeadings
{
    public function __construct(private readonly array $standings) {}

    public function collection(): Collection
    {
        return collect($this->standings)->map(fn (array $division): array => [
            'rank' => $division['rank'],
            'division_code' => $division['division_code'],
            'division_name' => $division['division_name'],
            'total_points' => $division['total_points'],
            'breakdown' => collect($division['contest_breakdown'])
                ->map(fn (array $entry): string => "Contest {$entry['contest_id']}: Rank {$entry['rank']} ({$entry['points_awarded']} pts)")
                ->implode('; '),
        ]);
    }

    public function headings(): array
    {
        return ['Overall Rank', 'Division Code', 'Division', 'Total Points', 'Contest Breakdown'];
    }
}
