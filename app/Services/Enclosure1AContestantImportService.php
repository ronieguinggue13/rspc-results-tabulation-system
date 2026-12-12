<?php

namespace App\Services;

use App\Models\Contest;
use App\Models\ContestCategory;
use App\Models\Division;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Enclosure1AContestantImportService
{
    private const REQUIRED_HEADINGS = [
        'level',
        'category',
        'medium',
        'name',
        'coach',
        'school',
        'division',
    ];

    private const MAX_REPORT_DETAILS = 100;

    public function __construct(private readonly ContestantRegistrationService $registrationService) {}

    public function importRows(Collection $rows): array
    {
        $report = [
            'rows_processed' => 0,
            'imported' => 0,
            'failed' => 0,
            'errors' => [],
            'warnings' => [],
        ];

        if ($rows->isEmpty()) {
            $this->recordFailure($report, 1, 'The workbook contains no data rows.');

            return $report;
        }

        $headings = $rows->first() instanceof Collection
            ? $rows->first()->keys()->all()
            : array_keys((array) $rows->first());
        $missingHeadings = array_values(array_diff(self::REQUIRED_HEADINGS, $headings));
        if (! $this->hasAnyHeading($headings, ['gender', 'sex', 'gender_sex', 'sex_gender', 'gender_and_sex'])) {
            $missingHeadings[] = 'gender or sex';
        }

        if ($missingHeadings !== []) {
            $this->recordFailure(
                $report,
                1,
                'Missing required headings: '.implode(', ', $missingHeadings).'.'
            );

            return $report;
        }

        $categoriesByName = $this->categoryLookup();
        $divisionsByLabel = $this->divisionLookup();
        $contestsByKey = $this->contestLookup();

        foreach ($rows as $offset => $row) {
            $row = $row instanceof Collection ? $row : collect((array) $row);

            if ($this->isBlankRow($row)) {
                continue;
            }

            $rowNumber = (int) $offset + 2;
            $report['rows_processed']++;
            $rowErrors = [];

            $level = $this->normalizeLevel($this->cell($row, 'level'));
            $language = $this->normalizeLanguage($this->cell($row, 'medium'));
            $categoryName = $this->cell($row, 'category');
            $divisionLabel = $this->cell($row, 'division');
            $name = $this->cell($row, 'name');
            $school = $this->cell($row, 'school');
            $coach = $this->cell($row, 'coach');
            $gender = $this->normalizeGender(
                $this->firstCell($row, ['gender', 'sex', 'gender_sex', 'sex_gender', 'gender_and_sex'])
            );
            $stationName = $this->firstCell($row, ['station_name', 'station']);
            $schoolPaperName = $this->firstCell($row, ['school_paper_name', 'school_paper']);
            $registrationId = $this->cell($row, 'registration_id');

            foreach ([
                'Level' => $this->cell($row, 'level'),
                'Category' => $categoryName,
                'Medium' => $this->cell($row, 'medium'),
                'Name' => $name,
                'Coach' => $coach,
                'School' => $school,
                'Division' => $divisionLabel,
            ] as $field => $value) {
                if ($value === '') {
                    $rowErrors[] = "{$field} is required.";
                }
            }

            if ($name !== '' && mb_strlen($name) > 255) {
                $rowErrors[] = 'Name must not exceed 255 characters.';
            }

            if ($school !== '' && mb_strlen($school) > 255) {
                $rowErrors[] = 'School must not exceed 255 characters.';
            }

            if ($coach !== '' && mb_strlen($coach) > 255) {
                $rowErrors[] = 'Coach must not exceed 255 characters.';
            }

            if ($gender !== '' && mb_strlen($gender) > 30) {
                $rowErrors[] = 'Gender must not exceed 30 characters.';
            }

            if ($stationName !== '' && mb_strlen($stationName) > 255) {
                $rowErrors[] = 'Station name must not exceed 255 characters.';
            }

            if ($schoolPaperName !== '' && mb_strlen($schoolPaperName) > 255) {
                $rowErrors[] = 'School paper name must not exceed 255 characters.';
            }

            if ($registrationId !== '' && mb_strlen($registrationId) > 50) {
                $rowErrors[] = 'Registration ID must not exceed 50 characters.';
            }

            if ($registrationId !== '' && \App\Models\Contestant::query()->where('registration_id', $registrationId)->exists()) {
                $rowErrors[] = 'Registration ID already exists.';
            }

            if ($level === null) {
                $rowErrors[] = 'Level must be Elem/Elementary or Sec/Secondary.';
            }

            if ($language === null) {
                $rowErrors[] = 'Medium must be English or Filipino.';
            }

            $categoryKey = $this->normalize($categoryName);
            $category = $categoriesByName[$categoryKey] ?? null;

            if ($category === null && $categoryName !== '') {
                $rowErrors[] = 'Category is unknown or ambiguous.';
            }

            $divisionKey = $this->normalize($divisionLabel);
            $division = $divisionsByLabel[$divisionKey] ?? null;

            if ($division === null && $divisionLabel !== '') {
                $rowErrors[] = 'Division is unknown or ambiguous; use its division code.';
            }

            $contest = null;

            if ($category !== null && $level !== null && $language !== null) {
                $contestKey = $category->id.'|'.$level.'|'.$language;
                $contest = $contestsByKey[$contestKey] ?? null;

                if ($contest === null) {
                    $rowErrors[] = 'No contest is configured for this category, level, and medium.';
                }
            }

            if ($category !== null && $category->type === 'school_paper' && $schoolPaperName === '') {
                $schoolPaperName = $name;
            }

            if ($category !== null && $category->type === 'school_paper' && $schoolPaperName === '') {
                $rowErrors[] = 'School paper name is required.';
            }

            if ($category !== null && $category->usesStationName()) {
                $schoolPaperName = '';
            }

            if ($rowErrors !== []) {
                $this->recordFailure($report, $rowNumber, implode(' ', $rowErrors));

                continue;
            }

            try {
                $this->registrationService->register($contest, [
                    'registration_id' => $registrationId === '' ? null : $registrationId,
                    'division_id' => $division->id,
                    'full_name' => $name,
                    'gender' => $gender === '' ? null : $gender,
                    'school' => $school,
                    'coach' => $coach,
                    'school_paper_name' => $schoolPaperName === '' ? null : $schoolPaperName,
                    'station_name' => $stationName === '' ? null : $stationName,
                    'team_members' => [],
                ]);
                $report['imported']++;

                if ($category->usesStationName() && $stationName === '') {
                    $this->recordWarning(
                        $report,
                        $rowNumber,
                        'Broadcast entry imported without a station name; edit the registration to add it.'
                    );
                }

                if ($category->type === 'group') {
                    $this->recordWarning(
                        $report,
                        $rowNumber,
                        'Group entry imported without roster members; add its roster before tabulation.'
                    );
                }
            } catch (ValidationException $exception) {
                $messages = collect($exception->errors())->flatten()->all();
                $this->recordFailure($report, $rowNumber, implode(' ', $messages));
            }
        }

        return $report;
    }

    private function categoryLookup(): array
    {
        $lookup = [];

        foreach (ContestCategory::query()->where('is_active', true)->get() as $category) {
            $this->addLookup($lookup, $category->name, $category);
        }

        return $lookup;
    }

    private function divisionLookup(): array
    {
        $lookup = [];

        foreach (Division::query()->get() as $division) {
            $this->addLookup($lookup, $division->code, $division);
            $this->addLookup($lookup, $division->name, $division);
        }

        return $lookup;
    }

    private function contestLookup(): array
    {
        $lookup = [];

        foreach (Contest::query()->with('category')->get() as $contest) {
            $lookup[$contest->category_id.'|'.$contest->level.'|'.$contest->language] = $contest;
        }

        return $lookup;
    }

    private function addLookup(array &$lookup, string $label, mixed $value): void
    {
        $key = $this->normalize($label);

        if (array_key_exists($key, $lookup) && $lookup[$key] !== $value) {
            $lookup[$key] = null;

            return;
        }

        $lookup[$key] ??= $value;
    }

    private function normalizeLevel(string $value): ?string
    {
        return match ($this->normalize($value)) {
            'elem', 'elementary' => 'Elementary',
            'sec', 'secondary' => 'Secondary',
            default => null,
        };
    }

    private function normalizeLanguage(string $value): ?string
    {
        return match ($this->normalize($value)) {
            'eng', 'english' => 'English',
            'fil', 'filipino' => 'Filipino',
            default => null,
        };
    }

    private function normalizeGender(string $value): string
    {
        return match ($this->normalize($value)) {
            'm', 'male' => 'Male',
            'f', 'female' => 'Female',
            default => $value,
        };
    }

    private function normalize(string $value): string
    {
        return Str::lower(trim($value));
    }

    private function cell(Collection $row, string $heading): string
    {
        $value = $row->get($heading);

        return is_scalar($value) ? trim((string) $value) : '';
    }

    private function firstCell(Collection $row, array $headings): string
    {
        foreach ($headings as $heading) {
            $value = $this->cell($row, $heading);

            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    private function hasAnyHeading(array $headings, array $aliases): bool
    {
        foreach ($aliases as $alias) {
            if (in_array($alias, $headings, true)) {
                return true;
            }
        }

        return false;
    }

    private function isBlankRow(Collection $row): bool
    {
        return $row->every(
            fn ($value): bool => $value === null || (is_string($value) && trim($value) === '')
        );
    }

    private function recordFailure(array &$report, ?int $row, string $message): void
    {
        $report['failed']++;

        if (count($report['errors']) < self::MAX_REPORT_DETAILS) {
            $report['errors'][] = ['row' => $row, 'message' => $message];
        }
    }

    private function recordWarning(array &$report, int $row, string $message): void
    {
        if (count($report['warnings']) < self::MAX_REPORT_DETAILS) {
            $report['warnings'][] = ['row' => $row, 'message' => $message];
        }
    }
}
