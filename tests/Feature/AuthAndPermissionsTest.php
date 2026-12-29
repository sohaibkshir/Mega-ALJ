<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Sale;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;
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
        $salesOverride = Permission::where('key', 'sales.discount_override')->firstOrFail();

        $manager->permissions()->attach($permManage->id, ['granted_by' => $manager->id]);

        $this->actingAs($manager)
            ->post("/users/{$target->id}/permissions", [
                'reason' => 'تفويض مؤقت',
                'permissions' => [
                    $salesCreate->id => ['enabled' => '1', 'expires_at' => null],
                    $salesOverride->id => ['enabled' => '1', 'expires_at' => now()->addHour()->format('Y-m-d H:i:s')],
                ],
            ])
            ->assertRedirect("/users/{$target->id}/permissions");

        $this->assertTrue($target->hasPermission('sales.create'));
        $this->assertTrue($target->hasPermission('sales.discount_override'));

        // Expire the temporary permission directly to verify expiry enforcement
        $target->permissions()->updateExistingPivot($salesOverride->id, [
            'expires_at' => now()->subMinute(),
        ]);

        $this->assertFalse($target->hasPermission('sales.discount_override'));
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

    public function test_sale_policy_checks_cancel_permission_and_status(): void
    {
        $user = User::factory()->create(['username' => 'canceller']);
        $cancelPerm = Permission::where('key', 'sales.cancel')->firstOrFail();
        $user->permissions()->attach($cancelPerm->id);

        $completedSale = new Sale(['method' => 'cash', 'status' => 'completed', 'total' => 1000]);
        $rejectedSale = new Sale(['method' => 'cash', 'status' => 'rejected', 'total' => 1000]);

        $this->assertTrue(Gate::forUser($user)->allows('cancel', $completedSale));
        $this->assertFalse(Gate::forUser($user)->allows('cancel', $rejectedSale));
        $this->assertNull(Permission::where('key', 'sales.approve')->first());
    }

    public function test_user_seeder_fails_when_seed_password_is_empty_or_too_short(): void
    {
        Config::set('app.seed_default_password', '');

        $emptyThrown = false;
        try {
            $this->seed(UserSeeder::class);
        } catch (RuntimeException) {
            $emptyThrown = true;
        }
        $this->assertTrue($emptyThrown, 'UserSeeder must fail when seed password is empty.');

        Config::set('app.seed_default_password', 'short12345');

        $shortThrown = false;
        try {
            $this->seed(UserSeeder::class);
        } catch (RuntimeException) {
            $shortThrown = true;
        }
        $this->assertTrue($shortThrown, 'UserSeeder must fail when seed password is shorter than 12 characters.');
    }

    public function test_user_seeder_does_not_overwrite_existing_user_password_or_active_status(): void
    {
        Config::set('app.seed_default_password', 'StrongPass#2026');
        $this->seed(UserSeeder::class);

        $admin = User::where('username', 'admin')->firstOrFail();
        $admin->update([
            'password' => 'CustomChanged#999',
            'is_active' => false,
        ]);
        $originalHash = $admin->fresh()->password;

        $this->seed(UserSeeder::class);

        $admin->refresh();
        $this->assertSame($originalHash, $admin->password);
        $this->assertFalse($admin->is_active);
    }

    public function test_user_seeder_only_assigns_default_permissions_on_first_creation(): void
    {
        Config::set('app.seed_default_password', 'StrongPass#2026');
        $this->seed(UserSeeder::class);

        $staff = User::where('username', 'staff1')->firstOrFail();
        $staff->permissions()->detach();
        $this->assertCount(0, $staff->permissions()->get());

        $this->seed(UserSeeder::class);

        $this->assertCount(0, $staff->fresh()->permissions()->get());
    }

    public function test_login_is_rate_limited_by_login_and_ip(): void
    {
        RateLimiter::clear('office1|127.0.0.1');
        RateLimiter::clear('login:office1');

        User::factory()->create([
            'username' => 'office1',
            'password' => 'StrongPass#2026',
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->from('/login')
                ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
                ->post('/login', [
                    'login' => 'office1',
                    'password' => 'wrong-pass',
                ])
                ->assertRedirect('/login');
        }

        $response = $this->from('/login')
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->post('/login', [
                'login' => 'office1',
                'password' => 'StrongPass#2026',
            ]);

        $response->assertRedirect('/login');
        $response->assertSessionHasErrors('login');
        $this->assertStringContainsString('محاولات', session('errors')->first('login'));
        $this->assertGuest();
    }

    public function test_login_is_rate_limited_by_login_across_different_ips(): void
    {
        RateLimiter::clear('login:office2');

        User::factory()->create([
            'username' => 'office2',
            'password' => 'StrongPass#2026',
        ]);

        // 20 failed attempts across different IPs should still be rejected with invalid credentials, not throttled yet.
        for ($i = 1; $i <= 20; $i++) {
            $ip = "10.0.0.{$i}";
            RateLimiter::clear("office2|{$ip}");
            $response = $this->from('/login')
                ->withServerVariables(['REMOTE_ADDR' => $ip])
                ->post('/login', [
                    'login' => 'office2',
                    'password' => 'wrong-pass',
                ]);

            $response->assertRedirect('/login');
            $response->assertSessionHasErrors('login');
            $this->assertStringContainsString('بيانات الدخول غير صحيحة', session('errors')->first('login'));
        }

        // 21st attempt from a new IP must be rate-limited.
        $response = $this->from('/login')
            ->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])
            ->post('/login', [
                'login' => 'office2',
                'password' => 'StrongPass#2026',
            ]);

        $response->assertRedirect('/login');
        $response->assertSessionHasErrors('login');
        $this->assertStringContainsString('محاولات', session('errors')->first('login'));
        $this->assertGuest();
    }

    public function test_successful_login_clears_rate_limiter(): void
    {
        $user = User::factory()->create([
            'username' => 'office3',
            'password' => 'StrongPass#2026',
        ]);

        for ($i = 0; $i < 4; $i++) {
            $this->from('/login')
                ->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])
                ->post('/login', [
                    'login' => 'office3',
                    'password' => 'wrong-pass',
                ]);
        }

        // 5th attempt succeeds and clears limiter
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])
            ->post('/login', [
                'login' => 'office3',
                'password' => 'StrongPass#2026',
            ])
            ->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
        $this->post('/logout');

        // Should allow a fresh failed attempt without being throttled
        $response = $this->from('/login')
            ->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])
            ->post('/login', [
                'login' => 'office3',
                'password' => 'wrong-pass',
            ]);

        $response->assertSessionHasErrors('login');
        $this->assertStringContainsString('بيانات الدخول غير صحيحة', session('errors')->first('login'));
    }
}
