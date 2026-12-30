<?php

namespace App\Http\Controllers;

use App\Models\CustodyItem;
use App\Models\Customer;
use App\Models\WorkOrder;
use App\Services\AuditLogger;
use App\Services\MaintenanceService;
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

    public function store(Request $request, AuditLogger $auditLogger): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('work_orders.manage'), 403);

        $data = $request->validate([
            'customer_id' => ['nullable', 'exists:customers,id'],
            'customer_name' => ['required_without:customer_id', 'nullable', 'string', 'max:255'],
            'contract_no' => ['nullable', 'string', 'max:50'],
            'phone' => ['nullable', 'string', 'max:50'],
            'type' => ['required', 'in:maintenance,installation'],
            'technician_name' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:2000'],
        ]);

        $customer = ! empty($data['customer_id']) ? Customer::query()->find($data['customer_id']) : null;

        $workOrder = WorkOrder::create([
            'customer_id' => $customer?->id,
            'contract_no' => $customer?->contract_no ?? ($data['contract_no'] ?? null),
            'customer_name' => $customer?->name ?? $data['customer_name'],
            'phone' => $customer?->phone ?? ($data['phone'] ?? null),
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
