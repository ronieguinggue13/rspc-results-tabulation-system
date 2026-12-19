<?php

namespace App\Services;

use App\Models\Contest;
use App\Models\Division;
use Illuminate\Http\Request;

class DashboardFilters
{
    public static function fromRequest(Request $request): array
    {
        return $request->validate([
            'contest_id' => ['nullable', 'integer', 'exists:contests,id'],
            'level' => ['nullable', 'string', 'max:255', 'exists:contests,level'],
            'language' => ['nullable', 'string', 'max:255', 'exists:contests,language'],
            'division_id' => ['nullable', 'integer', 'exists:divisions,id'],
        ]);
    }

    public static function options(array $types, ?array $categoryNames = null): array
    {
        $contests = Contest::query()->with('category')
            ->whereHas('category', fn ($query) => $query->whereIn('type', $types)
                ->when($categoryNames !== null, fn ($query) => $query->whereIn('name', $categoryNames)))
            ->orderBy('category_id')->orderBy('level')->orderBy('language')->orderBy('id')->get();

        return [
            'contests' => $contests,
            'levels' => $contests->pluck('level')->filter()->unique()->sort()->values(),
            'languages' => $contests->pluck('language')->filter()->unique()->sort()->values(),
            'divisions' => Division::query()->orderBy('name')->get(),
        ];
    }

    public static function describe(array $filters): string
    {
        $parts = [];
        if ($filters['contest_id'] ?? null) {
            $contest = Contest::query()->with('category')->findOrFail($filters['contest_id']);
            $parts[] = 'Contest: '.$contest->category->name.' ('.$contest->level.' / '.$contest->language.')';
        }
        if ($filters['level'] ?? null) {
            $parts[] = 'Level: '.$filters['level'];
        }
        if ($filters['language'] ?? null) {
            $parts[] = 'Medium: '.$filters['language'];
        }
        if ($filters['division_id'] ?? null) {
            $division = Division::query()->findOrFail($filters['division_id']);
            $parts[] = 'Division: '.$division->code.' - '.$division->name;
        }

        return $parts === [] ? 'None' : implode('; ', $parts);
    }
}
