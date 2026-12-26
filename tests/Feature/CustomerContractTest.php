<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Permission;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CustomerContractTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);

        Config::set('radius.url', 'http://127.0.0.1:8001/demo-radius');
        Config::set('radius.api_key', 'test-key');
    }

    private function userWithPermissions(array $keys): User
    {
        $user = User::factory()->create();
        $ids = Permission::query()->whereIn('key', $keys)->pluck('id');
        $user->permissions()->attach($ids);

        return $user;
    }

    public function test_customer_contract_can_be_bound_once_via_read_only_api(): void
    {
        Http::fake([
            'http://127.0.0.1:8001/demo-radius/get_user_by_username' => Http::response([
                'error' => false,
                'data' => ['name' => 'مشترك تجريبي أ'],
            ]),
        ]);

        $staff = $this->userWithPermissions(['customers.manage']);

        $this->actingAs($staff)
            ->get('/customers?lookup_contract=MJ1001')
            ->assertOk()
            ->assertSee('مشترك تجريبي أ');

        $this->actingAs($staff)->post('/customers', [
            'name' => 'اسم أولي',
            'phone' => '0910000000',
            'contract_no' => 'MJ1001',
        ])->assertRedirect('/customers');

        $customer = Customer::where('contract_no', 'MJ1001')->firstOrFail();
        $this->assertSame('مشترك تجريبي أ', $customer->name);
        $this->assertNotNull($customer->contract_locked_at);

        // Regular staff cannot re-bind or overwrite locked contract_no
        $this->actingAs($staff)->post("/customers/{$customer->id}/bind-contract", [
            'contract_no' => 'MJ1002',
        ])->assertForbidden();

        // Regular staff cannot correct contract_no
        $this->actingAs($staff)->post("/customers/{$customer->id}/correct-contract", [
            'contract_no' => 'MJ1002',
            'reason' => 'خطأ',
        ])->assertForbidden();
    }

    public function test_binding_rejects_unknown_contract_in_radius_api(): void
    {
        Http::fake([
            'http://127.0.0.1:8001/demo-radius/get_user_by_username' => Http::response([
                'error' => true,
            ]),
        ]);

        $staff = $this->userWithPermissions(['customers.manage']);
        $customer = Customer::create(['name' => 'عميل بدون عقد']);

        $this->actingAs($staff)->post("/customers/{$customer->id}/bind-contract", [
            'contract_no' => 'MJ9999',
        ])->assertSessionHasErrors('contract_no');

        $this->assertNull($customer->fresh()->contract_no);
    }

    public function test_only_user_with_contracts_correct_can_correct_contract_with_reason_and_audit(): void
    {
        Http::fake([
            'http://127.0.0.1:8001/demo-radius/get_user_by_username' => Http::response([
                'error' => false,
                'data' => ['name' => 'مشترك تجريبي ب'],
            ]),
        ]);

        $gm = $this->userWithPermissions(['customers.manage', 'contracts.correct']);
        $customer = Customer::create([
            'name' => 'مشترك تجريبي أ',
            'contract_no' => 'MJ1001',
            'contract_locked_at' => now(),
        ]);

        // Reason is required
        $this->actingAs($gm)->post("/customers/{$customer->id}/correct-contract", [
            'contract_no' => 'MJ1002',
            'reason' => '',
        ])->assertSessionHasErrors('reason');

        // Valid correction
        $this->actingAs($gm)->post("/customers/{$customer->id}/correct-contract", [
            'contract_no' => 'MJ1002',
            'reason' => 'إدخال رقم عقد خاطئ من الموظف',
        ])->assertRedirect('/customers');

        $customer->refresh();
        $this->assertSame('MJ1002', $customer->contract_no);
        $this->assertSame('مشترك تجريبي ب', $customer->name);

        $this->assertDatabaseHas('audit_log', [
            'action' => 'customer.contract_corrected',
            'auditable_id' => $customer->id,
            'reason' => 'إدخال رقم عقد خاطئ من الموظف',
        ]);
    }

    public function test_lookup_returns_null_gracefully_when_radius_api_is_unreachable(): void
    {
        Http::fake(function () {
            throw new \Illuminate\Http\Client\ConnectionException('Connection refused');
        });

        $staff = $this->userWithPermissions(['customers.manage']);

        $this->actingAs($staff)
            ->get('/customers?lookup_contract=MJ1001')
            ->assertOk()
            ->assertSee('غير موجود');
    }
}
