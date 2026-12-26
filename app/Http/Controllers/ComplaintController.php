<?php

namespace App\Http\Controllers;

use App\Models\Complaint;
use App\Models\Customer;
use App\Services\AuditLogger;
use App\Services\MaintenanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ComplaintController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->hasPermission('complaints.manage'), 403);

        $complaints = Complaint::query()
            ->with(['user:id,name', 'workOrder:id,complaint_id,status'])
            ->latest('id')
            ->paginate(20);

        $customers = Customer::query()->orderBy('name')->get(['id', 'name', 'contract_no', 'phone']);

        return view('complaints.index', compact('complaints', 'customers'));
    }

    public function store(Request $request, AuditLogger $auditLogger): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('complaints.manage'), 403);

        $data = $request->validate([
            'customer_id' => ['nullable', 'exists:customers,id'],
            'customer_name' => ['required_without:customer_id', 'nullable', 'string', 'max:255'],
            'contract_no' => ['nullable', 'string', 'max:50'],
            'phone' => ['nullable', 'string', 'max:50'],
            'description' => ['required', 'string', 'max:2000'],
        ]);

        $customer = ! empty($data['customer_id']) ? Customer::query()->find($data['customer_id']) : null;

        $complaint = Complaint::create([
            'customer_id' => $customer?->id,
            'contract_no' => $customer?->contract_no ?? ($data['contract_no'] ?? null),
            'customer_name' => $customer?->name ?? $data['customer_name'],
            'phone' => $customer?->phone ?? ($data['phone'] ?? null),
            'user_id' => $request->user()->id,
            'description' => $data['description'],
            'status' => 'open',
        ]);

        $auditLogger->log('complaint.created', auditable: $complaint, newValues: ['customer' => $complaint->customer_name]);

        return redirect()->route('complaints.index')->with('status', 'تم تسجيل الشكوى بنجاح.');
    }

    public function resolve(
        Request $request,
        Complaint $complaint,
        MaintenanceService $maintenanceService,
    ): RedirectResponse {
        abort_unless($request->user()->hasPermission('complaints.manage'), 403);

        $data = $request->validate([
            'remote_notes' => ['required', 'string', 'max:2000'],
        ]);

        $maintenanceService->resolveComplaint($complaint, $data['remote_notes'], $request->user());

        return redirect()->route('complaints.index')->with('status', 'تم إغلاق الشكوى بالمتابعة عن بعد.');
    }

    public function escalate(
        Request $request,
        Complaint $complaint,
        MaintenanceService $maintenanceService,
    ): RedirectResponse {
        abort_unless(
            $request->user()->hasPermission('complaints.manage') || $request->user()->hasPermission('work_orders.manage'),
            403,
        );

        $data = $request->validate([
            'technician_name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        $maintenanceService->escalateToWorkOrder(
            complaint: $complaint,
            technicianName: $data['technician_name'],
            description: ($data['description'] ?? null) ?: $complaint->description,
            actor: $request->user(),
        );

        return redirect()->route('work-orders.index')->with('status', 'تم تحويل الشكوى إلى أمر عمل.');
    }
}
