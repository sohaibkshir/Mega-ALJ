<?php

namespace Tests\Feature;

use App\Models\Custody;
use App\Models\CustodyItem;
use App\Models\Customer;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustodySellTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
    }

    public function test_selling_from_custody_does_not_change_stock_and_cancelling_keeps_it_unchanged(): void
    {
        [$product, $custodyItem] = $this->createCustodyItem();
        $seller = $this->userWithPermissions(['custody.sell', 'sales.cancel']);
        $stockBeforeSale = $product->currentStock();
        $movementsBeforeSale = StockMovement::where('product_id', $product->id)->count();

        $this->actingAs($seller)
            ->post(route('custodies.sell', $custodyItem), $this->saleData(1))
            ->assertRedirect();

        $sale = Sale::firstOrFail();

        $this->assertSame($stockBeforeSale, $product->fresh()->currentStock());
        $this->assertSame($movementsBeforeSale, StockMovement::where('product_id', $product->id)->count());
        $this->assertSame(1000, $custodyItem->fresh()->sold_qty);

        $this->actingAs($seller)
            ->post(route('sales.cancel', $sale), ['reason' => 'اختبار إلغاء بيع العهدة'])
            ->assertRedirect();

        $this->assertSame($stockBeforeSale, $product->fresh()->currentStock());
        $this->assertSame($movementsBeforeSale, StockMovement::where('product_id', $product->id)->count());
        $this->assertSame(0, $custodyItem->fresh()->sold_qty);
        $this->assertSame('cancelled', $sale->fresh()->status);
    }

    public function test_user_without_custody_sell_permission_is_forbidden(): void
    {
        [$product, $custodyItem] = $this->createCustodyItem();
        $user = $this->userWithPermissions([]);

        $this->actingAs($user)
            ->get(route('custodies.sell-form', $custodyItem))
            ->assertForbidden();

        $this->actingAs($user)
            ->post(route('custodies.sell', $custodyItem), $this->saleData(1))
            ->assertForbidden();

        $this->assertSame(0, Sale::count());
        $this->assertSame(0, $custodyItem->fresh()->sold_qty);
        $this->assertGreaterThan(0, $product->fresh()->currentStock());
    }

    public function test_selling_more_than_the_remaining_custody_quantity_is_rejected(): void
    {
        [$product, $custodyItem] = $this->createCustodyItem(1);
        $seller = $this->userWithPermissions(['custody.sell']);

        $this->actingAs($seller)
            ->post(route('custodies.sell', $custodyItem), $this->saleData(2))
            ->assertSessionHasErrors('sale');

        $this->assertSame(0, Sale::count());
        $this->assertSame(0, $custodyItem->fresh()->sold_qty);
        $this->assertSame(4000, $product->fresh()->currentStock());
    }

    public function test_subscriber_name_is_required_and_must_match_the_registered_contract_name(): void
    {
        [$product, $custodyItem] = $this->createCustodyItem();
        $seller = $this->userWithPermissions(['custody.sell']);

        Customer::create([
            'name' => 'عميل اختبار بيع العهدة',
            'contract_no' => 'CUSTODY-TEST-001',
        ]);

        $this->actingAs($seller)
            ->get(route('customers.suggest', ['q' => 'CUSTODY-TEST-001']))
            ->assertOk()
            ->assertJsonFragment([
                'name' => 'عميل اختبار بيع العهدة',
                'contract_no' => 'CUSTODY-TEST-001',
            ]);

        $this->actingAs($seller)
            ->get(route('custodies.sell-form', $custodyItem))
            ->assertOk()
            ->assertSee('name="subscriber_name"', false);

        $this->actingAs($seller)
            ->post(route('custodies.sell', $custodyItem), $this->saleData(1, null))
            ->assertSessionHasErrors('subscriber_name');

        $this->actingAs($seller)
            ->post(route('custodies.sell', $custodyItem), $this->saleData(1, 'اسم مخالف'))
            ->assertSessionHasErrors('sale');

        $this->actingAs($seller)
            ->post(route('custodies.sell', $custodyItem), $this->saleData(1))
            ->assertRedirect();

        $this->assertSame('عميل اختبار بيع العهدة', Sale::firstOrFail()->customer);
        $this->assertSame(1000, $custodyItem->fresh()->sold_qty);
        $this->assertGreaterThan(0, $product->fresh()->currentStock());
    }

    public function test_custody_technician_is_shown_in_sales_reports_and_debt_views(): void
    {
        [, $custodyItem] = $this->createCustodyItem();
        $seller = $this->userWithPermissions([
            'custody.sell',
            'sales.list',
            'sales.credit',
            'installments.manage',
            'reports.view',
        ]);

        $this->actingAs($seller)
            ->post(route('custodies.sell', $custodyItem), $this->saleData(1, 'عميل اختبار بيع العهدة'))
            ->assertRedirect();

        $this->actingAs($seller)
            ->post(route('custodies.sell', $custodyItem), $this->saleData(1, 'عميل اختبار بيع العهدة', 'credit'))
            ->assertRedirect();

        $this->actingAs($seller)
            ->get(route('sales.index'))
            ->assertOk()
            ->assertSee('عهدة الفني: فني اختبار');

        $latestSale = Sale::latest('id')->firstOrFail();
        $this->actingAs($seller)
            ->get(route('sales.invoice', $latestSale))
            ->assertOk()
            ->assertSee('عهدة الفني:')
            ->assertSee('فني اختبار');

        $this->actingAs($seller)
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSee('عهدة الفني')
            ->assertSee('فني اختبار');

        $this->actingAs($seller)
            ->get(route('reports.print', ['reportType' => 'sales']))
            ->assertOk()
            ->assertSee('عهدة الفني')
            ->assertSee('فني اختبار');

        $this->actingAs($seller)
            ->get(route('installments.index'))
            ->assertOk()
            ->assertSee('فني اختبار');

        $this->actingAs($seller)
            ->get(route('installments.show', ['type' => 'credit', 'key' => 'contract:CUSTODY-TEST-001']))
            ->assertOk()
            ->assertSee('فني اختبار');
    }

    /**
     * @return array{0: Product, 1: CustodyItem}
     */
    private function createCustodyItem(int $custodyQuantity = 2): array
    {
        $manager = $this->userWithPermissions(['custody.manage']);
        $product = Product::create([
            'name' => 'راوتر اختبار بيع العهدة',
            'unit' => 'قطعة',
            'price' => 150000,
            'cost' => 110000,
            'max_discount' => 10000,
            'min_stock' => 0,
        ]);

        StockMovement::create([
            'product_id' => $product->id,
            'qty' => 5000,
            'type' => 'purchase',
            'user_id' => $manager->id,
        ]);

        $this->actingAs($manager)
            ->post(route('custodies.store'), [
                'technician_name' => 'فني اختبار',
                'items' => [['product_id' => $product->id, 'qty' => $custodyQuantity]],
            ])
            ->assertRedirect();

        $custody = Custody::firstOrFail();

        return [$product, $custody->items()->firstOrFail()];
    }

    private function userWithPermissions(array $keys): User
    {
        $user = User::factory()->create();
        $permissionIds = Permission::query()->whereIn('key', $keys)->pluck('id');
        $user->permissions()->attach($permissionIds);

        return $user;
    }

    /**
     * @return array{contract_no: string, qty: int, method: string, payment_type: string}
     */
    private function saleData(
        int $quantity,
        ?string $subscriberName = 'عميل اختبار بيع العهدة',
        string $paymentType = 'immediate',
    ): array {
        Customer::firstOrCreate([
            'name' => 'عميل اختبار بيع العهدة',
            'contract_no' => 'CUSTODY-TEST-001',
        ]);

        $data = [
            'contract_no' => 'CUSTODY-TEST-001',
            'qty' => $quantity,
            'method' => 'cash',
            'payment_type' => $paymentType,
        ];

        if ($subscriberName !== null) {
            $data['subscriber_name'] = $subscriberName;
        }

        return $data;
    }
}
