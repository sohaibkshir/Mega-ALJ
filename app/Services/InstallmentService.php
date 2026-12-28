<?php

namespace App\Services;

use App\Models\Installment;
use App\Models\Payment;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InstallmentService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function payInstallment(Installment $installment, int $amount, string $method, User $actor): Installment
    {
        if ($amount <= 0) {
            $this->fail('مبلغ السداد يجب أن يكون أكبر من صفر.');
        }

        return DB::transaction(function () use ($installment, $amount, $method, $actor): Installment {
            // Lock Sale first to match SaleService::cancel lock order and avoid deadlocks.
            $sale = Sale::query()->lockForUpdate()->findOrFail($installment->sale_id);

            if ($sale->status !== 'completed') {
                $this->fail('لا يمكن سداد قسط لفاتورة غير مكتملة أو ملغاة.');
            }

            $locked = Installment::query()->lockForUpdate()->findOrFail($installment->id);
            $remaining = $locked->remainingAmount();

            if ($amount > $remaining) {
                $this->fail('مبلغ السداد أكبر من المتبقي في القسط.');
            }

            $newPaid = $locked->paid_amount + $amount;
            $status = $newPaid === $locked->amount ? 'paid' : 'partial';

            $locked->update([
                'paid_amount' => $newPaid,
                'status' => $status,
                'paid_at' => now(),
            ]);

            Payment::create([
                'sale_id' => $locked->sale_id,
                'amount' => $amount,
                'method' => $method,
                'user_id' => $actor->id,
                'paid_at' => now(),
                'notes' => "سداد قسط #{$locked->id}",
            ]);

            $this->auditLogger->log(
                action: 'installment.paid',
                auditable: $locked,
                newValues: ['amount' => $amount, 'status' => $status],
                userId: $actor->id,
            );

            return $locked->fresh();
        });
    }

    public function payCreditSale(Sale $sale, int $amount, string $method, User $actor): Payment
    {
        if ($amount <= 0) {
            $this->fail('مبلغ السداد يجب أن يكون أكبر من صفر.');
        }

        return DB::transaction(function () use ($sale, $amount, $method, $actor): Payment {
            $lockedSale = Sale::query()->lockForUpdate()->findOrFail($sale->id);

            if ($lockedSale->payment_type !== 'credit' || $lockedSale->status !== 'completed') {
                $this->fail('هذه الفاتورة ليست بيعاً آجلاً مكتملًا.');
            }

            $paid = (int) $lockedSale->payments()->sum('amount');
            $remaining = $lockedSale->total - $paid;

            if ($amount > $remaining) {
                $this->fail('مبلغ السداد أكبر من الدين المتبقي.');
            }

            $payment = Payment::create([
                'sale_id' => $lockedSale->id,
                'amount' => $amount,
                'method' => $method,
                'user_id' => $actor->id,
                'paid_at' => now(),
                'notes' => 'سداد دين آجل',
            ]);

            $this->auditLogger->log(
                action: 'credit.paid',
                auditable: $lockedSale,
                newValues: ['amount' => $amount, 'remaining' => $remaining - $amount],
                userId: $actor->id,
            );

            return $payment;
        });
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['installment' => $message]);
    }
}
