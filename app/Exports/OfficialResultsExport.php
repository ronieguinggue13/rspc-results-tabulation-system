<?php

namespace App\Exports;

use App\Models\Contest;
use App\Services\Reports\ReportDataService;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;

class OfficialResultsExport implements FromCollection, WithHeadings
{
    public function __construct(private readonly Contest $contest) {}

    public function collection(): Collection
    {
        return app(ReportDataService::class)->officialReportResults($this->contest)['results']
            ->flatMap(function ($result): array {
                $entry = $result->contestant;
                $names = $this->contest->category->type === 'group' && $entry->teamMembers->isNotEmpty()
                    ? $entry->teamMembers->pluck('name')->all()
                    : [$entry->full_name];

                return array_map(function ($name) use ($entry, $result): array {
                    $row = [
                        'rank' => $entry->announcedRankOverride?->rank ?? $result->final_rank,
                        'code' => $this->contest->category->type === 'group'
                            ? ($entry->phaseCodes->firstWhere('phase', 1)?->code ?? $entry->pen_name) : $entry->pen_name,
                        'division' => $entry->division->code,
                        'registration_id' => $entry->registration_id,
                        'complete_name' => $name,
                    ];
                    if ($this->contest->category->type === 'group') {
                        $row['team'] = $entry->full_name;
                    }

                    return $row + ['rank_sum_or_score' => $result->rank_sum, 'tiebreak_note' => $result->tiebreak_note];
                }, $names);
            });
    }

    public function headings(): array
    {
        $headings = ['Rank', 'Blind Code', 'Division', 'Registration ID', 'Complete Name'];
        if ($this->contest->category->type === 'group') {
            $headings[] = 'Team';
        }

        return [...$headings, 'Rank Sum / Score', 'Committee Note'];
    }
}
