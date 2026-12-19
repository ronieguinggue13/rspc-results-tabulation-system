<?php

namespace App\Services;

use App\Models\AcademyDesignation;
use App\Models\AcademyDocumentChecklist;
use App\Models\AcademyTwg;
use App\Models\AuditLog;
use App\Models\ContestCategory;
use App\Models\SchoolOfficeOption;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AcademyTwgService
{
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'designation' => ['required', 'string', 'max:255'],
            'employee_number' => ['nullable', 'string', 'max:50'],
            'division_id' => ['nullable', 'integer', 'exists:divisions,id'],
            'school_office' => ['nullable', 'string', 'max:255'],
            'contest_categories' => ['required', 'array', 'min:1', function (string $attribute, mixed $value, \Closure $fail): void {
                if (is_array($value) && in_array('not_applicable', $value, true) && count($value) > 1) {
                    $fail('Not applicable cannot be combined with contest categories.');
                }
            }],
            'contest_categories.*' => ['required', 'distinct', Rule::in([
                'not_applicable', ...ContestCategory::query()->pluck('id')->map(fn ($id): string => (string) $id)->all(),
            ])],
        ];
    }

    public function save(array $data, User $actor, string $ip, ?AcademyTwg $twg = null): AcademyTwg
    {
        return DB::transaction(function () use ($data, $actor, $ip, $twg): AcademyTwg {
            $school = trim((string) ($data['school_office'] ?? ''));
            if ($school !== '' && ! SchoolOfficeOption::query()->whereRaw('LOWER(TRIM(name)) = LOWER(?)', [$school])->exists()) {
                SchoolOfficeOption::create(['name' => $school]);
            }
            $designation = trim($data['designation']);
            if (! AcademyDesignation::query()->whereRaw('LOWER(TRIM(name)) = LOWER(?)', [$designation])->exists()) {
                AcademyDesignation::create(['name' => $designation]);
            }

            $action = $twg ? 'updated_academy_twg' : 'enrolled_academy_twg';
            $twg ??= new AcademyTwg;
            $categories = $data['contest_categories'];
            unset($data['contest_categories']);
            $data['categories_not_applicable'] = in_array('not_applicable', $categories, true);
            $twg->fill($data)->save();
            $twg->categories()->sync($data['categories_not_applicable'] ? [] : $categories);
            $this->audit($twg, $actor, $ip, $action);

            return $twg;
        });
    }

    public function delete(AcademyTwg $twg, User $actor, string $ip): void
    {
        DB::transaction(function () use ($twg, $actor, $ip): void {
            $this->audit($twg, $actor, $ip, 'removed_academy_twg');
            AcademyDocumentChecklist::query()->where('participant_key', 'twg:'.$twg->id)->delete();
            $twg->delete();
        });
    }

    private function audit(AcademyTwg $twg, User $actor, string $ip, string $action): void
    {
        AuditLog::create([
            'user_id' => $actor->id,
            'action' => $action,
            'model' => AcademyTwg::class,
            'model_id' => $twg->id,
            'old' => null,
            'new' => null,
            'ip' => $ip,
        ]);
    }
}
