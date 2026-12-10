<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;

class CertificatesExport implements FromCollection, WithHeadings
{
    public function __construct(private readonly array $winners) {}

    public function collection(): Collection
    {
        return collect($this->winners)->map(fn (array $winner): array => [
            'rank' => $winner['rank'],
            'division' => $winner['division_code'],
            'contest' => $winner['contest_name'],
            'contestant' => $winner['contestant_name'],
            'pen_name' => $winner['pen_name'],
        ]);
    }

    public function headings(): array
    {
        return ['Rank', 'Division', 'Contest', 'Contestant', 'Blind Code'];
    }
}
