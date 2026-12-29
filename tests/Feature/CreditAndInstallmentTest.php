<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Installment;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreditAndInstallmentTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private User $manager;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([PermissionSeeder::class, DemoSeeder::class]);

        $this->seller = $this->userWithPermissions(['sales.create', 'sales.credit', 'installments.manage']);
        $this->manager = $this->userWithPermissions(['sales.create', 'sales.credit', 'installments.manage']);
        $this->customer = Customer::create([
            'name' => 'مشترك تجريبي أ',
            'contract_no' => 'MJ1001',
            'contract_locked_at' => now(),
        ]);
    }

    private function userWithPermissions(array $keys): User
    {
        $user = User::factory()->create();
        $ids = Permission::query()->whereIn('key', $keys)->pluck('id');
        $user->permissions()->attach($ids);

        return $user;
    }

    public function test_credit_sale_completes_directly_and_tracks_debt_payments(): void
    {
        $router = Product::where('name', 'راوتر')->firstOrFail();

        $this->actingAs($this->seller)->post('/sales', [
            'payment_type' => 'credit',
            'customer_id' => $this->customer->id,
            'items' => [
                ['id' => $router->id, 'qty' => 2, 'discount' => 0],
            ],
        ])->assertRedirect();

        $sale = Sale::firstOrFail();
        $this->assertSame('completed', $sale->status);
        $this->assertSame(18000, (int) StockMovement::where('product_id', $router->id)->sum('qty'));
        $this->assertSame(0, (int) $sale->payments()->sum('amount'));

        // Partial credit payment redirects back to details page
        $this->actingAs($this->seller)->post("/credits/{$sale->id}/pay", [
            'amount' => 100,
            'method' => 'transfer',
        ])->assertRedirect(route('installments.show', ['type' => 'credit', 'key' => 'contract:MJ1001']));

        $this->assertSame(100000, (int) $sale->payments()->sum('amount'));

        // Overpayment rejected
        $this->actingAs($this->seller)->post("/credits/{$sale->id}/pay", [
            'amount' => 250,
            'method' => 'cash',
        ])->assertSessionHasErrors('installment');

        // Grouped credit table shows subscriber once
        $this->actingAs($this->seller)
            ->get('/installments')
            ->assertOk()
            ->assertSee('الديون الآجلة')
            ->assertSee('MJ1001')
            ->assertSee('200.000');
    }

    public function test_installment_sale_only_allowed_for_new_installation_and_must_equal_total(): void
    {
        $router = Product::where('name', 'راوتر')->firstOrFail();

        // Rejected when is_new_installation is false
        $this->actingAs($this->seller)->post('/sales', [
            'method' => 'cash',
            'payment_type' => 'installment',
            'is_new_installation' => false,
            'customer_id' => $this->customer->id,
            'down_payment' => 50,
            'installments' => [
                ['due_date' => '2027-01-01', 'amount' => 100],
            ],
            'items' => [
                ['id' => $router->id, 'qty' => 1, 'discount' => 0],
            ],
        ])->assertSessionHasErrors('sale');

        // Rejected when down_payment + installments != total (150)
        $this->actingAs($this->seller)->post('/sales', [
            'method' => 'cash',
            'payment_type' => 'installment',
            'is_new_installation' => true,
            'customer_id' => $this->customer->id,
            'down_payment' => 50,
            'installments' => [
                ['due_date' => '2027-01-01', 'amount' => 90],
            ],
            'items' => [
                ['id' => $router->id, 'qty' => 1, 'discount' => 0],
            ],
        ])->assertSessionHasErrors('sale');
    }

    public function test_valid_installment_sale_creates_schedule_and_allows_partial_and_full_payment(): void
    {
        $router = Product::where('name', 'راوتر')->firstOrFail();

        $this->actingAs($this->seller)->post('/sales', [
            'method' => 'cash',
            'payment_type' => 'installment',
            'is_new_installation' => true,
            'customer_id' => $this->customer->id,
            'down_payment' => 50,
            'installments' => [
                ['due_date' => '2027-01-01', 'amount' => 50],
                ['due_date' => '2027-02-01', 'amount' => 50],
            ],
            'items' => [
                ['id' => $router->id, 'qty' => 1, 'discount' => 0],
            ],
        ])->assertRedirect('/sales/1');

        $sale = Sale::firstOrFail();
        $this->assertSame(50000, (int) $sale->payments()->sum('amount'));
        $this->assertDatabaseCount('installments', 2);

        $first = Installment::orderBy('id')->firstOrFail();

        // Details page shows overdue/duration info
        $this->actingAs($this->seller)
            ->get(route('installments.show', ['type' => 'installment', 'key' => 'contract:MJ1001']))
            ->assertOk()
            ->assertSee('2027-01-01')
            ->assertSee('2027-02-01')
            ->assertSee('31');

        // Partial payment
        $this->actingAs($this->seller)->post("/installments/{$first->id}/pay", [
            'amount' => 20,
            'method' => 'cash',
        ])->assertRedirect(route('installments.show', ['type' => 'installment', 'key' => 'contract:MJ1001']));

        $first->refresh();
        $this->assertSame('partial', $first->status);
        $this->assertSame(20000, $first->paid_amount);

        // Complete payment
        $this->actingAs($this->seller)->post("/installments/{$first->id}/pay", [
            'amount' => 30,
            'method' => 'card',
        ])->assertRedirect(route('installments.show', ['type' => 'installment', 'key' => 'contract:MJ1001']));

        $first->refresh();
        $this->assertSame('paid', $first->status);
        $this->assertSame(100000, (int) $sale->payments()->sum('amount'));
    }

    public function test_paying_installment_for_cancelled_sale_is_rejected(): void
    {
        $router = Product::where('name', 'راوتر')->firstOrFail();

        $this->actingAs($this->seller)->post('/sales', [
            'method' => 'cash',
            'payment_type' => 'installment',
            'is_new_installation' => true,
            'customer_id' => $this->customer->id,
            'down_payment' => 50,
            'installments' => [
                ['due_date' => '2027-01-01', 'amount' => 100],
            ],
            'items' => [
                ['id' => $router->id, 'qty' => 1, 'discount' => 0],
            ],
        ])->assertRedirect('/sales/1');

        $sale = Sale::firstOrFail();
        $installment = Installment::firstOrFail();

        $sale->update(['status' => 'cancelled', 'cancel_reason' => 'إلغاء تجريبي']);

        $this->actingAs($this->seller)
            ->post("/installments/{$installment->id}/pay", [
                'amount' => 50,
                'method' => 'cash',
            ])
            ->assertSessionHasErrors('installment');

        $installment->refresh();
        $this->assertSame(0, $installment->paid_amount);
        $this->assertSame('pending', $installment->status);
        $this->assertSame(1, $sale->payments()->count());
    }
}
