<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SaleTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([PermissionSeeder::class, DemoSeeder::class]);

        Config::set('radius.url', 'http://127.0.0.1:8001/demo-radius');
        Config::set('radius.api_key', 'test-key');

        $this->seller = $this->userWithPermissions(['sales.create', 'sales.discount']);
        $this->manager = $this->userWithPermissions(['sales.create', 'sales.discount', 'sales.approve', 'sales.cancel']);
    }

    private function userWithPermissions(array $keys): User
    {
        $user = User::factory()->create();
        $ids = Permission::query()->whereIn('key', $keys)->pluck('id');
        $user->permissions()->attach($ids);

        return $user;
    }

    public function test_pos_page_looks_up_subscriber_name_via_read_only_api(): void
    {
        Http::fake([
            'http://127.0.0.1:8001/demo-radius/get_user_by_username' => Http::response([
                'error' => false,
                'data' => ['name' => 'مشترك تجريبي أ'],
            ]),
        ]);

        $response = $this->actingAs($this->seller)->get('/?contract=MJ1001');

        $response->assertOk();
        $response->assertSee('مشترك تجريبي أ');
        $response->assertDontSee('110000');
    }

    public function test_store_rejects_unknown_contract_number(): void
    {
        Http::fake([
            'http://127.0.0.1:8001/demo-radius/get_user_by_username' => Http::response([
                'error' => true,
            ]),
        ]);

        $router = Product::where('name', 'راوتر')->firstOrFail();

        $this->actingAs($this->seller)->post('/sales', [
            'method' => 'cash',
            'contract_no' => 'UNKNOWN',
            'items' => [
                ['id' => $router->id, 'qty' => 1, 'discount' => 0],
            ],
        ])->assertSessionHasErrors('sale');

        $this->assertDatabaseCount('sales', 0);
    }

    public function test_sale_within_max_discount_completes_creates_invoice_payment_and_deducts_stock(): void
    {
        $router = Product::where('name', 'راوتر')->firstOrFail();
        $cable = Product::where('name', 'كابل')->firstOrFail();

        $response = $this->actingAs($this->seller)->post('/sales', [
            'method' => 'transfer',
            'items' => [
                ['id' => $router->id, 'qty' => 2, 'discount' => 5],
                ['id' => $cable->id, 'qty' => 3, 'discount' => 0.2],
            ],
        ]);

        $sale = Sale::firstOrFail();
        $response->assertRedirect("/sales/{$sale->id}");

        $this->assertSame('completed', $sale->status);
        $this->assertSame(1, $sale->invoice_no);
        $this->assertSame(295400, $sale->total);

        $this->assertDatabaseHas('invoices', [
            'sale_id' => $sale->id,
            'invoice_no' => 1,
        ]);

        $this->assertDatabaseHas('payments', [
            'sale_id' => $sale->id,
            'amount' => 295400,
            'method' => 'transfer',
        ]);

        $this->assertSame(18000, (int) StockMovement::where('product_id', $router->id)->sum('qty'));
        $this->assertSame(497000, (int) StockMovement::where('product_id', $cable->id)->sum('qty'));

        // Second sale gets invoice_no = 2
        $this->actingAs($this->seller)->post('/sales', [
            'method' => 'cash',
            'items' => [
                ['id' => $router->id, 'qty' => 1, 'discount' => 0],
            ],
        ])->assertRedirect('/sales/2');

        $this->assertSame(2, Sale::findOrFail(2)->invoice_no);
    }

    public function test_user_without_discount_permission_cannot_apply_discount(): void
    {
        $noDiscountSeller = $this->userWithPermissions(['sales.create']);
        $router = Product::where('name', 'راوتر')->firstOrFail();

        $this->actingAs($noDiscountSeller)->post('/sales', [
            'method' => 'cash',
            'items' => [
                ['id' => $router->id, 'qty' => 1, 'discount' => 5],
            ],
        ])->assertSessionHasErrors('sale');
    }

    public function test_sale_exceeding_max_discount_stays_pending_and_prevents_self_approval(): void
    {
        $router = Product::where('name', 'راوتر')->firstOrFail();

        // Manager creates a pending sale
        $this->actingAs($this->manager)->post('/sales', [
            'method' => 'card',
            'items' => [
                ['id' => $router->id, 'qty' => 1, 'discount' => 15],
            ],
        ])->assertRedirect('/')->assertSessionHas('msg');

        $sale = Sale::firstOrFail();
        $this->assertSame('pending', $sale->status);
        $this->assertNull($sale->invoice_no);

        // Manager cannot approve their own sale
        $this->actingAs($this->manager)
            ->post("/sales/{$sale->id}/approve")
            ->assertForbidden();

        // Seller without sales.approve cannot approve
        $this->actingAs($this->seller)
            ->post("/sales/{$sale->id}/approve")
            ->assertForbidden();

        // Another user with sales.approve can approve
        $otherApprover = $this->userWithPermissions(['sales.approve']);
        $this->actingAs($otherApprover)
            ->post("/sales/{$sale->id}/approve")
            ->assertRedirect("/sales/{$sale->id}");

        $sale->refresh();
        $this->assertSame('completed', $sale->status);
        $this->assertSame($otherApprover->id, $sale->approved_by);
        $this->assertSame(19000, (int) StockMovement::where('product_id', $router->id)->sum('qty'));

        // Cannot approve twice
        $this->actingAs($otherApprover)
            ->post("/sales/{$sale->id}/approve")
            ->assertStatus(409);
    }

    public function test_completed_sale_can_be_cancelled_with_reverse_stock_and_payment(): void
    {
        $router = Product::where('name', 'راوتر')->firstOrFail();

        $this->actingAs($this->seller)->post('/sales', [
            'method' => 'cash',
            'items' => [
                ['id' => $router->id, 'qty' => 2, 'discount' => 0],
            ],
        ]);

        $sale = Sale::firstOrFail();
        $this->assertSame(18000, (int) StockMovement::where('product_id', $router->id)->sum('qty'));

        $this->actingAs($this->seller)
            ->post("/sales/{$sale->id}/cancel", ['reason' => 'خطأ'])
            ->assertForbidden();

        $this->actingAs($this->manager)
            ->post("/sales/{$sale->id}/cancel", ['reason' => 'إلغاء بناء على طلب الإدارة'])
            ->assertRedirect("/sales/{$sale->id}");

        $sale->refresh();
        $this->assertSame('cancelled', $sale->status);
        $this->assertSame(20000, (int) StockMovement::where('product_id', $router->id)->sum('qty'));
        $this->assertSame(0, (int) $sale->payments()->sum('amount'));
        $this->assertDatabaseHas('audit_log', [
            'action' => 'sale.cancelled',
            'auditable_id' => $sale->id,
            'reason' => 'إلغاء بناء على طلب الإدارة',
        ]);
    }

    public function test_piece_unit_rejects_fractional_quantity_and_insufficient_stock(): void
    {
        $router = Product::where('name', 'راوتر')->firstOrFail();
        $cable = Product::where('name', 'كابل')->firstOrFail();
        $ups = Product::where('name', 'UPS')->firstOrFail();

        $this->actingAs($this->seller)->post('/sales', [
            'method' => 'cash',
            'items' => [
                ['id' => $router->id, 'qty' => 1.5, 'discount' => 0],
            ],
        ])->assertSessionHasErrors('items.0.qty');

        $this->actingAs($this->seller)->post('/sales', [
            'method' => 'cash',
            'items' => [
                ['id' => $cable->id, 'qty' => 2.5, 'discount' => 0],
            ],
        ])->assertSessionHasErrors('items.0.qty');

        $this->actingAs($this->seller)->post('/sales', [
            'method' => 'cash',
            'items' => [
                ['id' => $ups->id, 'qty' => 11, 'discount' => 0],
            ],
        ])->assertSessionHasErrors('sale');

        $this->assertDatabaseCount('sales', 0);
    }

    public function test_invoice_page_returns_200_for_completed_and_404_for_pending(): void
    {
        $router = Product::where('name', 'راوتر')->firstOrFail();

        $this->actingAs($this->seller)->post('/sales', [
            'method' => 'cash',
            'items' => [
                ['id' => $router->id, 'qty' => 1, 'discount' => 15],
            ],
        ]);

        $pendingSale = Sale::firstOrFail();
        $this->actingAs($this->seller)->get("/sales/{$pendingSale->id}")->assertNotFound();

        $this->actingAs($this->manager)->post("/sales/{$pendingSale->id}/approve");
        $this->actingAs($this->seller)
            ->get("/sales/{$pendingSale->id}")
            ->assertOk()
            ->assertSee('رقم الفاتورة')
            ->assertSee('راوتر');
    }

    public function test_sale_rejects_contract_no_for_customer_without_bound_contract(): void
    {
        $customer = Customer::create([
            'name' => 'عميل بلا عقد',
            'contract_no' => null,
        ]);
        $router = Product::where('name', 'راوتر')->firstOrFail();

        $this->actingAs($this->seller)->post('/sales', [
            'method' => 'cash',
            'customer_id' => $customer->id,
            'contract_no' => 'MJ1001',
            'items' => [
                ['id' => $router->id, 'qty' => 1, 'discount' => 0],
            ],
        ])->assertSessionHasErrors('sale');

        $this->assertDatabaseCount('sales', 0);

        // Allowed when no contract_no is sent
        $this->actingAs($this->seller)->post('/sales', [
            'method' => 'cash',
            'customer_id' => $customer->id,
            'items' => [
                ['id' => $router->id, 'qty' => 1, 'discount' => 0],
            ],
        ])->assertRedirect('/sales/1');

        $sale = Sale::firstOrFail();
        $this->assertSame($customer->id, $sale->customer_id);
        $this->assertNull($sale->contract_no);
    }

    public function test_pos_exact_search_and_suggestions_by_contract_phone_and_name(): void
    {
        $customer = Customer::create([
            'name' => 'أحمد علي',
            'contract_no' => 'LOAD-0140',
            'phone' => '0911234567',
        ]);

        // Exact matches work
        $this->actingAs($this->seller)->get('/?contract=LOAD-0140')
            ->assertOk()
            ->assertSee('أحمد علي');

        $this->actingAs($this->seller)->get('/?contract=0911234567')
            ->assertOk()
            ->assertSee('أحمد علي');

        $this->actingAs($this->seller)->get('/?contract='.urlencode('أحمد علي'))
            ->assertOk()
            ->assertSee('LOAD-0140');

        // Partial match does NOT match exact search
        $this->actingAs($this->seller)->get('/?contract=LOAD')
            ->assertOk()
            ->assertSee('لم يُعثر على مشترك مطابق');

        // Suggestions endpoint supports partial matching
        $this->actingAs($this->seller)->getJson('/customers/suggest?q=0140')
            ->assertOk()
            ->assertJsonFragment([
                'id' => $customer->id,
                'name' => 'أحمد علي',
                'contract_no' => 'LOAD-0140',
                'phone' => '0911234567',
            ]);
    }
}
