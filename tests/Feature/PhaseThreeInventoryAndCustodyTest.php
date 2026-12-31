<?php

namespace Tests\Feature;

use App\Models\Custody;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\Stocktake;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhaseThreeInventoryAndCustodyTest extends TestCase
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

    public function test_custody_active_and_history_tabs_filter_correctly(): void
    {
        $user = $this->userWithPermissions(['custody.manage']);
        $router = Product::create(['name' => 'راوتر', 'unit' => 'قطعة', 'price' => 100000, 'cost' => 60000, 'max_discount' => 0, 'min_stock' => 0]);
        $cable = Product::create(['name' => 'كابل', 'unit' => 'متر', 'price' => 2000, 'cost' => 1000, 'max_discount' => 0, 'min_stock' => 0]);

        $activeCustody = Custody::create(['technician_name' => 'فني نشط', 'delivered_by' => $user->id, 'delivered_at' => now()]);
        $activeCustody->items()->create(['product_id' => $router->id, 'qty' => 2000, 'consumed_qty' => 0, 'returned_qty' => 0]);
        $activeCustody->items()->create(['product_id' => $cable->id, 'qty' => 5000, 'consumed_qty' => 5000, 'returned_qty' => 0]);

        $doneCustody = Custody::create(['technician_name' => 'فني منتهي', 'delivered_by' => $user->id, 'delivered_at' => now()]);
        $doneCustody->items()->create(['product_id' => $router->id, 'qty' => 1000, 'consumed_qty' => 0, 'returned_qty' => 1000]);

        $this->actingAs($user)
            ->get('/custodies')
            ->assertOk()
            ->assertSee('فني نشط')
            ->assertSee('راوتر')
            ->assertDontSee('كابل: مسلّم')
            ->assertDontSee('فني منتهي');

        $this->actingAs($user)
            ->get('/custodies?tab=history')
            ->assertOk()
            ->assertSee('فني منتهي')
            ->assertDontSee('فني نشط');
    }

    public function test_custodies_are_grouped_by_normalized_technician_and_details_show_open_receipts(): void
    {
        $user = $this->userWithPermissions(['custody.manage', 'custody.sell']);
        $product = Product::create(['name' => 'راوتر التفاصيل', 'unit' => 'قطعة', 'price' => 100000, 'cost' => 60000, 'max_discount' => 0, 'min_stock' => 0]);

        $firstCustody = Custody::create([
            'technician_name' => '  فني   واحد  ',
            'delivered_by' => $user->id,
            'delivered_at' => now()->subDay(),
        ]);
        $firstCustody->items()->create(['product_id' => $product->id, 'qty' => 2000, 'consumed_qty' => 500, 'returned_qty' => 250]);

        $secondCustody = Custody::create([
            'technician_name' => 'فني واحد',
            'delivered_by' => $user->id,
            'delivered_at' => now(),
        ]);
        $secondCustody->items()->create(['product_id' => $product->id, 'qty' => 3000, 'consumed_qty' => 0, 'returned_qty' => 0]);

        $response = $this->actingAs($user)->get('/custodies');

        $response->assertOk()
            ->assertSee('فني واحد')
            ->assertSee('راوتر التفاصيل')
            ->assertSee('تفاصيل')
            ->assertSee('2');

        $this->actingAs($user)
            ->get('/custodies?technician='.urlencode('فني واحد'))
            ->assertOk()
            ->assertSee("إيصال العهدة #{$firstCustody->id}")
            ->assertSee("إيصال العهدة #{$secondCustody->id}")
            ->assertSee('المسلِّم')
            ->assertSee('مسلّم')
            ->assertSee('مرجع')
            ->assertSee('مستهلك')
            ->assertSee('مباع')
            ->assertSee('متبقي')
            ->assertSee('إرجاع عهدة')
            ->assertSee('بيع عهدة')
            ->assertSee('إيصال A5');
    }

    public function test_custody_technician_pagination_is_applied_after_grouping(): void
    {
        $user = $this->userWithPermissions(['custody.manage']);
        $product = Product::create(['name' => 'صنف pagination', 'unit' => 'قطعة', 'price' => 100000, 'cost' => 60000, 'max_discount' => 0, 'min_stock' => 0]);

        for ($index = 1; $index <= 21; $index++) {
            $custody = Custody::create([
                'technician_name' => "فني pagination {$index}",
                'delivered_by' => $user->id,
                'delivered_at' => now()->addSeconds($index),
            ]);
            $custody->items()->create(['product_id' => $product->id, 'qty' => 1000]);
        }

        $this->actingAs($user)
            ->get('/custodies')
            ->assertOk()
            ->assertSee('page=2');

        $this->actingAs($user)
            ->get('/custodies?page=2')
            ->assertOk()
            ->assertSee('فني pagination 1');
    }

    public function test_returning_last_open_item_returns_to_the_technician_list(): void
    {
        $user = $this->userWithPermissions(['custody.manage']);
        $product = Product::create(['name' => 'صنف إرجاع كامل', 'unit' => 'قطعة', 'price' => 100000, 'cost' => 60000, 'max_discount' => 0, 'min_stock' => 0]);
        $custody = Custody::create(['technician_name' => 'فني منتهٍ', 'delivered_by' => $user->id, 'delivered_at' => now()]);
        $item = $custody->items()->create(['product_id' => $product->id, 'qty' => 1000]);

        $this->actingAs($user)
            ->post(route('custodies.return-item', $item), ['qty' => 1])
            ->assertRedirect(route('custodies.index'));
    }

    public function test_stock_page_filters_movements_by_product(): void
    {
        $user = $this->userWithPermissions(['stock.manage']);
        $a = Product::create(['name' => 'راوتر ألف', 'unit' => 'قطعة', 'price' => 10000, 'cost' => 5000, 'max_discount' => 0, 'min_stock' => 10000]);
        $b = Product::create(['name' => 'كابل باء', 'unit' => 'متر', 'price' => 10000, 'cost' => 5000, 'max_discount' => 0, 'min_stock' => 0]);

        StockMovement::create(['product_id' => $a->id, 'qty' => 5000, 'type' => 'purchase', 'user_id' => $user->id, 'notes' => 'حركة ألف']);
        StockMovement::create(['product_id' => $b->id, 'qty' => 8000, 'type' => 'purchase', 'user_id' => $user->id, 'notes' => 'حركة باء']);

        $this->actingAs($user)
            ->get("/stock?product_id={$a->id}")
            ->assertOk()
            ->assertSee('حركة ألف')
            ->assertDontSee('حركة باء')
            ->assertSee('توريد');

        $this->actingAs($user)
            ->get('/stock?unit=متر')
            ->assertOk()
            ->assertSee('حركة باء')
            ->assertDontSee('حركة ألف');

        $this->actingAs($user)
            ->get('/stock?status=low')
            ->assertOk()
            ->assertSee('حركة ألف')
            ->assertDontSee('حركة باء');

        $this->actingAs($user)
            ->get('/stock?q=كابل')
            ->assertOk()
            ->assertSee('حركة باء')
            ->assertDontSee('حركة ألف');
    }

    public function test_stocktake_only_user_permissions_and_full_lifecycle(): void
    {
        $counter = $this->userWithPermissions(['stock.stocktake']);
        $adjuster = $this->userWithPermissions(['stock.adjust']);

        $product = Product::create(['name' => 'راوتر WiFi', 'unit' => 'قطعة', 'price' => 100000, 'cost' => 60000, 'max_discount' => 0, 'min_stock' => 0]);
        $other = Product::create(['name' => 'سويتش 8', 'unit' => 'قطعة', 'price' => 50000, 'cost' => 30000, 'max_discount' => 0, 'min_stock' => 0]);
        StockMovement::create(['product_id' => $product->id, 'qty' => 8000, 'type' => 'purchase', 'user_id' => $adjuster->id]);

        // stock.stocktake-only user can view stock and stocktakes, but cannot purchase, adjust, edit products, or apply
        $this->actingAs($counter)->get('/stock')->assertOk();
        $this->actingAs($counter)->get('/stock/stocktakes')->assertOk();
        $this->actingAs($counter)->post('/stock/purchase', ['product_id' => $product->id, 'qty' => 1])->assertForbidden();
        $this->actingAs($counter)->post('/stock/adjust', ['product_id' => $product->id, 'qty' => 1, 'reason' => 'test'])->assertForbidden();
        $this->actingAs($counter)->put("/products/{$product->id}", ['name' => 'x', 'unit' => 'قطعة', 'price' => 1, 'max_discount' => 0, 'min_stock' => 0])->assertForbidden();

        // Create draft with actual_qty = 0 for product, leave other blank
        $this->actingAs($counter)->post('/stock/stocktakes', [
            'counts' => [
                $product->id => 7,
                $other->id => '',
            ],
        ])->assertRedirect('/stock/stocktakes');

        $st = Stocktake::firstOrFail();
        $this->assertSame('draft', $st->status);
        $this->assertSame(1, $st->items()->count());
        $item = $st->items()->firstOrFail();
        $this->assertSame(8000, $item->system_qty);
        $this->assertSame(7000, $item->actual_qty);
        $this->assertSame(-1000, $item->diff_qty);

        // Saving draft does NOT change stock
        $this->assertSame(8000, $product->currentStock());

        // Duplicate open draft for same product is rejected
        $this->actingAs($counter)->post('/stock/stocktakes', [
            'counts' => [$product->id => 6],
        ])->assertSessionHasErrors('stocktake');

        // Counter without stock.adjust cannot apply
        $this->actingAs($counter)->post("/stock/stocktakes/{$st->id}/apply")->assertForbidden();

        // Cancel draft -> allows new draft for same product
        $this->actingAs($counter)->post("/stock/stocktakes/{$st->id}/cancel")->assertRedirect('/stock/stocktakes');
        $this->assertSame('cancelled', $st->fresh()->status);

        // New draft with actual_qty = 0 (accepted)
        $this->actingAs($counter)->post('/stock/stocktakes', [
            'counts' => [$product->id => 0],
        ])->assertRedirect('/stock/stocktakes');

        $st2 = Stocktake::latest('id')->firstOrFail();
        $this->assertSame(-8000, $st2->items()->firstOrFail()->diff_qty);

        // Simulate stock drop before applying -> negative balance rejected with product name
        StockMovement::create(['product_id' => $product->id, 'qty' => -5000, 'type' => 'sale', 'user_id' => $adjuster->id]);
        $this->actingAs($adjuster)->post("/stock/stocktakes/{$st2->id}/apply")
            ->assertSessionHasErrors('stocktake');
        $this->assertSame('draft', $st2->fresh()->status);
        $this->assertSame(3000, $product->currentStock());

        // Restore stock so apply succeeds once only
        StockMovement::create(['product_id' => $product->id, 'qty' => 5000, 'type' => 'purchase', 'user_id' => $adjuster->id]);
        $this->actingAs($adjuster)->post("/stock/stocktakes/{$st2->id}/apply")
            ->assertRedirect('/stock/stocktakes');
        $this->assertSame('applied', $st2->fresh()->status);
        $this->assertSame(0, $product->currentStock());

        // Applying twice is rejected
        $this->actingAs($adjuster)->post("/stock/stocktakes/{$st2->id}/apply")
            ->assertSessionHasErrors('stocktake');
    }

    public function test_product_create_requires_view_cost_and_update_preserves_cost_and_old_invoices(): void
    {
        $noCostManager = $this->userWithPermissions(['products.manage']);
        $fullManager = $this->userWithPermissions(['products.manage', 'products.view_cost']);

        // Create without products.view_cost is forbidden
        $this->actingAs($noCostManager)->post('/products', [
            'name' => 'صنف جديد',
            'unit' => 'قطعة',
            'price' => 100,
            'cost' => 50,
            'max_discount' => 0,
            'min_stock' => 0,
        ])->assertForbidden();

        // Create with both permissions succeeds
        $this->actingAs($fullManager)->post('/products', [
            'name' => 'راوتر أصلي',
            'unit' => 'قطعة',
            'price' => 100,
            'cost' => 60,
            'max_discount' => 10,
            'min_stock' => 2,
        ])->assertRedirect('/products');

        $product = Product::firstOrFail();

        // Record an old invoice line with price = 100000, cost = 60000
        $sale = Sale::create(['method' => 'cash', 'payment_type' => 'immediate', 'status' => 'completed', 'invoice_no' => 1, 'total' => 100000]);
        $saleItem = $sale->items()->create(['product_id' => $product->id, 'qty' => 1000, 'price' => 100000, 'cost' => 60000, 'discount' => 0]);

        // Update without products.view_cost cannot send cost
        $this->actingAs($noCostManager)->put("/products/{$product->id}", [
            'name' => 'راوتر محدث',
            'unit' => 'قطعة',
            'price' => 120,
            'cost' => 1,
            'max_discount' => 5,
            'min_stock' => 3,
        ])->assertSessionHasErrors('cost');

        // Update without cost succeeds and preserves original cost (60000) and old invoice item (100000)
        $this->actingAs($noCostManager)->put("/products/{$product->id}", [
            'name' => 'راوتر محدث',
            'unit' => 'قطعة',
            'price' => 120,
            'max_discount' => 5,
            'min_stock' => 3,
        ])->assertRedirect('/products');

        $product->refresh();
        $this->assertSame('راوتر محدث', $product->name);
        $this->assertSame(120000, $product->price);
        $this->assertSame(60000, $product->cost);
        $this->assertSame(100000, $saleItem->fresh()->price);
    }

    public function test_sales_list_only_user_can_view_invoice_but_not_pos(): void
    {
        $listOnly = $this->userWithPermissions(['sales.list']);
        $product = Product::create(['name' => 'راوتر', 'unit' => 'قطعة', 'price' => 100000, 'cost' => 60000, 'max_discount' => 0, 'min_stock' => 0]);
        $sale = Sale::create(['method' => 'cash', 'payment_type' => 'immediate', 'status' => 'completed', 'invoice_no' => 1, 'total' => 100000]);
        $sale->items()->create(['product_id' => $product->id, 'qty' => 1000, 'price' => 100000, 'cost' => 60000, 'discount' => 0]);

        $this->actingAs($listOnly)->get('/')->assertForbidden();
        $this->actingAs($listOnly)->get("/sales/{$sale->id}")->assertOk()->assertSee('رقم الفاتورة');
    }
}
