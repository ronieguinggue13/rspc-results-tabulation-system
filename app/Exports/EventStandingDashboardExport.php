<?php

namespace App\Exports;

use App\Services\EventStandingDashboardService;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

class EventStandingDashboardExport implements Export, WithMultipleSheets
{
    public function __construct(private readonly array $data) {}

    public function sheets(): array
    {
        $summary = collect([
            ['Events', $this->data['summary']['contest_count']],
            ['Individual', $this->data['summary']['individual_count']],
            ['Group', $this->data['summary']['group_count']],
            ['Locked', $this->data['summary']['locked_count']],
            ['Published', $this->data['summary']['published_count']],
            ['Filters', $this->data['filterDescription'] ?? 'None'],
        ]);
        $sheets = [
            new EventStandingDashboardSheet('Summary', ['Metric', 'Count'], $summary),
            new EventStandingDashboardSheet('Overall', ['Rank', 'Division Code', 'Division', 'Points'],
                collect($this->data['standings'])->map(fn (array $row) => [
                    $row['rank'], $row['division_code'], $row['division_name'], $row['total_points'],
                ])),
        ];

        foreach (array_keys(EventStandingDashboardService::LENSES) as $lens) {
            if ($lens === 'overall') {
                continue;
            }

            $sheets[] = new EventStandingDashboardSheet(
                match ($lens) {
                    'elementary_english' => 'Elementary English',
                    'elementary_filipino' => 'Elementary Filipino',
                    'elementary' => 'Elementary',
                    'secondary_english' => 'Secondary English',
                    'secondary_filipino' => 'Secondary Filipino',
                    'secondary' => 'Secondary',
                },
                ['Rank', 'Division Code', 'Division', 'Top 5', 'Rank Sum', 'Best'],
                collect($this->data['topFiveStandings'][$lens])->map(fn (array $row) => [
                    $row['standing_rank'], $row['division_code'], $row['division_name'],
                    $row['top_five_count'], $row['rank_sum'], $row['best_rank'],
                ]),
            );
        }

        $sheets[] = new EventStandingDashboardSheet(
            'Category Events',
            ['Category', 'Type', 'Level', 'Medium', 'Entries', 'Status'],
            $this->data['contests']->map(fn ($contest) => [
                $contest->category->name, $contest->category->type, $contest->level,
                $contest->language, $contest->contestants_count, $contest->status,
            ]),
        );

        return $sheets;
    }
}

class EventStandingDashboardSheet extends DefaultValueBinder implements FromCollection, WithCustomValueBinder, WithHeadings, WithStrictNullComparison, WithTitle
{
    public function __construct(
        private readonly string $sheetTitle,
        private readonly array $columns,
        private readonly Collection $rows,
    ) {}

    public function title(): string
    {
        return $this->sheetTitle;
    }

    public function headings(): array
    {
        return $this->columns;
    }

    public function collection(): Collection
    {
        return $this->rows;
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
