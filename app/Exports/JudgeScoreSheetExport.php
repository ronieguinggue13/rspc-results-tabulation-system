<?php

namespace App\Exports;

use App\Models\Contest;
use App\Models\Judge;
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

        foreach ($this->contest->contestants()->with(['division'])->orderBy('id')->get() as $contestant) {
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
                $row[$criterion->name] = $score?->raw_score;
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
