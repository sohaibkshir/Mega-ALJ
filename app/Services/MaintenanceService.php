<?php

namespace App\Services;

use App\Models\Complaint;
use App\Models\CustodyItem;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MaintenanceService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function resolveComplaint(Complaint $complaint, string $remoteNotes, User $actor): Complaint
    {
        return DB::transaction(function () use ($complaint, $remoteNotes, $actor): Complaint {
            $locked = Complaint::query()->lockForUpdate()->findOrFail($complaint->id);

            $locked->update([
                'remote_notes' => $remoteNotes,
                'status' => 'resolved',
                'resolved_at' => now(),
            ]);

            $this->auditLogger->log(
                action: 'complaint.resolved',
                auditable: $locked,
                newValues: ['remote_notes' => $remoteNotes],
                userId: $actor->id,
            );

            return $locked->fresh();
        });
    }

    public function escalateToWorkOrder(
        Complaint $complaint,
        string $technicianName,
        string $description,
        User $actor,
    ): WorkOrder {
        return DB::transaction(function () use ($complaint, $technicianName, $description, $actor): WorkOrder {
            $locked = Complaint::query()->lockForUpdate()->findOrFail($complaint->id);

            if (! $locked->contract_no) {
                $this->fail('لا يمكن تحويل الشكوى إلى أمر عمل قبل إضافة رقم العقد.');
            }

            $locked->update(['status' => 'escalated']);

            $workOrder = WorkOrder::create([
                'complaint_id' => $locked->id,
                'customer_id' => $locked->customer_id,
                'contract_no' => $locked->contract_no,
                'customer_name' => $locked->customer_name,
                'phone' => $locked->phone,
                'type' => 'maintenance',
                'technician_name' => $technicianName,
                'description' => $description,
                'status' => 'open',
                'created_by' => $actor->id,
            ]);

            $this->auditLogger->log(
                action: 'work_order.created',
                auditable: $workOrder,
                newValues: ['complaint_id' => $locked->id, 'technician_name' => $technicianName],
                userId: $actor->id,
            );

            return $workOrder->fresh();
        });
    }

    public function closeWorkOrder(
        WorkOrder $workOrder,
        string $report,
        ?int $custodyItemId,
        int $consumedQty,
        User $actor,
    ): WorkOrder {
        return DB::transaction(function () use ($workOrder, $report, $custodyItemId, $consumedQty, $actor): WorkOrder {
            $locked = WorkOrder::query()->lockForUpdate()->findOrFail($workOrder->id);

            if ($locked->status !== 'open') {
                $this->fail('أمر العمل مغلق مسبقاً.');
            }

            if ($custodyItemId && $consumedQty > 0) {
                if ($consumedQty % 1000 !== 0) {
                    $this->fail('الكمية المستهلكة يجب أن تكون عدداً صحيحاً بدون كسور.');
                }
                $custodyItem = CustodyItem::query()->lockForUpdate()->findOrFail($custodyItemId);
                if ($consumedQty > $custodyItem->remainingQty()) {
                    $this->fail('الكمية المستهلكة أكبر من المتبقي في عهدة الفني.');
                }
                $custodyItem->increment('consumed_qty', $consumedQty);
            }

            $locked->update([
                'status' => 'closed',
                'closed_by' => $actor->id,
                'closed_at' => now(),
                'technician_report' => $report,
            ]);

            if ($locked->complaint_id) {
                Complaint::query()->where('id', $locked->complaint_id)->update([
                    'status' => 'resolved',
                    'resolved_at' => now(),
                ]);
            }

            $this->auditLogger->log(
                action: 'work_order.closed',
                auditable: $locked,
                newValues: [
                    'custody_item_id' => $custodyItemId,
                    'consumed_qty' => $consumedQty,
                    'report' => $report,
                ],
                userId: $actor->id,
            );

            return $locked->fresh();
        });
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['maintenance' => $message]);
    }
}
