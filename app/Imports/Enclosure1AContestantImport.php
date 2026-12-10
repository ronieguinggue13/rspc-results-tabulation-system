<?php

namespace App\Imports;

use App\Services\Enclosure1AContestantImportService;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class Enclosure1AContestantImport implements ToCollection, WithHeadingRow
{
    private int $sheetNumber = 0;

    private array $report = [
        'rows_processed' => 0,
        'imported' => 0,
        'failed' => 0,
        'errors' => [],
        'warnings' => [],
    ];

    public function __construct(private readonly Enclosure1AContestantImportService $importService) {}

    public function collection(Collection $rows): void
    {
        $sheetNumber = ++$this->sheetNumber;
        $sheetReport = $this->importService->importRows($rows);

        foreach (['errors', 'warnings'] as $detailType) {
            foreach ($sheetReport[$detailType] as &$detail) {
                $detail['sheet'] = $sheetNumber;
            }

            unset($detail);
        }

        $this->report['rows_processed'] += $sheetReport['rows_processed'];
        $this->report['imported'] += $sheetReport['imported'];
        $this->report['failed'] += $sheetReport['failed'];
        $this->report['errors'] = [
            ...$this->report['errors'],
            ...$sheetReport['errors'],
        ];
        $this->report['warnings'] = [
            ...$this->report['warnings'],
            ...$sheetReport['warnings'],
        ];

        $this->report['errors'] = array_slice($this->report['errors'], 0, 100);
        $this->report['warnings'] = array_slice($this->report['warnings'], 0, 100);
    }

    public function report(): array
    {
        return $this->report;
    }
}
