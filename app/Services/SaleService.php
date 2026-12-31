<?php

namespace App\Services;

use App\Models\CustodyItem;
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

            foreach ($data['items'] as $item) {
                if (empty($item['id']) || empty($item['qty'])) {
                    continue;
                }

                $product = Product::query()->findOrFail($item['id']);
                $qty = (int) round($item['qty'] * 1000);
                $discount = (int) round(($item['discount'] ?? 0) * 1000);

                if ($discount > 0 && $actor && ! $actor->hasPermission('sales.discount') && ! $actor->hasPermission('sales.discount_override')) {
                    $this->fail('ليس لديك صلاحية تطبيق تخفيض.');
                }

                if ($qty % 1000 !== 0) {
                    $this->fail('الكمية يجب أن تكون عدداً صحيحاً بدون كسور.');
                }

                if ($discount > $product->price) {
                    $this->fail('التخفيض أكبر من السعر');
                }

                if ($discount > $product->max_discount && (! $actor || ! $actor->hasPermission('sales.discount_override'))) {
                    $this->fail('ليس لديك صلاحية تجاوز سقف التخفيض.');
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

            $method = $paymentType === 'credit' ? null : ($data['method'] ?? null);
            $cashAmount = (int) round(($data['cash_amount'] ?? 0) * 1000);

            if ($paymentType === 'immediate' && empty($method)) {
                $this->fail('يرجى تحديد طريقة الدفع.');
            }

            if ($paymentType === 'installment' && $downPayment > 0 && empty($method)) {
                $this->fail('يرجى تحديد طريقة دفع الدفعة المقدمة.');
            }

            $payableNow = match ($paymentType) {
                'immediate' => $total,
                'installment' => $downPayment,
                default => 0,
            };

            if ($payableNow > 0 && in_array($method, ['cash_card', 'cash_transfer'], true)) {
                $secondPart = $payableNow - $cashAmount;
                if ($cashAmount <= 0 || $secondPart <= 0) {
                    $this->fail('في الدفع المختلط يجب أن يكون المبلغ النقدي والباقي للطريقة الثانية أكبر من صفر.');
                }
            }

            $sale = Sale::create([
                'customer_id' => $customerId,
                'contract_no' => $customerName ? $contractNo : null,
                'customer' => $customerName,
                'user_id' => $actor?->id,
                'method' => $method,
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

            $this->complete($sale, $actor, $cashAmount);

            $this->auditLogger->log(
                action: 'sale.created',
                auditable: $sale,
                newValues: ['invoice_no' => $sale->invoice_no, 'total' => $total, 'method' => $method, 'payment_type' => $paymentType],
                userId: $actor?->id,
            );

            return $sale->fresh();
        });
    }

    public function createFromCustody(CustodyItem $custodyItem, array $data, User $actor): Sale
    {
        $contractNo = trim((string) ($data['contract_no'] ?? ''));
        if ($contractNo === '') {
            $this->fail('رقم العقد إجباري للبيع من العهدة.');
        }

        $localCustomer = Customer::query()->where('contract_no', $contractNo)->first();
        $customerId = $localCustomer?->id;
        $customerName = $localCustomer?->name ?? $this->subscriberLookup->findName($contractNo);

        if (! $customerName) {
            $this->fail('رقم العقد غير موجود.');
        }

        $subscriberName = trim((string) ($data['subscriber_name'] ?? ''));
        if ($subscriberName === '') {
            $this->fail('اسم المشترك إجباري للبيع من العهدة.');
        }

        if ($subscriberName !== $customerName) {
            $this->fail('اسم المشترك لا يطابق الاسم المسجل لرقم العقد.');
        }

        $paymentType = $data['payment_type'] ?? 'immediate';

        if ($paymentType !== 'immediate' && ! $actor->hasPermission('sales.credit')) {
            $this->fail('ليس لديك صلاحية البيع الآجل أو التقسيط.');
        }

        return DB::transaction(function () use ($custodyItem, $data, $customerId, $contractNo, $customerName, $paymentType, $actor): Sale {
            $lockedItem = CustodyItem::query()->with('custody')->lockForUpdate()->findOrFail($custodyItem->id);
            $product = Product::query()->findOrFail($lockedItem->product_id);

            $qty = (int) round(($data['qty'] ?? 0) * 1000);
            $discount = (int) round(($data['discount'] ?? 0) * 1000);

            if ($qty <= 0 || $qty % 1000 !== 0) {
                $this->fail('الكمية يجب أن تكون عدداً صحيحاً أكبر من صفر.');
            }

            if ($qty > $lockedItem->remainingQty()) {
                $this->fail('الكمية المطلوبة أكبر من المتبقي في عهدة الفني.');
            }

            if ($discount > 0 && ! $actor->hasPermission('sales.discount') && ! $actor->hasPermission('sales.discount_override')) {
                $this->fail('ليس لديك صلاحية تطبيق تخفيض.');
            }

            if ($discount > $product->price) {
                $this->fail('التخفيض أكبر من السعر.');
            }

            if ($discount > $product->max_discount && ! $actor->hasPermission('sales.discount_override')) {
                $this->fail('ليس لديك صلاحية تجاوز سقف التخفيض.');
            }

            $total = intdiv(($product->price - $discount) * $qty, 1000);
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

            $method = $paymentType === 'credit' ? null : ($data['method'] ?? null);
            $cashAmount = (int) round(($data['cash_amount'] ?? 0) * 1000);

            if ($paymentType === 'immediate' && empty($method)) {
                $this->fail('يرجى تحديد طريقة الدفع.');
            }

            if ($paymentType === 'installment' && $downPayment > 0 && empty($method)) {
                $this->fail('يرجى تحديد طريقة دفع الدفعة المقدمة.');
            }

            $payableNow = match ($paymentType) {
                'immediate' => $total,
                'installment' => $downPayment,
                default => 0,
            };

            if ($payableNow > 0 && in_array($method, ['cash_card', 'cash_transfer'], true)) {
                $secondPart = $payableNow - $cashAmount;
                if ($cashAmount <= 0 || $secondPart <= 0) {
                    $this->fail('في الدفع المختلط يجب أن يكون المبلغ النقدي والباقي للطريقة الثانية أكبر من صفر.');
                }
            }

            $lockedItem->increment('sold_qty', $qty);

            $invoiceNo = (int) Sale::query()->lockForUpdate()->max('invoice_no') + 1;

            $sale = Sale::create([
                'invoice_no' => $invoiceNo,
                'custody_item_id' => $lockedItem->id,
                'customer_id' => $customerId,
                'contract_no' => $contractNo,
                'customer' => $customerName,
                'technician_name' => $lockedItem->custody?->technician_name,
                'user_id' => $actor->id,
                'method' => $method,
                'payment_type' => $paymentType,
                'status' => 'completed',
                'total' => $total,
                'down_payment' => $downPayment,
                'is_new_installation' => $isNewInstallation,
            ]);

            $sale->items()->create([
                'product_id' => $product->id,
                'qty' => $qty,
                'price' => $product->price,
                'cost' => $product->cost,
                'discount' => $discount,
            ]);

            if ($installmentRows !== []) {
                $sale->installments()->createMany($installmentRows);
            }

            Invoice::create([
                'sale_id' => $sale->id,
                'invoice_no' => $invoiceNo,
                'issued_at' => now(),
            ]);

            if ($sale->payment_type === 'immediate') {
                $this->recordInitialPayments($sale, $sale->total, $cashAmount, $actor->id);
            } elseif ($sale->payment_type === 'installment' && $sale->down_payment > 0) {
                $this->recordInitialPayments($sale, $sale->down_payment, $cashAmount, $actor->id, 'دفعة مقدمة للتقسيط');
            }

            $this->auditLogger->log(
                action: 'custody.sold',
                auditable: $sale,
                newValues: [
                    'invoice_no' => $invoiceNo,
                    'custody_item_id' => $lockedItem->id,
                    'technician_name' => $lockedItem->custody?->technician_name,
                    'contract_no' => $contractNo,
                    'qty' => $qty,
                    'total' => $total,
                ],
                userId: $actor->id,
            );

            return $sale->fresh();
        });
    }

    public function cancel(int $saleId, string $reason, User $actor): Sale
    {
        return DB::transaction(function () use ($saleId, $reason, $actor): Sale {
            $sale = Sale::query()->lockForUpdate()->find($saleId);

            abort_unless($sale?->status === 'completed', 409);

            if ($sale->custody_item_id !== null) {
                $lockedItem = CustodyItem::query()->lockForUpdate()->findOrFail($sale->custody_item_id);
                $soldQty = (int) $sale->items()->sum('qty');
                $lockedItem->update([
                    'sold_qty' => max(0, $lockedItem->sold_qty - $soldQty),
                ]);
            } else {
                $this->stockService->restoreForCancelledSale($sale, $actor, $reason);
            }

            $netByMethod = $sale->payments()
                ->selectRaw('method, COALESCE(SUM(amount), 0) as net_amount')
                ->groupBy('method')
                ->pluck('net_amount', 'method');

            foreach ($netByMethod as $method => $netAmount) {
                $netAmount = (int) $netAmount;
                if ($netAmount > 0) {
                    Payment::create([
                        'sale_id' => $sale->id,
                        'amount' => -$netAmount,
                        'method' => $method,
                        'user_id' => $actor->id,
                        'paid_at' => now(),
                        'notes' => "إلغاء فاتورة #{$sale->invoice_no}: {$reason}",
                    ]);
                }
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

    private function complete(Sale $sale, ?User $actor = null, int $cashAmount = 0): void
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

        $userId = $actor?->id ?? $sale->user_id;

        if ($sale->payment_type === 'immediate') {
            $this->recordInitialPayments($sale, $sale->total, $cashAmount, $userId);
        } elseif ($sale->payment_type === 'installment' && $sale->down_payment > 0) {
            $this->recordInitialPayments($sale, $sale->down_payment, $cashAmount, $userId, 'دفعة مقدمة للتقسيط');
        }
    }

    private function recordInitialPayments(
        Sale $sale,
        int $payableAmount,
        int $cashAmount,
        ?int $userId,
        ?string $notes = null,
    ): void {
        if ($payableAmount <= 0 || empty($sale->method)) {
            return;
        }

        if (in_array($sale->method, ['cash_card', 'cash_transfer'], true)) {
            $secondMethod = $sale->method === 'cash_card' ? 'card' : 'transfer';
            $secondAmount = $payableAmount - $cashAmount;

            if ($cashAmount <= 0 || $secondAmount <= 0) {
                $this->fail('في الدفع المختلط يجب أن يكون المبلغ النقدي والباقي للطريقة الثانية أكبر من صفر.');
            }

            Payment::create([
                'sale_id' => $sale->id,
                'amount' => $cashAmount,
                'method' => 'cash',
                'user_id' => $userId,
                'paid_at' => now(),
                'notes' => $notes,
            ]);

            Payment::create([
                'sale_id' => $sale->id,
                'amount' => $secondAmount,
                'method' => $secondMethod,
                'user_id' => $userId,
                'paid_at' => now(),
                'notes' => $notes,
            ]);

            return;
        }

        Payment::create([
            'sale_id' => $sale->id,
            'amount' => $payableAmount,
            'method' => $sale->method,
            'user_id' => $userId,
            'paid_at' => now(),
            'notes' => $notes,
        ]);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['sale' => $message]);
    }
}
