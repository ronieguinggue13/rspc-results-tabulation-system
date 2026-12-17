<?php

namespace App\Exports;

use App\Models\Contest;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;

class OfficialResultsExport implements FromCollection, WithHeadings
{
    public function __construct(private readonly Contest $contest) {}

    public function collection(): Collection
    {
        $limit = $this->contest->category->type === 'school_paper' ? 5 : 3;

        return $this->contest->finalResults()
            ->with(['contestant.division'])
            ->where('is_disqualified', false)
            ->whereNotNull('final_rank')
            ->whereHas('contestant', fn ($query) => $query->where('full_name', '!=', 'NO ENTRY'))
            ->orderBy('final_rank')
            ->limit($limit)
            ->get()
            ->map(fn ($result): array => [
                'rank' => $result->final_rank,
                'code' => $result->contestant->pen_name,
                'division' => $result->contestant->division->code,
                'registration_id' => $result->contestant->registration_id,
                'complete_name' => $result->contestant->full_name,
                'rank_sum_or_score' => $result->rank_sum,
                'tiebreak_note' => $result->tiebreak_note,
            ]);
    }

    public function headings(): array
    {
        return ['Rank', 'Blind Code', 'Division', 'Registration ID', 'Complete Name', 'Rank Sum / Score', 'Committee Note'];
    }
}
