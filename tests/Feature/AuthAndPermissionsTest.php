<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Sale;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class AuthAndPermissionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
    }

    public function test_active_user_can_login_with_username_and_logout_with_audit_log(): void
    {
        $user = User::factory()->create([
            'username' => 'office1',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->get('/login')->assertOk()->assertSee('تسجيل الدخول');

        $this->post('/login', [
            'login' => 'office1',
            'password' => 'Secret123!',
        ])->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('audit_log', [
            'user_id' => $user->id,
            'action' => 'auth.login',
        ]);

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->assertDatabaseHas('audit_log', [
            'user_id' => $user->id,
            'action' => 'auth.logout',
        ]);
    }

    public function test_invalid_login_shows_error_and_logs_failure(): void
    {
        User::factory()->create([
            'username' => 'office1',
            'password' => 'Secret123!',
        ]);

        $response = $this->from('/login')->post('/login', [
            'login' => 'office1',
            'password' => 'wrong',
        ]);

        $response->assertRedirect('/login');
        $response->assertSessionHasErrors('login');
        $this->assertGuest();
        $this->assertDatabaseHas('audit_log', [
            'action' => 'auth.login_failed',
        ]);
    }

    public function test_inactive_user_cannot_login_or_hold_active_permissions(): void
    {
        $user = User::factory()->create([
            'username' => 'disabled1',
            'password' => 'Secret123!',
            'is_active' => false,
        ]);

        $perm = Permission::where('key', 'sales.create')->firstOrFail();
        $user->permissions()->attach($perm->id);

        $this->assertFalse($user->hasPermission('sales.create'));

        $this->post('/login', [
            'login' => 'disabled1',
            'password' => 'Secret123!',
        ])->assertSessionHasErrors('login');

        $this->assertGuest();
    }

    public function test_user_management_requires_users_manage_permission_and_logs_audit(): void
    {
        $actor = User::factory()->create(['username' => 'mgr']);
        $other = User::factory()->create(['username' => 'staff']);

        $this->actingAs($actor)->get('/users')->assertForbidden();

        $managePerm = Permission::where('key', 'users.manage')->firstOrFail();
        $actor->permissions()->attach($managePerm->id, ['granted_by' => $actor->id]);

        $this->actingAs($actor)->get('/users')->assertOk();

        $this->actingAs($actor)->post('/users', [
            'name' => 'موظف جديد',
            'username' => 'newstaff',
            'job_title' => 'موظف مكتب',
            'email' => 'newstaff@example.local',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertRedirect('/users');

        $created = User::where('username', 'newstaff')->firstOrFail();
        $this->assertDatabaseHas('audit_log', [
            'user_id' => $actor->id,
            'action' => 'user.created',
            'auditable_id' => $created->id,
        ]);

        // Cannot toggle own account
        $this->actingAs($actor)->post("/users/{$actor->id}/toggle-active")->assertForbidden();

        // Can toggle another user's account
        $this->actingAs($actor)->post("/users/{$other->id}/toggle-active")->assertRedirect('/users');
        $this->assertFalse($other->fresh()->is_active);
    }

    public function test_temporary_and_permanent_permissions_are_enforced_and_audited(): void
    {
        $manager = User::factory()->create(['username' => 'gm', 'job_title' => 'موظف']);
        $target = User::factory()->create(['username' => 'emp1']);

        $permManage = Permission::where('key', 'permissions.manage')->firstOrFail();
        $salesCreate = Permission::where('key', 'sales.create')->firstOrFail();
        $salesApprove = Permission::where('key', 'sales.approve')->firstOrFail();

        $manager->permissions()->attach($permManage->id, ['granted_by' => $manager->id]);

        $this->actingAs($manager)
            ->post("/users/{$target->id}/permissions", [
                'reason' => 'تفويض مؤقت',
                'permissions' => [
                    $salesCreate->id => ['enabled' => '1', 'expires_at' => null],
                    $salesApprove->id => ['enabled' => '1', 'expires_at' => now()->addHour()->format('Y-m-d H:i:s')],
                ],
            ])
            ->assertRedirect("/users/{$target->id}/permissions");

        $this->assertTrue($target->hasPermission('sales.create'));
        $this->assertTrue($target->hasPermission('sales.approve'));

        // Expire the temporary permission directly to verify expiry enforcement
        $target->permissions()->updateExistingPivot($salesApprove->id, [
            'expires_at' => now()->subMinute(),
        ]);

        $this->assertFalse($target->hasPermission('sales.approve'));
        $this->assertSame(1, AuditLog::where('action', 'user.permissions_updated')->count());
    }

    public function test_audit_log_page_requires_audit_view_permission(): void
    {
        $user = User::factory()->create(['username' => 'viewer']);
        $this->actingAs($user)->get('/audit-logs')->assertForbidden();

        $perm = Permission::where('key', 'audit.view')->firstOrFail();
        $user->permissions()->attach($perm->id);

        $this->actingAs($user)->get('/audit-logs')->assertOk()->assertSee('سجل العمليات');
    }

    public function test_sale_policy_forbids_self_approval_and_checks_permission(): void
    {
        $approver = User::factory()->create(['username' => 'approver']);
        $approvePerm = Permission::where('key', 'sales.approve')->firstOrFail();
        $approver->permissions()->attach($approvePerm->id);

        $ownSale = new Sale(['method' => 'cash', 'status' => 'pending', 'total' => 1000]);
        $ownSale->user_id = $approver->id;

        $otherSale = new Sale(['method' => 'cash', 'status' => 'pending', 'total' => 1000]);
        $otherSale->user_id = $approver->id + 999;

        $this->assertFalse(Gate::forUser($approver)->allows('approve', $ownSale));
        $this->assertTrue(Gate::forUser($approver)->allows('approve', $otherSale));
    }
}
