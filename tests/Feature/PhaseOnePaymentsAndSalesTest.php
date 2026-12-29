<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\Product;
use App\Models\RechargePayment;
use App\Models\RechargePoint;
use App\Models\RechargeStatement;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhaseOnePaymentsAndSalesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
    }

    private function userWithPermissions(array $keys): User
    {
        $user = User::factory()->create();
        $ids = Permission::query()->whereIn('key', $keys)->pluck('id');
        $user->permissions()->attach($ids);

        return $user;
    }

    private function makeRouter(int $stock = 10000): Product
    {
        $product = Product::create([
            'name' => 'راوتر اختبار',
            'unit' => 'قطعة',
            'price' => 100000,
            'cost' => 60000,
            'max_discount' => 10000,
            'min_stock' => 2000,
        ]);

        StockMovement::create([
            'product_id' => $product->id,
            'qty' => $stock,
            'type' => 'purchase',
        ]);

        return $product;
    }

    public function test_mixed_payment_immediate_sale_splits_into_two_payments_and_cancels_per_method(): void
    {
        $seller = $this->userWithPermissions(['sales.create', 'sales.cancel']);
        $router = $this->makeRouter();

        // Reject when cash_amount is zero
        $this->actingAs($seller)->post('/sales', [
            'method' => 'cash_card',
            'cash_amount' => 0,
            'items' => [['id' => $router->id, 'qty' => 1, 'discount' => 0]],
        ])->assertSessionHasErrors('sale');

        // Reject when cash_amount equals or exceeds total
        $this->actingAs($seller)->post('/sales', [
            'method' => 'cash_card',
            'cash_amount' => 100,
            'items' => [['id' => $router->id, 'qty' => 1, 'discount' => 0]],
        ])->assertSessionHasErrors('sale');

        // Valid mixed payment: 40 cash + 60 card
        $this->actingAs($seller)->post('/sales', [
            'method' => 'cash_card',
            'cash_amount' => 40,
            'items' => [['id' => $router->id, 'qty' => 1, 'discount' => 0]],
        ])->assertRedirect();

        $sale = Sale::firstOrFail();
        $this->assertSame('completed', $sale->status);
        $this->assertDatabaseHas('payments', ['sale_id' => $sale->id, 'method' => 'cash', 'amount' => 40000]);
        $this->assertDatabaseHas('payments', ['sale_id' => $sale->id, 'method' => 'card', 'amount' => 60000]);

        // Invoice shows both payment methods
        $this->actingAs($seller)
            ->get("/sales/{$sale->id}")
            ->assertOk()
            ->assertSee('نقدي')
            ->assertSee('40.000')
            ->assertSee('بطاقة')
            ->assertSee('60.000');

        // Cancel reverses each method independently
        $this->actingAs($seller)->post("/sales/{$sale->id}/cancel", [
            'reason' => 'طلب العميل',
        ])->assertRedirect("/sales/{$sale->id}");

        $this->assertSame(0, (int) Payment::where('sale_id', $sale->id)->where('method', 'cash')->sum('amount'));
        $this->assertSame(0, (int) Payment::where('sale_id', $sale->id)->where('method', 'card')->sum('amount'));
    }

    public function test_installment_down_payment_supports_mixed_payment(): void
    {
        $user = $this->userWithPermissions(['sales.create', 'sales.credit']);
        $router = $this->makeRouter();
        $customer = Customer::create([
            'name' => 'سالم علي',
            'contract_no' => 'MJ1001',
            'phone' => '0910000001',
        ]);

        $this->actingAs($user)->post('/sales', [
            'customer_id' => $customer->id,
            'payment_type' => 'installment',
            'is_new_installation' => '1',
            'method' => 'cash_transfer',
            'down_payment' => 40,
            'cash_amount' => 15,
            'installments' => [
                ['due_date' => now()->addMonth()->toDateString(), 'amount' => 60],
            ],
            'items' => [['id' => $router->id, 'qty' => 1, 'discount' => 0]],
        ])->assertRedirect();

        $sale = Sale::firstOrFail();
        $this->assertDatabaseHas('payments', ['sale_id' => $sale->id, 'method' => 'cash', 'amount' => 15000]);
        $this->assertDatabaseHas('payments', ['sale_id' => $sale->id, 'method' => 'transfer', 'amount' => 25000]);
    }

    public function test_credit_sale_requires_no_method_and_invoice_does_not_show_cash(): void
    {
        $creator = $this->userWithPermissions(['sales.create', 'sales.credit']);
        $approver = $this->userWithPermissions(['sales.approve', 'sales.create']);
        $router = $this->makeRouter();
        $customer = Customer::create([
            'name' => 'خالد محمد',
            'contract_no' => 'MJ1002',
            'phone' => '0910000002',
        ]);

        $this->actingAs($creator)->post('/sales', [
            'customer_id' => $customer->id,
            'payment_type' => 'credit',
            'items' => [['id' => $router->id, 'qty' => 1, 'discount' => 0]],
        ])->assertRedirect('/');

        $sale = Sale::firstOrFail();
        $this->assertNull($sale->method);
        $this->assertSame('pending', $sale->status);

        $this->actingAs($approver)->post("/sales/{$sale->id}/approve")->assertRedirect("/sales/{$sale->id}");

        $this->assertSame(0, Payment::where('sale_id', $sale->id)->count());

        $this->actingAs($creator)
            ->get("/sales/{$sale->id}")
            ->assertOk()
            ->assertSee('اسم المشترك')
            ->assertSee('خالد محمد')
            ->assertSee('رقم العقد')
            ->assertSee('MJ1002')
            ->assertSee('نوع البيع')
            ->assertSee('آجل')
            ->assertSee('غير مدفوع بعد')
            ->assertDontSee('<td>نقدي');
    }

    public function test_sales_list_permission_totals_and_recharge_payments_integration(): void
    {
        $noListUser = $this->userWithPermissions(['sales.create']);
        $this->actingAs($noListUser)->get('/sales')->assertForbidden();

        $manager = $this->userWithPermissions(['sales.create', 'sales.list', 'recharge.manage', 'reports.view']);
        $router = $this->makeRouter();

        $this->actingAs($manager)->post('/sales', [
            'method' => 'cash',
            'items' => [['id' => $router->id, 'qty' => 1, 'discount' => 0]],
        ]);

        $point = RechargePoint::create([
            'name' => 'نقطة المدينة',
            'commission_type' => 'fixed',
            'commission_value' => 10000,
        ]);

        $statement = RechargeStatement::create([
            'recharge_point_id' => $point->id,
            'month' => '2026-12',
            'gross_amount' => 210000,
            'commission_amount' => 10000,
            'net_amount' => 200000,
            'created_by' => $manager->id,
        ]);

        // Invalid payment method fails and writes nothing
        $this->actingAs($manager)->post("/recharge/statements/{$statement->id}/pay", [
            'amount' => 50,
            'method' => 'bitcoin',
        ])->assertSessionHasErrors('method');
        $this->assertSame(0, RechargePayment::count());

        // Valid recharge payment redirects to /sales when user has sales.list
        $this->actingAs($manager)->post("/recharge/statements/{$statement->id}/pay", [
            'amount' => 50,
            'method' => 'transfer',
        ])->assertRedirect('/sales');

        $this->assertDatabaseHas('recharge_payments', [
            'recharge_statement_id' => $statement->id,
            'amount' => 50000,
            'method' => 'transfer',
        ]);

        // /sales shows sales total (100.000) and received (cash 100.000 + transfer 50.000 = 150.000)
        $this->actingAs($manager)
            ->get('/sales?from='.now()->toDateString().'&to='.now()->toDateString())
            ->assertOk()
            ->assertSee('100.000')
            ->assertSee('50.000')
            ->assertSee('150.000');

        // Report cashbox print includes recharge payment
        $this->actingAs($manager)
            ->get('/reports/cashbox/print?from='.now()->toDateString().'&to='.now()->toDateString())
            ->assertOk()
            ->assertSee('50.000');
    }
}
