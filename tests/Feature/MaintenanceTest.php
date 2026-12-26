<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\Custody;
use App\Models\Permission;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\WorkOrder;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MaintenanceTest extends TestCase
{
    use RefreshDatabase;

    private User $support;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);

        $this->support = User::factory()->create();
        $ids = Permission::query()
            ->whereIn('key', ['complaints.manage', 'work_orders.manage'])
            ->pluck('id');
        $this->support->permissions()->attach($ids);
    }

    public function test_complaint_can_be_resolved_remotely(): void
    {
        $this->actingAs($this->support)->post('/complaints', [
            'customer_name' => 'مشترك أ',
            'contract_no' => 'MJ1001',
            'description' => 'انقطاع الإنترنت',
        ])->assertRedirect('/complaints');

        $complaint = Complaint::firstOrFail();

        $this->actingAs($this->support)->post("/complaints/{$complaint->id}/resolve", [
            'remote_notes' => 'تمت إعادة تشغيل البورت عن بعد',
        ])->assertRedirect('/complaints');

        $complaint->refresh();
        $this->assertSame('resolved', $complaint->status);
        $this->assertNotNull($complaint->resolved_at);
    }

    public function test_escalating_complaint_and_closing_work_order_deducts_custody(): void
    {
        $cable = Product::create([
            'name' => 'كابل',
            'unit' => 'متر',
            'price' => 2000,
            'cost' => 1200,
            'max_discount' => 300,
        ]);

        StockMovement::create([
            'product_id' => $cable->id,
            'qty' => 100000,
            'type' => 'purchase',
            'user_id' => $this->support->id,
        ]);

        $custody = Custody::create([
            'technician_name' => 'خالد الفني',
            'delivered_by' => $this->support->id,
            'delivered_at' => now(),
        ]);

        $custodyItem = $custody->items()->create([
            'product_id' => $cable->id,
            'qty' => 50000,
        ]);

        $complaint = Complaint::create([
            'customer_name' => 'مشترك ب',
            'contract_no' => 'MJ1002',
            'user_id' => $this->support->id,
            'description' => 'تلف السلك الخارجي',
        ]);

        $this->actingAs($this->support)->post("/complaints/{$complaint->id}/escalate", [
            'technician_name' => 'خالد الفني',
        ])->assertRedirect('/work-orders');

        $workOrder = WorkOrder::firstOrFail();
        $this->assertSame('escalated', $complaint->fresh()->status);
        $this->assertStringContainsString('خالد الفني', $workOrder->whatsappMessage());

        // Over-consumption rejected
        $this->actingAs($this->support)->post("/work-orders/{$workOrder->id}/close", [
            'technician_report' => 'تم التبديل',
            'custody_item_id' => $custodyItem->id,
            'consumed_qty' => 60,
        ])->assertSessionHasErrors('maintenance');

        // Valid close deducts 15m from custody and resolves complaint
        $this->actingAs($this->support)->post("/work-orders/{$workOrder->id}/close", [
            'technician_report' => 'تم تبديل 15 متر كابل',
            'custody_item_id' => $custodyItem->id,
            'consumed_qty' => 15,
        ])->assertRedirect('/work-orders');

        $this->assertSame('closed', $workOrder->fresh()->status);
        $this->assertSame('resolved', $complaint->fresh()->status);
        $this->assertSame(35000, $custodyItem->fresh()->remainingQty());
    }
}
