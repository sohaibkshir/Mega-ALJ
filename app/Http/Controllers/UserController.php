<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserPermissionsRequest;
use App\Models\Permission;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\PermissionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(): View
    {
        $this->authorize('viewAny', User::class);

        $users = User::query()
            ->with('permissions')
            ->orderBy('id')
            ->get();

        return view('users.index', compact('users'));
    }

    public function store(StoreUserRequest $request, AuditLogger $auditLogger): RedirectResponse
    {
        $user = User::create($request->validated() + ['is_active' => true]);

        $auditLogger->log(
            action: 'user.created',
            auditable: $user,
            newValues: [
                'name' => $user->name,
                'username' => $user->username,
                'job_title' => $user->job_title,
                'email' => $user->email,
            ],
        );

        return redirect()->route('users.index')->with('status', "تم إنشاء حساب {$user->name} بنجاح.");
    }

    public function toggleActive(Request $request, User $user, AuditLogger $auditLogger): RedirectResponse
    {
        $this->authorize('toggleActive', $user);

        $oldActive = $user->is_active;
        $user->update(['is_active' => ! $oldActive]);

        $auditLogger->log(
            action: 'user.status_changed',
            auditable: $user,
            oldValues: ['is_active' => $oldActive],
            newValues: ['is_active' => $user->is_active],
            reason: $request->input('reason'),
        );

        $state = $user->is_active ? 'تفعيل' : 'إيقاف';

        return redirect()->route('users.index')->with('status', "تم {$state} حساب {$user->name}.");
    }

    public function editPermissions(User $user): View
    {
        $this->authorize('managePermissions', User::class);

        $permissions = Permission::query()->orderBy('group')->orderBy('id')->get()->groupBy('group');
        $assigned = $user->permissions->keyBy('id');

        return view('users.permissions', compact('user', 'permissions', 'assigned'));
    }

    public function updatePermissions(
        UpdateUserPermissionsRequest $request,
        User $user,
        PermissionService $permissionService,
    ): RedirectResponse {
        $data = $request->validated();

        $permissionService->syncUserPermissions(
            targetUser: $user,
            permissionsInput: $data['permissions'] ?? [],
            actor: $request->user(),
            reason: $data['reason'] ?? null,
        );

        return redirect()->route('users.permissions.edit', $user)
            ->with('status', "تم تحديث صلاحيات {$user->name} وحفظها في سجل العمليات.");
    }
}
