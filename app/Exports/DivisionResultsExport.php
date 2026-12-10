<?php

namespace App\Exports;

use App\Models\Division;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;

class DivisionResultsExport implements FromCollection, WithHeadings
{
    public function __construct(private readonly Division $division) {}

    public function collection(): Collection
    {
        return $this->division->contestants()
            ->with(['contest.category', 'finalResult'])
            ->get()
            ->filter(fn ($contestant): bool => $contestant->finalResult !== null
                && $contestant->contest->category->type !== 'school_paper'
            )
            ->map(fn ($contestant): array => [
                'division' => $this->division->code,
                'contest' => $contestant->contest->category->name,
                'level' => $contestant->contest->level,
                'language' => $contestant->contest->language,
                'blind_code' => $contestant->pen_name,
                'rank' => $contestant->finalResult->final_rank,
                'disqualified' => $contestant->finalResult->is_disqualified ? 'Yes' : 'No',
            ]);
    }

    public function headings(): array
    {
        return ['Division', 'Contest', 'Level', 'Language', 'Blind Code', 'Rank', 'Disqualified'];
    }
}
