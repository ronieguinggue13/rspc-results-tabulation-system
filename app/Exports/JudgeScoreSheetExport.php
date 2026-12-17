<?php

namespace App\Exports;

use App\Models\Contest;
use App\Models\Judge;
use App\Support\ScoreComponents;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;

class JudgeScoreSheetExport implements FromCollection, WithHeadings
{
    public function __construct(
        private readonly Contest $contest,
        private readonly Judge $judge,
        private readonly ?int $phase
    ) {}

    public function collection(): Collection
    {
        $criteria = $this->contest->criteria()->orderBy('sort')->get();

        if ($criteria->isEmpty()) {
            $criteria = $this->contest->category->criteria()->orderBy('sort')->get();
        }

        $rows = collect();

        $contestants = $this->contest->contestants()
            ->when(in_array($this->contest->category->type, ['individual', 'group'], true), fn ($query) => $query->where('full_name', '!=', 'NO ENTRY'))
            ->with(['division'])->orderBy('id')->get();
        foreach ($contestants as $contestant) {
            $row = [
                'code' => $contestant->pen_name,
                'division' => $contestant->division->code,
            ];

            foreach ($criteria as $criterion) {
                $score = $this->contest->scores()
                    ->where('contestant_id', $contestant->id)
                    ->where('judge_id', $this->judge->id)
                    ->where('phase_key', $this->phase ?? 0)
                    ->where('criterion_id', $criterion->id)
                    ->first();
                $precision = ScoreComponents::usesPublishingSections($this->contest, $criterion) ? 4 : 2;
                $row[$criterion->name] = $score ? number_format((float) $score->raw_score, $precision, '.', '') : null;
            }

            $rows->push($row);
        }

        return $rows;
    }

    public function headings(): array
    {
        $criteria = $this->contest->criteria()->orderBy('sort')->get();

        if ($criteria->isEmpty()) {
            $criteria = $this->contest->category->criteria()->orderBy('sort')->get();
        }

        return [
            'Blind Code',
            'Division',
            ...$criteria->pluck('name')->all(),
        ];
    }
}
