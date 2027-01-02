<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\Custody;
use App\Models\Customer;
use App\Models\Permission;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\WorkOrder;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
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
        config(['radius.url' => 'http://radius.test']);
        Http::fake([
            'http://radius.test/*' => Http::response([
                'error' => false,
                'data' => ['name' => 'مشترك أ'],
            ]),
        ]);

        $this->actingAs($this->support)->post('/complaints', [
            'customer_name' => 'مشترك أ',
            'contract_no' => 'MJ1001',
            'phone' => '+218912345678',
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

    public function test_registered_customer_fields_are_authoritative_and_phone_is_saved(): void
    {
        $customer = Customer::create([
            'name' => 'الاسم المسجل',
            'contract_no' => 'MJ2001',
            'phone' => '+218911111111',
        ]);

        $this->actingAs($this->support)->post('/complaints', [
            'customer_id' => $customer->id,
            'customer_name' => 'اسم مخالف',
            'contract_no' => 'MJ9999',
            'phone' => '+218922222222',
            'description' => 'شكوى العميل المسجل',
        ])->assertRedirect('/complaints');

        $this->assertDatabaseHas('complaints', [
            'customer_id' => $customer->id,
            'customer_name' => 'الاسم المسجل',
            'contract_no' => 'MJ2001',
            'phone' => '+218911111111',
        ]);
    }

    public function test_registered_customer_without_contract_is_rejected(): void
    {
        $customer = Customer::create([
            'name' => 'عميل بلا عقد',
            'contract_no' => null,
            'phone' => '+218911111111',
        ]);

        $this->actingAs($this->support)->post('/complaints', [
            'customer_id' => $customer->id,
            'phone' => '+218911111111',
            'description' => 'شكوى',
        ])->assertSessionHasErrors([
            'customer_id' => 'العميل المسجل بلا عقد. يرجى ربط العقد من صفحة العملاء أولاً.',
        ]);

        $this->assertDatabaseCount('complaints', 0);
    }

    public function test_manual_contract_validation_distinguishes_missing_and_unavailable(): void
    {
        config(['radius.url' => 'http://radius.test']);

        Http::fake([
            'http://radius.test/get_user_by_username' => Http::sequence()
                ->push(['error' => true], 200)
                ->push([], 503),
        ]);

        $payload = [
            'customer_name' => 'مشترك يدوي',
            'phone' => '0912345678',
            'description' => 'شكوى يدوية',
        ];

        $this->actingAs($this->support)->post('/complaints', $payload + [
            'contract_no' => 'MJ404',
        ])->assertSessionHasErrors([
            'contract_no' => 'رقم العقد غير موجود في المنظومة.',
        ]);

        $this->actingAs($this->support)->post('/complaints', $payload + [
            'contract_no' => 'MJTIMEOUT',
        ])->assertSessionHasErrors([
            'contract_no' => 'المنظومة لا ترد حالياً للتحقق من رقم العقد. حاول مرة أخرى.',
        ]);
    }

    public function test_phone_is_required_and_must_contain_digits_with_optional_plus(): void
    {
        config(['radius.url' => 'http://radius.test']);
        Http::fake([
            'http://radius.test/*' => Http::response([
                'error' => false,
                'data' => ['name' => 'مشترك يدوي'],
            ]),
        ]);

        $payload = [
            'customer_name' => 'مشترك يدوي',
            'contract_no' => 'MJ3001',
            'description' => 'شكوى',
        ];

        $this->actingAs($this->support)->post('/complaints', $payload)
            ->assertSessionHasErrors('phone');

        $this->actingAs($this->support)->post('/complaints', $payload + [
            'phone' => '0912-345678',
        ])->assertSessionHasErrors('phone');
    }

    public function test_work_order_uses_registered_customer_data_and_requires_valid_phone(): void
    {
        $customer = Customer::create([
            'name' => 'عميل أمر العمل',
            'contract_no' => 'MJ4001',
            'phone' => '+218933333333',
        ]);

        $this->actingAs($this->support)->post('/work-orders', [
            'customer_id' => $customer->id,
            'customer_name' => 'اسم مخالف',
            'contract_no' => 'MJ9999',
            'phone' => '+218944444444',
            'type' => 'maintenance',
            'technician_name' => 'فني الصيانة',
            'description' => 'فحص الخدمة',
        ])->assertRedirect('/work-orders');

        $this->assertDatabaseHas('work_orders', [
            'customer_id' => $customer->id,
            'customer_name' => 'عميل أمر العمل',
            'contract_no' => 'MJ4001',
            'phone' => '+218933333333',
        ]);

        $this->actingAs($this->support)->post('/work-orders', [
            'customer_name' => 'عميل يدوي',
            'contract_no' => 'MJ4002',
            'phone' => '0912-345678',
            'type' => 'maintenance',
            'technician_name' => 'فني الصيانة',
            'description' => 'فحص الخدمة',
        ])->assertSessionHasErrors('phone');
    }

    public function test_work_order_manual_contract_validation_distinguishes_lookup_failures(): void
    {
        config(['radius.url' => 'http://radius.test']);
        Http::fake([
            'http://radius.test/get_user_by_username' => Http::sequence()
                ->push(['error' => true], 200)
                ->push([], 503),
        ]);

        $payload = [
            'customer_name' => 'عميل يدوي',
            'phone' => '0912345678',
            'type' => 'maintenance',
            'technician_name' => 'فني الصيانة',
            'description' => 'فحص الخدمة',
        ];

        $this->actingAs($this->support)->post('/work-orders', $payload + [
            'contract_no' => 'MJ404',
        ])->assertSessionHasErrors([
            'contract_no' => 'رقم العقد غير موجود في المنظومة.',
        ]);

        $this->actingAs($this->support)->post('/work-orders', $payload + [
            'contract_no' => 'MJTIMEOUT',
        ])->assertSessionHasErrors([
            'contract_no' => 'المنظومة لا ترد حالياً للتحقق من رقم العقد. حاول مرة أخرى.',
        ]);
    }

    public function test_escalating_old_complaint_without_contract_is_rejected_without_changing_status(): void
    {
        $complaint = Complaint::create([
            'customer_name' => 'مشترك قديم',
            'phone' => '+218955555555',
            'user_id' => $this->support->id,
            'description' => 'شكوى قديمة بلا عقد',
        ]);

        $this->actingAs($this->support)->post("/complaints/{$complaint->id}/escalate", [
            'technician_name' => 'فني الصيانة',
        ])->assertSessionHasErrors([
            'maintenance' => 'لا يمكن تحويل الشكوى إلى أمر عمل قبل إضافة رقم العقد.',
        ]);

        $this->assertSame('open', $complaint->fresh()->status);
        $this->assertDatabaseCount('work_orders', 0);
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
            'phone' => '+218922222222',
            'user_id' => $this->support->id,
            'description' => 'تلف السلك الخارجي',
        ]);

        $this->actingAs($this->support)->post("/complaints/{$complaint->id}/escalate", [
            'technician_name' => 'خالد الفني',
        ])->assertRedirect('/work-orders');

        $workOrder = WorkOrder::firstOrFail();
        $this->assertSame('escalated', $complaint->fresh()->status);
        $this->assertSame('+218922222222', $workOrder->phone);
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
