<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

class CliniquingExport extends DefaultValueBinder implements FromCollection, WithCustomValueBinder, WithHeadings
{
    public function __construct(private readonly Collection $learners, private readonly bool $attendance) {}

    public function collection(): Collection
    {
        return $this->learners->values()->map(function (array $row, int $index): array {
            $learner = $row['learner'];
            $entry = $row['entry'];
            $contest = $row['contest'];
            $values = [
                $index + 1,
                $learner->name ?? $learner->full_name,
                $learner->learnerContestant?->lrn,
                $learner->gender,
                $entry->division->code,
                $learner->school ?: $entry->school,
                $entry->schoolPaperOrStation($contest->category),
                $contest->category->name,
                $contest->level,
                $contest->language,
                $row['result']?->final_rank,
                $row['is_national_qualifier'] ? 'Yes' : 'No',
                ucfirst($contest->status),
            ];
            if ($this->attendance) {
                $values[] = null;
            }

            return $values;
        });
    }

    public function headings(): array
    {
        $headings = ['No.', 'Learner-contestant', 'LRN', 'Gender/Sex', 'Division', 'School', 'School Paper / Station', 'Contest', 'Level', 'Medium', 'Rank', 'National qualifier', 'Status'];
        if ($this->attendance) {
            $headings[] = 'Signature';
        }

        return $headings;
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }
}
