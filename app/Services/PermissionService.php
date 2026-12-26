<?php

namespace App\Services;

use App\Models\Permission;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class PermissionService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<int, array{enabled?: mixed, expires_at?: ?string}>  $permissionsInput
     */
    public function syncUserPermissions(
        User $targetUser,
        array $permissionsInput,
        User $actor,
        ?string $reason = null,
    ): void {
        DB::transaction(function () use ($targetUser, $permissionsInput, $actor, $reason): void {
            $oldKeys = $targetUser->activePermissionKeys();
            $allPermissions = Permission::query()->get()->keyBy('id');
            $syncData = [];

            foreach ($permissionsInput as $permissionId => $row) {
                if (empty($row['enabled']) || ! $allPermissions->has((int) $permissionId)) {
                    continue;
                }

                $syncData[(int) $permissionId] = [
                    'granted_by' => $actor->id,
                    'expires_at' => ! empty($row['expires_at']) ? $row['expires_at'] : null,
                ];
            }

            $targetUser->permissions()->sync($syncData);
            $targetUser->refresh();

            $this->auditLogger->log(
                action: 'user.permissions_updated',
                auditable: $targetUser,
                oldValues: ['permissions' => $oldKeys],
                newValues: ['permissions' => $targetUser->activePermissionKeys()],
                reason: $reason,
                userId: $actor->id,
            );
        });
    }
}
