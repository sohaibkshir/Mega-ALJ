<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('users.manage');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('users.manage');
    }

    public function toggleActive(User $user, User $target): bool
    {
        return $user->hasPermission('users.manage') && $user->id !== $target->id;
    }

    public function managePermissions(User $user): bool
    {
        return $user->hasPermission('permissions.manage');
    }
}
