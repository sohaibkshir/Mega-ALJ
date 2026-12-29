<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $overrideId = DB::table('permissions')->where('key', 'sales.discount_override')->value('id');

        if (! $overrideId) {
            $overrideId = DB::table('permissions')->insertGetId([
                'key' => 'sales.discount_override',
                'label' => 'تجاوز سقف التخفيض',
                'group' => 'المبيعات',
            ]);
        }

        $admin = DB::table('users')->where('username', 'admin')->first();

        if ($admin) {
            $exists = DB::table('user_permissions')
                ->where('user_id', $admin->id)
                ->where('permission_id', $overrideId)
                ->exists();

            if (! $exists) {
                DB::table('user_permissions')->insert([
                    'user_id' => $admin->id,
                    'permission_id' => $overrideId,
                    'granted_by' => $admin->id,
                    'expires_at' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        $approveId = DB::table('permissions')->where('key', 'sales.approve')->value('id');

        if ($approveId) {
            DB::table('user_permissions')->where('permission_id', $approveId)->delete();
            DB::table('permissions')->where('id', $approveId)->delete();
        }

        DB::table('sales')
            ->where('status', 'pending')
            ->update(['status' => 'rejected', 'updated_at' => now()]);
    }

    public function down(): void
    {
        $approveId = DB::table('permissions')->where('key', 'sales.approve')->value('id');

        if (! $approveId) {
            $approveId = DB::table('permissions')->insertGetId([
                'key' => 'sales.approve',
                'label' => 'الموافقة على التخفيض والآجل',
                'group' => 'المبيعات',
            ]);
        }

        $overrideId = DB::table('permissions')->where('key', 'sales.discount_override')->value('id');

        if ($overrideId) {
            DB::table('user_permissions')->where('permission_id', $overrideId)->delete();
            DB::table('permissions')->where('id', $overrideId)->delete();
        }
    }
};
