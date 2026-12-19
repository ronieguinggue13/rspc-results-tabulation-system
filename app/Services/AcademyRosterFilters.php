<?php

namespace App\Services;

use App\Models\ContestCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AcademyRosterFilters
{
    public function validate(Request $request): array
    {
        $validated = $request->validate([
            'filters' => ['nullable', 'array:participant_type,category_id,division_id,name,document_status'],
            'filters.participant_type' => ['nullable', Rule::in(['learner', 'coach', 'twg', 'speaker_internal', 'speaker_external'])],
            'filters.category_id' => ['nullable', 'integer', Rule::exists('contest_categories', 'id')->whereIn('type', ['individual', 'group'])],
            'filters.division_id' => ['nullable', 'integer', 'exists:divisions,id'],
            'filters.name' => ['nullable', 'string', 'max:255'],
            'filters.document_status' => ['nullable', Rule::in(['complete', 'missing_any', 'missing_authority', 'missing_legal'])],
        ]);

        return $validated['filters'] ?? [];
    }

    public function categories(): Collection
    {
        return ContestCategory::query()->whereIn('type', ['individual', 'group'])->orderBy('name')->get();
    }

    public function apply(Collection $rows, array $filters, Collection $checklists): Collection
    {
        return $rows->filter(function (array $row) use ($filters, $checklists): bool {
            if (($filters['participant_type'] ?? null) && $row['participant_type'] !== $filters['participant_type']) {
                return false;
            }
            if (($filters['category_id'] ?? null) && ! in_array((int) $filters['category_id'], $row['category_ids'], true)) {
                return false;
            }
            if (($filters['division_id'] ?? null) && (int) $row['division_id'] !== (int) $filters['division_id']) {
                return false;
            }
            if (! $this->matchesName($row['name'], $filters['name'] ?? null)) {
                return false;
            }
            $checklist = $checklists->get($row['participant_key']);
            $authority = $checklist?->authority_to_travel ?? false;
            $legal = $checklist?->legal_basis ?? false;

            return match ($filters['document_status'] ?? null) {
                'complete' => $authority && $legal,
                'missing_any' => ! $authority || ! $legal,
                'missing_authority' => ! $authority,
                'missing_legal' => ! $legal,
                default => true,
            };
        })->values();
    }

    public function matchesName(string $name, ?string $search): bool
    {
        $words = preg_split('/\s+/u', trim((string) $search), -1, PREG_SPLIT_NO_EMPTY);
        $name = Str::lower($name);
        foreach ($words as $word) {
            if (! str_contains($name, Str::lower($word))) {
                return false;
            }
        }

        return true;
    }
}
