<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $existingId = DB::table('permissions')->where('key', 'sales.list')->value('id');

        if (! $existingId) {
            $existingId = DB::table('permissions')->insertGetId([
                'key' => 'sales.list',
                'label' => 'عرض قائمة المبيعات والمقبوضات',
                'group' => 'المبيعات',
            ]);
        }

        $admin = DB::table('users')->where('username', 'admin')->first();

        if ($admin) {
            $hasPivot = DB::table('user_permissions')
                ->where('user_id', $admin->id)
                ->where('permission_id', $existingId)
                ->exists();

            if (! $hasPivot) {
                DB::table('user_permissions')->insert([
                    'user_id' => $admin->id,
                    'permission_id' => $existingId,
                    'granted_by' => $admin->id,
                    'expires_at' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        $permissionId = DB::table('permissions')->where('key', 'sales.list')->value('id');

        if ($permissionId) {
            DB::table('user_permissions')->where('permission_id', $permissionId)->delete();
            DB::table('permissions')->where('id', $permissionId)->delete();
        }
    }
};
