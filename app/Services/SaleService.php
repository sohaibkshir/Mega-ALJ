<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaleService
{
    public function __construct(
        private readonly StockService $stockService,
        private readonly SubscriberLookup $subscriberLookup,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function create(array $data, ?User $actor = null): Sale
    {
        $customerId = $data['customer_id'] ?? null;
        $contractNo = $data['contract_no'] ?? null;
        $customerName = null;

        if ($customerId) {
            $customer = Customer::query()->findOrFail($customerId);
            if ($customer->contract_no === null && ! empty($contractNo)) {
                $this->fail('العميل المحدد ليس لديه رقم عقد مربوط. اربط العقد من صفحة العملاء أولاً.');
            }
            $customerName = $customer->name;
            $contractNo = $customer->contract_no;
        } elseif (! empty($contractNo)) {
            $customerName = $this->subscriberLookup->findName($contractNo);
            if (! $customerName) {
                $this->fail('رقم العقد غير موجود');
            }
            $customerId = Customer::query()->where('contract_no', $contractNo)->value('id');
        }

        $paymentType = $data['payment_type'] ?? 'immediate';

        if ($paymentType !== 'immediate') {
            if ($actor && ! $actor->hasPermission('sales.credit')) {
                $this->fail('ليس لديك صلاحية البيع الآجل أو التقسيط.');
            }
            if (! $customerName) {
                $this->fail('البيع الآجل والتقسيط يتطلب تحديد عميل أو رقم عقد.');
            }
        }

        return DB::transaction(function () use ($data, $customerId, $contractNo, $customerName, $paymentType, $actor): Sale {
            $lines = [];
            $total = 0;
            $targetStatus = 'completed';

            foreach ($data['items'] as $item) {
                if (empty($item['id']) || empty($item['qty'])) {
                    continue;
                }

                $product = Product::query()->findOrFail($item['id']);
                $qty = (int) round($item['qty'] * 1000);
                $discount = (int) round(($item['discount'] ?? 0) * 1000);

                if ($discount > 0 && $actor && ! $actor->hasPermission('sales.discount')) {
                    $this->fail('ليس لديك صلاحية تطبيق تخفيض.');
                }

                if ($product->unit === 'قطعة' && $qty % 1000 !== 0) {
                    $this->fail('كمية القطع عدد صحيح');
                }

                if ($discount > $product->price) {
                    $this->fail('التخفيض أكبر من السعر');
                }

                if ($discount > $product->max_discount) {
                    $targetStatus = 'pending';
                }

                $total += intdiv(($product->price - $discount) * $qty, 1000);

                $lines[] = [
                    'product_id' => $product->id,
                    'qty' => $qty,
                    'price' => $product->price,
                    'cost' => $product->cost,
                    'discount' => $discount,
                ];
            }

            if ($lines === []) {
                $this->fail('اختر صنفاً وكمية');
            }

            if ($paymentType === 'credit') {
                $targetStatus = 'pending';
            }

            $downPayment = 0;
            $isNewInstallation = (bool) ($data['is_new_installation'] ?? false);
            $installmentRows = [];

            if ($paymentType === 'installment') {
                if (! $isNewInstallation) {
                    $this->fail('التقسيط متاح للتركيب الجديد فقط.');
                }

                $downPayment = (int) round(($data['down_payment'] ?? 0) * 1000);
                $installmentsSum = 0;

                foreach ($data['installments'] ?? [] as $row) {
                    if (empty($row['due_date']) || empty($row['amount'])) {
                        continue;
                    }
                    $amount = (int) round($row['amount'] * 1000);
                    if ($amount <= 0) {
                        continue;
                    }
                    $installmentsSum += $amount;
                    $installmentRows[] = [
                        'due_date' => $row['due_date'],
                        'amount' => $amount,
                    ];
                }

                if ($installmentRows === [] || ($downPayment + $installmentsSum) !== $total) {
                    $this->fail('مجموع الدفعة المقدمة والأقساط يجب أن يساوي إجمالي الفاتورة.');
                }
            }

            $sale = Sale::create([
                'customer_id' => $customerId,
                'contract_no' => $customerName ? $contractNo : null,
                'customer' => $customerName,
                'user_id' => $actor?->id,
                'method' => $data['method'],
                'payment_type' => $paymentType,
                'status' => 'pending',
                'total' => $total,
                'down_payment' => $downPayment,
                'is_new_installation' => $isNewInstallation,
            ]);

            $sale->items()->createMany($lines);

            if ($installmentRows !== []) {
                $sale->installments()->createMany($installmentRows);
            }

            if ($targetStatus === 'completed') {
                $this->complete($sale, $actor);
            } else {
                $this->auditLogger->log(
                    action: 'sale.pending_approval',
                    auditable: $sale,
                    newValues: ['total' => $total, 'method' => $data['method'], 'payment_type' => $paymentType],
                    userId: $actor?->id,
                );
            }

            return $sale->fresh();
        });
    }

    public function approve(int $saleId, ?User $actor = null): Sale
    {
        return DB::transaction(function () use ($saleId, $actor): Sale {
            $sale = Sale::query()->lockForUpdate()->find($saleId);

            abort_unless($sale?->status === 'pending', 409);

            if ($actor && $sale->user_id !== null && (int) $sale->user_id === (int) $actor->id) {
                abort(403, 'لا يمكن الموافقة على طلبك الشخصي.');
            }

            $this->complete($sale, $actor);

            $sale->update([
                'approved_by' => $actor?->id,
                'approved_at' => now(),
            ]);

            $this->auditLogger->log(
                action: 'sale.approved',
                auditable: $sale,
                newValues: ['invoice_no' => $sale->invoice_no, 'total' => $sale->total],
                userId: $actor?->id,
            );

            return $sale->fresh();
        });
    }

    public function cancel(int $saleId, string $reason, User $actor): Sale
    {
        return DB::transaction(function () use ($saleId, $reason, $actor): Sale {
            $sale = Sale::query()->lockForUpdate()->find($saleId);

            abort_unless($sale?->status === 'completed', 409);

            $this->stockService->restoreForCancelledSale($sale, $actor, $reason);

            $paidAmount = (int) $sale->payments()->sum('amount');
            if ($paidAmount > 0) {
                Payment::create([
                    'sale_id' => $sale->id,
                    'amount' => -$paidAmount,
                    'method' => $sale->method,
                    'user_id' => $actor->id,
                    'paid_at' => now(),
                    'notes' => "إلغاء فاتورة #{$sale->invoice_no}: {$reason}",
                ]);
            }

            $sale->update([
                'status' => 'cancelled',
                'cancelled_by' => $actor->id,
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
            ]);

            $this->auditLogger->log(
                action: 'sale.cancelled',
                auditable: $sale,
                oldValues: ['status' => 'completed', 'invoice_no' => $sale->invoice_no],
                newValues: ['status' => 'cancelled'],
                reason: $reason,
                userId: $actor->id,
            );

            return $sale->fresh();
        });
    }

    private function complete(Sale $sale, ?User $actor = null): void
    {
        $this->stockService->deductForSale($sale);

        $invoiceNo = (int) Sale::query()->lockForUpdate()->max('invoice_no') + 1;

        $sale->update([
            'status' => 'completed',
            'invoice_no' => $invoiceNo,
        ]);

        Invoice::create([
            'sale_id' => $sale->id,
            'invoice_no' => $invoiceNo,
            'issued_at' => now(),
        ]);

        if ($sale->payment_type === 'immediate') {
            Payment::create([
                'sale_id' => $sale->id,
                'amount' => $sale->total,
                'method' => $sale->method,
                'user_id' => $actor?->id ?? $sale->user_id,
                'paid_at' => now(),
            ]);
        } elseif ($sale->payment_type === 'installment' && $sale->down_payment > 0) {
            Payment::create([
                'sale_id' => $sale->id,
                'amount' => $sale->down_payment,
                'method' => $sale->method,
                'user_id' => $actor?->id ?? $sale->user_id,
                'paid_at' => now(),
                'notes' => 'دفعة مقدمة للتقسيط',
            ]);
        }
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['sale' => $message]);
    }
}
