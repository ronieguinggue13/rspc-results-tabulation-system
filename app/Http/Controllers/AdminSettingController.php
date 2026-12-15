<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreUserAccountRequest;
use App\Http\Requests\UpdatePlacementPointsRequest;
use App\Models\AuditLog;
use App\Models\ContestCategory;
use App\Models\Judge;
use App\Models\User;
use App\Services\EventWideJudgeAssignmentService;
use App\Services\PlacementPointsService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class AdminSettingController extends Controller
{
    public function index(): View
    {
        $points = app(PlacementPointsService::class)->get();
        $logs = AuditLog::query()
            ->with('user')
            ->latest()
            ->paginate(30);
        $users = User::query()
            ->with(['roles', 'judge.contests.category'])
            ->orderBy('name')
            ->paginate(20, ['*'], 'users_page');
        $roles = Role::query()->orderBy('name')->get();

        return view('admin.settings.index', [
            'points' => $points,
            'logs' => $logs,
            'users' => $users,
            'roles' => $roles,
            'events' => ContestCategory::query()->whereHas('contests')->orderBy('type')->orderBy('name')->get(),
        ]);
    }

    public function assignJudgeEvents(Request $request, User $user, EventWideJudgeAssignmentService $service): RedirectResponse
    {
        if (! $user->hasRole('judge') || ! $user->judge) {
            return back()->withErrors(['judge' => 'This account does not have an active judge profile.']);
        }

        $validated = $request->validate([
            'events' => ['required', 'array', 'min:1'],
            'events.*' => ['required', 'integer', 'distinct', 'exists:contest_categories,id'],
        ]);
        $result = $service->assignToCategories($validated['events'], [$user->judge->id], (int) $request->user()->id, (string) $request->ip());

        return back()->with('status', "Judge event assignments saved: {$result['added']} phase assignment(s) added; {$result['skipped']} validated or locked phase assignment(s) skipped.");
    }

    public function updatePlacementPoints(
        UpdatePlacementPointsRequest $request,
        PlacementPointsService $service
    ): RedirectResponse {
        $service->update(
            $request->validated(),
            (int) $request->user()->id,
            (string) $request->ip()
        );

        return back()->with('status', 'Placement points updated.');
    }

    public function storeUser(StoreUserAccountRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($validated, $request): void {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
            ]);
            $user->syncRoles($validated['roles']);

            if (in_array('judge', $validated['roles'], true)) {
                Judge::updateOrCreate(
                    ['user_id' => $user->id],
                    ['name' => $validated['name']]
                );
            }

            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'created_user_account',
                'model' => User::class,
                'model_id' => (string) $user->id,
                'old' => null,
                'new' => [
                    'name' => $user->name,
                    'email' => $user->email,
                    'roles' => $validated['roles'],
                ],
                'ip' => (string) $request->ip(),
            ]);
        });

        return back()->with('status', 'User account created.');
    }

    public function updateUser(
        StoreUserAccountRequest $request,
        User $user
    ): RedirectResponse {
        $validated = $request->validated();

        DB::transaction(function () use ($validated, $request, $user): void {
            $old = [
                'name' => $user->name,
                'email' => $user->email,
                'roles' => $user->getRoleNames()->all(),
            ];
            $user->update([
                'name' => $validated['name'],
                'email' => $validated['email'],
            ]);

            if (! empty($validated['password'])) {
                $user->update(['password' => Hash::make($validated['password'])]);
            }

            $user->syncRoles($validated['roles']);

            if (in_array('judge', $validated['roles'], true)) {
                Judge::updateOrCreate(
                    ['user_id' => $user->id],
                    ['name' => $validated['name']]
                );
            }

            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'updated_user_account',
                'model' => User::class,
                'model_id' => (string) $user->id,
                'old' => $old,
                'new' => [
                    'name' => $user->name,
                    'email' => $user->email,
                    'roles' => $validated['roles'],
                ],
                'ip' => (string) $request->ip(),
            ]);
        });

        return back()->with('status', 'User account updated.');
    }

    public function destroyUser(User $user): RedirectResponse
    {
        abort_if($user->id === auth()->id(), 403, 'You cannot delete your own account.');

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => 'deleted_user_account',
            'model' => User::class,
            'model_id' => (string) $user->id,
            'old' => [
                'name' => $user->name,
                'email' => $user->email,
                'roles' => $user->getRoleNames()->all(),
            ],
            'new' => null,
            'ip' => (string) request()->ip(),
        ]);

        $user->delete();

        return back()->with('status', 'User account deleted.');
    }
}
