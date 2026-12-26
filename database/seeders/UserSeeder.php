<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(PermissionSeeder::class);

        $defaultPassword = (string) env('SEED_DEFAULT_PASSWORD', 'Demo@12345');

        $admin = User::query()->updateOrCreate(
            ['username' => 'admin'],
            [
                'name' => 'المدير العام',
                'job_title' => 'المدير العام',
                'email' => 'admin@example.local',
                'password' => $defaultPassword,
                'is_active' => true,
            ],
        );

        $admin->permissions()->sync(
            Permission::query()->pluck('id')->mapWithKeys(fn (int $id) => [
                $id => ['granted_by' => $admin->id, 'expires_at' => null],
            ])->all(),
        );

        $employee = User::query()->updateOrCreate(
            ['username' => 'staff1'],
            [
                'name' => 'موظف المكتب',
                'job_title' => 'موظف مكتب',
                'email' => 'staff1@example.local',
                'password' => $defaultPassword,
                'is_active' => true,
            ],
        );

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
