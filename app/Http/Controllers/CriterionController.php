<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateCriteriaRequest;
use App\Models\AuditLog;
use App\Models\ContestCategory;
use App\Models\Criterion;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CriterionController extends Controller
{
    public function index(): View
    {
        $categories = ContestCategory::query()
            ->with(['criteria' => fn ($query) => $query->orderBy('sort')])
            ->orderBy('name')
            ->get();

        return view('admin.criteria.index', ['categories' => $categories]);
    }

    public function update(
        UpdateCriteriaRequest $request,
        ContestCategory $category
    ): RedirectResponse {
        $criteria = $request->validated('criteria');

        DB::transaction(function () use ($category, $criteria, $request): void {
            $oldCriteria = $category->criteria()->orderBy('sort')->get()->map(
                fn (Criterion $criterion): array => [
                    'id' => $criterion->id,
                    'group_name' => $criterion->group_name,
                    'name' => $criterion->name,
                    'max_points' => (float) $criterion->max_points,
                    'sort' => $criterion->sort,
                ]
            )->all();

            foreach ($criteria as $row) {
                $criterion = $category->criteria()->whereKey($row['id'])->first();

                if (! $criterion) {
                    throw ValidationException::withMessages([
                        'criteria' => 'A criterion does not belong to this category.',
                    ]);
                }

                $criterion->update([
                    'group_name' => $row['group_name'],
                    'name' => $row['name'],
                    'max_points' => (float) $row['max_points'],
                    'sort' => (int) $row['sort'],
                ]);
            }

            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'updated_category_criteria',
                'model' => ContestCategory::class,
                'model_id' => (string) $category->id,
                'old' => ['criteria' => $oldCriteria],
                'new' => ['criteria' => $criteria],
                'ip' => (string) $request->ip(),
            ]);
        });

        return back()->with('status', 'Category criteria updated.');
    }
}
