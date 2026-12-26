<?php

namespace App\Services;

use App\Models\RechargePoint;
use App\Models\RechargeStatement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RechargeService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function createStatement(
        RechargePoint $point,
        string $month,
        int $grossAmount,
        User $actor,
    ): RechargeStatement {
        if ($grossAmount <= 0) {
            $this->fail('إجمالي الشحن يجب أن يكون أكبر من صفر.');
        }

        return DB::transaction(function () use ($point, $month, $grossAmount, $actor): RechargeStatement {
            $commission = $point->calculateCommission($grossAmount);
            $net = max(0, $grossAmount - $commission);

            $statement = RechargeStatement::create([
                'recharge_point_id' => $point->id,
                'month' => $month,
                'gross_amount' => $grossAmount,
                'commission_amount' => $commission,
                'net_amount' => $net,
                'status' => $net === 0 ? 'paid' : 'pending',
                'created_by' => $actor->id,
            ]);

            $this->auditLogger->log(
                action: 'recharge.statement_created',
                auditable: $statement,
                newValues: ['month' => $month, 'gross' => $grossAmount, 'net' => $net],
                userId: $actor->id,
            );

            return $statement->fresh();
        });
    }

    public function recordPayment(RechargeStatement $statement, int $amount, User $actor): RechargeStatement
    {
        if ($amount <= 0) {
            $this->fail('مبلغ السداد يجب أن يكون أكبر من صفر.');
        }

        return DB::transaction(function () use ($statement, $amount, $actor): RechargeStatement {
            $locked = RechargeStatement::query()->lockForUpdate()->findOrFail($statement->id);

            if ($amount > $locked->remainingAmount()) {
                $this->fail('مبلغ السداد أكبر من المبلغ المتبقي.');
            }

            $newPaid = $locked->paid_amount + $amount;
            $status = $newPaid === $locked->net_amount ? 'paid' : 'partial';

            $locked->update([
                'paid_amount' => $newPaid,
                'status' => $status,
                'paid_at' => now(),
            ]);

            $this->auditLogger->log(
                action: 'recharge.payment_recorded',
                auditable: $locked,
                newValues: ['amount' => $amount, 'status' => $status],
                userId: $actor->id,
            );

            return $locked->fresh();
        });
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['recharge' => $message]);
    }
}
