<?php

namespace App\Imports;

use App\Models\AcademyTwg;
use App\Models\ContestCategory;
use App\Models\Division;
use App\Models\User;
use App\Services\AcademyTwgService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class AcademyTwgImport implements ToCollection, WithHeadingRow
{
    private int $sheet = 0;

    private array $report = ['created' => 0, 'updated' => 0, 'failed' => 0, 'errors' => []];

    public function __construct(
        private readonly AcademyTwgService $twgs,
        private readonly User $actor,
        private readonly string $ip,
    ) {}

    public function collection(Collection $rows): void
    {
        $sheet = ++$this->sheet;
        if ($rows->isEmpty()) {
            $this->fail($sheet, 1, 'The sheet contains no data rows.');

            return;
        }

        $missing = array_diff(
            ['name', 'designation', 'employee_number', 'division', 'school_office', 'contest_categories'],
            $rows->first()->keys()->all(),
        );
        if ($missing !== []) {
            $this->fail($sheet, 1, 'Missing required headings: '.implode(', ', $missing).'.');

            return;
        }

        $divisions = Division::query()->get(['id', 'name', 'code']);
        $categories = ContestCategory::query()->get(['id', 'name']);
        foreach ($rows as $offset => $row) {
            $values = $row->map(fn ($value): string => is_scalar($value) ? trim((string) $value) : '');
            if ($values->every(fn (string $value): bool => $value === '')) {
                continue;
            }
            $number = (int) $offset + 2;
            $divisionLabel = $values['division'];
            $divisionMatches = $divisionLabel === '' ? collect() : $divisions->filter(
                fn (Division $division): bool => mb_strtolower(trim($division->name)) === mb_strtolower($divisionLabel)
                    || mb_strtolower(trim($division->code)) === mb_strtolower($divisionLabel)
            );
            if ($divisionLabel !== '' && $divisionMatches->count() !== 1) {
                $this->fail($sheet, $number, 'Division must match exactly one division name or code.');

                continue;
            }

            $selectedCategories = [];
            $categoryError = null;
            foreach (explode(';', $values['contest_categories']) as $label) {
                $label = trim($label);
                if ($label === '') {
                    continue;
                }
                if (strcasecmp($label, 'Not applicable') === 0) {
                    $selectedCategories[] = 'not_applicable';

                    continue;
                }
                $matches = $categories->filter(fn (ContestCategory $category): bool => preg_match('/^id:\s*(\d+)$/i', $label, $match)
                    ? (int) $match[1] === $category->id
                    : mb_strtolower(trim($category->name)) === mb_strtolower($label));
                if ($matches->count() !== 1) {
                    $categoryError = 'Category "'.$label.'" must match exactly one category; use id: followed by its ID if needed.';
                    break;
                }
                $selectedCategories[] = (string) $matches->first()->id;
            }
            if ($categoryError !== null) {
                $this->fail($sheet, $number, $categoryError);

                continue;
            }

            $data = [
                'name' => $values['name'],
                'designation' => $values['designation'],
                'employee_number' => $values['employee_number'] === '' ? null : $values['employee_number'],
                'division_id' => $divisionMatches->first()?->id,
                'school_office' => $values['school_office'] === '' ? null : $values['school_office'],
                'contest_categories' => $selectedCategories,
            ];
            $validator = Validator::make($data, AcademyTwgService::rules());
            if ($validator->fails()) {
                $this->fail($sheet, $number, implode(' ', $validator->errors()->all()));

                continue;
            }

            $column = $data['employee_number'] !== null ? 'employee_number' : 'name';
            $matches = AcademyTwg::query()->whereRaw("LOWER(TRIM({$column})) = LOWER(?)", [$data[$column]])->limit(2)->get();
            if ($matches->count() > 1) {
                $this->fail($sheet, $number, 'More than one TWG matches the '.$column.'; resolve the duplicate before importing.');

                continue;
            }

            $existing = $matches->first();
            $this->twgs->save($validator->validated(), $this->actor, $this->ip, $existing);
            $this->report[$existing ? 'updated' : 'created']++;
        }
    }

    public function report(): array
    {
        return $this->report;
    }

    private function fail(int $sheet, int $row, string $message): void
    {
        $this->report['failed']++;
        if (count($this->report['errors']) < 100) {
            $this->report['errors'][] = compact('sheet', 'row', 'message');
        }
    }
}
