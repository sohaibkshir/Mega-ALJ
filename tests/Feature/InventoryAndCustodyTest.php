<?php

namespace Tests\Feature;

use App\Models\Custody;
use App\Models\Permission;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryAndCustodyTest extends TestCase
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

    public function test_cost_is_hidden_unless_user_has_view_cost_permission(): void
    {
        Product::create([
            'name' => 'راوتر',
            'unit' => 'قطعة',
            'price' => 150000,
            'cost' => 111000,
            'max_discount' => 10000,
            'min_stock' => 2000,
        ]);

        $noCostUser = $this->userWithPermissions(['products.manage']);
        $this->actingAs($noCostUser)
            ->get('/products')
            ->assertOk()
            ->assertSee('راوتر')
            ->assertDontSee('111.000');

        $costUser = $this->userWithPermissions(['products.manage', 'products.view_cost']);
        $this->actingAs($costUser)
            ->get('/products')
            ->assertOk()
            ->assertSee('111.000');
    }

    public function test_product_creation_and_stock_purchase_and_adjustment(): void
    {
        $manager = $this->userWithPermissions(['products.manage', 'products.view_cost', 'stock.manage', 'stock.adjust']);

        $this->actingAs($manager)->post('/products', [
            'name' => 'كابل خارجي',
            'unit' => 'متر',
            'price' => 2.5,
            'cost' => 1.5,
            'max_discount' => 0.5,
            'min_stock' => 50,
        ])->assertRedirect('/products');

        $product = Product::where('name', 'كابل خارجي')->firstOrFail();
        $this->assertSame(2500, $product->price);
        $this->assertSame(1500, $product->cost);

        // Decimal quantity rejected even for متر
        $this->actingAs($manager)->post('/stock/purchase', [
            'product_id' => $product->id,
            'qty' => 100.5,
            'notes' => 'فاتورة مورد 12',
        ])->assertSessionHasErrors('qty');

        $this->actingAs($manager)->post('/stock/purchase', [
            'product_id' => $product->id,
            'qty' => 100,
            'notes' => 'فاتورة مورد 12',
        ])->assertRedirect('/stock');

        $this->assertSame(100000, $product->currentStock());

        // Cannot adjust below zero
        $this->actingAs($manager)->post('/stock/adjust', [
            'product_id' => $product->id,
            'qty' => -200,
            'reason' => 'جرد',
        ])->assertSessionHasErrors('stock');

        // Decimal adjustment rejected even for متر
        $this->actingAs($manager)->post('/stock/adjust', [
            'product_id' => $product->id,
            'qty' => -10.5,
            'reason' => 'تالف أثناء التخزين',
        ])->assertSessionHasErrors('qty');

        // Valid adjustment
        $this->actingAs($manager)->post('/stock/adjust', [
            'product_id' => $product->id,
            'qty' => -10,
            'reason' => 'تالف أثناء التخزين',
        ])->assertRedirect('/stock');

        $this->assertSame(90000, $product->currentStock());
        $this->assertDatabaseHas('audit_log', [
            'action' => 'stock.adjusted',
            'reason' => 'تالف أثناء التخزين',
        ]);
    }

    public function test_custody_issue_receipt_and_return_flow(): void
    {
        $user = $this->userWithPermissions(['custody.manage', 'stock.manage']);

        $router = Product::create([
            'name' => 'راوتر',
            'unit' => 'قطعة',
            'price' => 150000,
            'cost' => 110000,
            'max_discount' => 10000,
            'min_stock' => 2000,
        ]);

        StockMovement::create([
            'product_id' => $router->id,
            'qty' => 5000,
            'type' => 'purchase',
            'user_id' => $user->id,
        ]);

        // Fractional piece rejected
        $this->actingAs($user)->post('/custodies', [
            'technician_name' => 'أحمد الفني',
            'items' => [['product_id' => $router->id, 'qty' => 1.5]],
        ])->assertSessionHasErrors('items.0.qty');

        // Valid custody issue
        $response = $this->actingAs($user)->post('/custodies', [
            'technician_name' => 'أحمد الفني',
            'notes' => 'تركيبات الصباح',
            'items' => [['product_id' => $router->id, 'qty' => 2]],
        ]);

        $custody = Custody::firstOrFail();
        $response->assertRedirect("/custodies/{$custody->id}/receipt");
        $this->assertSame(3000, $router->currentStock());

        $this->actingAs($user)
            ->get("/custodies/{$custody->id}/receipt")
            ->assertOk()
            ->assertSee('أحمد الفني')
            ->assertSee('راوتر');

        // Return 1 router back to stock
        $custodyItem = $custody->items()->firstOrFail();
        $this->actingAs($user)
            ->post("/custodies/items/{$custodyItem->id}/return", ['qty' => 1])
            ->assertRedirect('/custodies');

        $this->assertSame(4000, $router->currentStock());
        $this->assertSame(1000, $custodyItem->fresh()->remainingQty());
    }
}
