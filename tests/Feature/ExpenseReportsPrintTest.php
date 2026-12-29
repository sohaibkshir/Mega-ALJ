<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use App\Services\ReportService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpenseReportsPrintTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
    }

    public function test_expense_creation_requires_permission_and_records_mills_and_audit_log(): void
    {
        $unauthorized = $this->userWithPermissions(['reports.view']);

        $this->actingAs($unauthorized)
            ->post(route('expenses.store'), [
                'amount' => 12.345,
                'reason' => 'مستلزمات تشغيل',
                'expense_date' => today()->toDateString(),
            ])
            ->assertForbidden();

        $employee = $this->userWithPermissions(['expenses.create', 'expenses.view']);

        $this->actingAs($employee)
            ->post(route('expenses.store'), [
                'amount' => 12.345,
                'reason' => 'مستلزمات تشغيل',
                'expense_date' => today()->toDateString(),
            ])
            ->assertRedirect(route('expenses.index'));

        $expense = Expense::query()->firstOrFail();

        $this->assertSame(12345, $expense->amount);
        $this->assertSame($employee->id, $expense->user_id);
        $this->assertSame(today()->toDateString(), $expense->expense_date->toDateString());
        $this->assertDatabaseHas('audit_log', [
            'action' => 'expense.created',
            'auditable_type' => Expense::class,
            'auditable_id' => $expense->id,
            'user_id' => $employee->id,
        ]);
    }

    public function test_expense_reason_is_required_and_creation_and_ledger_permissions_are_separate(): void
    {
        $creator = $this->userWithPermissions(['expenses.create']);

        $this->actingAs($creator)->get(route('expenses.index'))->assertForbidden();
        $this->actingAs($creator)->get(route('expenses.create'))->assertOk();

        $this->actingAs($creator)
            ->post(route('expenses.store'), [
                'amount' => 5,
                'reason' => '',
                'expense_date' => today()->toDateString(),
            ])
            ->assertSessionHasErrors('reason');

        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_expense_cancellation_requires_permission_and_reason_and_keeps_audited_row(): void
    {
        $employee = User::factory()->create();
        $expense = Expense::query()->create([
            'amount' => 42000,
            'reason' => 'وقود سيارة الخدمة',
            'user_id' => $employee->id,
            'expense_date' => today()->toDateString(),
        ]);
        $canceller = $this->userWithPermissions(['expenses.view', 'expenses.cancel']);

        $this->actingAs($canceller)
            ->post(route('expenses.cancel', $expense))
            ->assertSessionHasErrors('cancel_reason');

        $this->assertNull($expense->fresh()->cancelled_at);

        $this->actingAs($canceller)
            ->post(route('expenses.cancel', $expense), ['cancel_reason' => 'سجل بالخطأ'])
            ->assertRedirect(route('expenses.index'));

        $expense->refresh();
        $this->assertSame($canceller->id, $expense->cancelled_by);
        $this->assertSame('سجل بالخطأ', $expense->cancel_reason);
        $this->assertNotNull($expense->cancelled_at);
        $this->assertDatabaseHas('audit_log', [
            'action' => 'expense.cancelled',
            'auditable_type' => Expense::class,
            'auditable_id' => $expense->id,
            'user_id' => $canceller->id,
            'reason' => 'سجل بالخطأ',
        ]);

        $this->actingAs($canceller)
            ->get(route('expenses.index'))
            ->assertOk()
            ->assertSee('ملغى')
            ->assertSee('سجل بالخطأ');

        $this->actingAs($canceller)
            ->post(route('expenses.cancel', $expense), ['cancel_reason' => 'محاولة ثانية'])
            ->assertStatus(409);

        $this->actingAs($canceller)->put('/expenses/'.$expense->id)->assertNotFound();
        $this->actingAs($canceller)->delete('/expenses/'.$expense->id)->assertNotFound();
        $this->assertDatabaseCount('expenses', 1);
    }

    public function test_cash_report_filters_payments_and_expenses_without_changing_sales_totals(): void
    {
        $employee = User::factory()->create();
        $sale = Sale::query()->create([
            'method' => 'cash',
            'status' => 'completed',
            'total' => 250000,
        ]);
        Payment::query()->create([
            'sale_id' => $sale->id,
            'amount' => 100000,
            'method' => 'cash',
            'user_id' => $employee->id,
            'paid_at' => now(),
        ]);
        Payment::query()->create([
            'sale_id' => $sale->id,
            'amount' => 90000,
            'method' => 'cash',
            'user_id' => $employee->id,
            'paid_at' => now()->subMonth(),
        ]);
        Expense::query()->create([
            'amount' => 20000,
            'reason' => 'مصاريف اليوم',
            'user_id' => $employee->id,
            'expense_date' => today()->toDateString(),
        ]);
        Expense::query()->create([
            'amount' => 50000,
            'reason' => 'مصروف ملغى',
            'user_id' => $employee->id,
            'expense_date' => today()->toDateString(),
            'cancelled_by' => $employee->id,
            'cancelled_at' => now(),
            'cancel_reason' => 'سجل بالخطأ',
        ]);
        Expense::query()->create([
            'amount' => 15000,
            'reason' => 'مصروف خارج الفترة',
            'user_id' => $employee->id,
            'expense_date' => today()->subMonth()->toDateString(),
        ]);

        $report = app(ReportService::class)->summary(today()->toDateString(), today()->toDateString(), false);

        $this->assertSame(100000, $report['cash_received']);
        $this->assertSame(20000, $report['expenses_total']);
        $this->assertSame(1, $report['expenses_count']);
        $this->assertSame(80000, $report['net_cash']);
        $this->assertCount(2, $report['expenses']);
        $this->assertSame(250000, $report['sales_total']);
        $this->assertSame(250000, (int) Sale::query()->sum('total'));
    }

    public function test_each_print_report_uses_reports_permission_and_marks_period_or_current_snapshot(): void
    {
        $unauthorized = $this->userWithPermissions(['expenses.view']);
        $reportTypes = ['sales', 'cashbox', 'debts', 'maintenance', 'shortages', 'expenses'];

        foreach ($reportTypes as $reportType) {
            $this->actingAs($unauthorized)
                ->get(route('reports.print', [
                    'reportType' => $reportType,
                    'from' => '2026-12-01',
                    'to' => '2026-12-28',
                ]))
                ->assertForbidden();
        }

        $viewer = $this->userWithPermissions(['reports.view']);

        foreach ($reportTypes as $reportType) {
            $response = $this->actingAs($viewer)
                ->get(route('reports.print', [
                    'reportType' => $reportType,
                    'from' => '2026-12-01',
                    'to' => '2026-12-28',
                ]))
                ->assertOk()
                ->assertSee($viewer->name)
                ->assertSee('2026-12-01')
                ->assertSee('2026-12-28');

            if (in_array($reportType, ['sales', 'cashbox', 'expenses'], true)) {
                $response->assertSee('للفترة من');
            } else {
                $response->assertSee('الحالة حتى وقت الطباعة');
            }
        }
    }

    public function test_printed_sales_report_hides_cost_and_profit_without_permission(): void
    {
        $product = Product::query()->create([
            'name' => 'راوتر اختبار',
            'unit' => 'قطعة',
            'price' => 200000,
            'cost' => 100000,
            'max_discount' => 0,
        ]);
        $sale = Sale::query()->create([
            'method' => 'cash',
            'status' => 'completed',
            'total' => 200000,
        ]);
        SaleItem::query()->create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'qty' => 1000,
            'price' => 200000,
            'cost' => 100000,
            'discount' => 0,
        ]);
        $from = today()->toDateString();
        $to = today()->toDateString();

        $viewer = $this->userWithPermissions(['reports.view']);
        $this->actingAs($viewer)
            ->get(route('reports.print', ['reportType' => 'sales', 'from' => $from, 'to' => $to]))
            ->assertOk()
            ->assertDontSee('التكلفة:')
            ->assertDontSee('صافي الربح التقديري');

        $manager = $this->userWithPermissions(['reports.view', 'products.view_cost']);
        $this->actingAs($manager)
            ->get(route('reports.print', ['reportType' => 'sales', 'from' => $from, 'to' => $to]))
            ->assertOk()
            ->assertSee('التكلفة:')
            ->assertSee('صافي الربح التقديري')
            ->assertSee('100.000');
    }

    /**
     * @param  array<int, string>  $permissionKeys
     */
    private function userWithPermissions(array $permissionKeys): User
    {
        $user = User::factory()->create();
        $permissionIds = Permission::query()->whereIn('key', $permissionKeys)->pluck('id');
        $user->permissions()->attach($permissionIds);

        return $user;
    }
}
