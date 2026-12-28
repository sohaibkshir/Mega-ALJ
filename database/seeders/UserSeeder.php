<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(PermissionSeeder::class);

        $defaultPassword = (string) config('app.seed_default_password');

        if ($defaultPassword === '' || mb_strlen($defaultPassword) < 12) {
            throw new RuntimeException('يجب ضبط SEED_DEFAULT_PASSWORD بطول 12 حرفاً على الأقل قبل تشغيل UserSeeder.');
        }

        $admin = User::query()->firstOrCreate(
            ['username' => 'admin'],
            [
                'name' => 'المدير العام',
                'job_title' => 'المدير العام',
                'email' => 'admin@example.local',
                'password' => $defaultPassword,
                'is_active' => true,
            ],
        );

        if ($admin->wasRecentlyCreated) {
            $admin->permissions()->sync(
                Permission::query()->pluck('id')->mapWithKeys(fn (int $id) => [
                    $id => ['granted_by' => $admin->id, 'expires_at' => null],
                ])->all(),
            );
        }

        $employee = User::query()->firstOrCreate(
            ['username' => 'staff1'],
            [
                'name' => 'موظف المكتب',
                'job_title' => 'موظف مكتب',
                'email' => 'staff1@example.local',
                'password' => $defaultPassword,
                'is_active' => true,
            ],
        );

        if ($employee->wasRecentlyCreated) {
            $staffPermissions = Permission::query()
                ->whereIn('key', ['sales.create', 'sales.discount'])
                ->pluck('id');

            $employee->permissions()->sync(
                $staffPermissions->mapWithKeys(fn (int $id) => [
                    $id => ['granted_by' => $admin->id, 'expires_at' => null],
                ])->all(),
            );
        }
    }
}
