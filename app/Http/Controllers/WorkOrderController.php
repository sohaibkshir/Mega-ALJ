<?php

namespace App\Http\Controllers;

use App\Models\CustodyItem;
use App\Models\Customer;
use App\Models\WorkOrder;
use App\Services\AuditLogger;
use App\Services\MaintenanceService;
use App\Services\SubscriberLookup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WorkOrderController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->hasPermission('work_orders.manage'), 403);

        $workOrders = WorkOrder::query()
            ->with(['createdBy:id,name', 'closedBy:id,name'])
            ->latest('id')
            ->paginate(20);

        $customers = Customer::query()->orderBy('name')->get(['id', 'name', 'contract_no', 'phone']);

        $custodyItems = CustodyItem::query()
            ->with(['custody:id,technician_name', 'product:id,name,unit'])
            ->whereRaw('(qty - consumed_qty - returned_qty - sold_qty) > 0')
            ->get();

        return view('work_orders.index', compact('workOrders', 'customers', 'custodyItems'));
    }

    public function store(
        Request $request,
        AuditLogger $auditLogger,
        SubscriberLookup $subscriberLookup,
    ): RedirectResponse {
        abort_unless($request->user()->hasPermission('work_orders.manage'), 403);

        $data = $request->validate([
            'customer_id' => ['nullable', 'exists:customers,id'],
            'customer_name' => ['required_without:customer_id', 'nullable', 'string', 'max:255'],
            'contract_no' => ['nullable', 'string', 'max:50'],
            'phone' => ['nullable', 'regex:/^\+?[0-9]+$/', 'max:50'],
            'type' => ['required', 'in:maintenance,installation'],
            'technician_name' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:2000'],
        ], [
            'phone.required' => 'رقم الهاتف إجباري.',
            'phone.regex' => 'رقم الهاتف يجب أن يحتوي على أرقام فقط مع + اختيارية في البداية.',
        ]);

        $customer = ! empty($data['customer_id']) ? Customer::query()->find($data['customer_id']) : null;
        $contractNo = $data['contract_no'] ?? null;
        $customerName = $data['customer_name'] ?? null;
        $phone = $data['phone'] ?? null;

        if ($customer) {
            if (! $customer->contract_no) {
                return back()->withInput()->withErrors([
                    'customer_id' => 'العميل المسجل بلا عقد. يرجى ربط العقد من صفحة العملاء أولاً.',
                ]);
            }

            $contractNo = $customer->contract_no;
            $customerName = $customer->name;
            $phone = $customer->phone ?: $phone;
        } else {
            if (empty($contractNo)) {
                return back()->withInput()->withErrors([
                    'contract_no' => 'رقم العقد إجباري.',
                ]);
            }

            $lookup = $subscriberLookup->lookup($contractNo);

            if ($lookup['status'] === 'unavailable') {
                return back()->withInput()->withErrors([
                    'contract_no' => 'المنظومة لا ترد حالياً للتحقق من رقم العقد. حاول مرة أخرى.',
                ]);
            }

            if ($lookup['status'] === 'not_found') {
                return back()->withInput()->withErrors([
                    'contract_no' => 'رقم العقد غير موجود في المنظومة.',
                ]);
            }
        }

        if (! $phone) {
            return back()->withInput()->withErrors([
                'phone' => 'رقم الهاتف إجباري.',
            ]);
        }

        $workOrder = WorkOrder::create([
            'customer_id' => $customer?->id,
            'contract_no' => $contractNo,
            'customer_name' => $customerName,
            'phone' => $phone,
            'type' => $data['type'],
            'technician_name' => $data['technician_name'],
            'description' => $data['description'],
            'status' => 'open',
            'created_by' => $request->user()->id,
        ]);

        $auditLogger->log('work_order.created', auditable: $workOrder, newValues: ['technician_name' => $workOrder->technician_name]);

        return redirect()->route('work-orders.index')->with('status', 'تم إنشاء أمر العمل بنجاح.');
    }

    public function close(
        Request $request,
        WorkOrder $workOrder,
        MaintenanceService $maintenanceService,
    ): RedirectResponse {
        abort_unless($request->user()->hasPermission('work_orders.manage'), 403);

        $data = $request->validate([
            'technician_report' => ['required', 'string', 'max:2000'],
            'custody_item_id' => ['nullable', 'exists:custody_items,id'],
            'consumed_qty' => ['nullable', 'integer', 'min:0'],
        ]);

        $maintenanceService->closeWorkOrder(
            workOrder: $workOrder,
            report: $data['technician_report'],
            custodyItemId: ! empty($data['custody_item_id']) ? (int) $data['custody_item_id'] : null,
            consumedQty: (int) round(($data['consumed_qty'] ?? 0) * 1000),
            actor: $request->user(),
        );

        return redirect()->route('work-orders.index')->with('status', 'تم إغلاق أمر العمل وتحديث العهدة.');
    }
}
