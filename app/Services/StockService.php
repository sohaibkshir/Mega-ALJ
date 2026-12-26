<?php

namespace App\Services;

use App\Models\Custody;
use App\Models\CustodyItem;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function deductForSale(Sale $sale): void
    {
        $items = $sale->items()->orderBy('product_id')->get();

        foreach ($items as $item) {
            // Lock product row in deterministic order to avoid stock race conditions and deadlocks.
            Product::query()->lockForUpdate()->findOrFail($item->product_id);

            $available = (int) StockMovement::query()
                ->where('product_id', $item->product_id)
                ->sum('qty');

            if ($available < $item->qty) {
                $this->fail('الكمية غير متوفرة', 'sale');
            }

            StockMovement::create([
                'product_id' => $item->product_id,
                'qty' => -$item->qty,
                'type' => 'sale',
                'sale_id' => $sale->id,
                'user_id' => $sale->user_id,
            ]);
        }
    }

    public function restoreForCancelledSale(Sale $sale, User $actor, string $reason): void
    {
        $items = $sale->items()->orderBy('product_id')->get();

        foreach ($items as $item) {
            Product::query()->lockForUpdate()->findOrFail($item->product_id);

            StockMovement::create([
                'product_id' => $item->product_id,
                'qty' => $item->qty,
                'type' => 'sale_cancel',
                'sale_id' => $sale->id,
                'user_id' => $actor->id,
                'notes' => "إلغاء فاتورة #{$sale->invoice_no}: {$reason}",
            ]);
        }
    }

    public function addStock(Product $product, int $qty, User $actor, string $notes = null): StockMovement
    {
        if ($qty <= 0) {
            $this->fail('الكمية يجب أن تكون أكبر من صفر.');
        }

        $this->validateUnitQuantity($product, $qty);

        return DB::transaction(function () use ($product, $qty, $actor, $notes): StockMovement {
            Product::query()->lockForUpdate()->findOrFail($product->id);

            $movement = StockMovement::create([
                'product_id' => $product->id,
                'qty' => $qty,
                'type' => 'purchase',
                'user_id' => $actor->id,
                'notes' => $notes,
            ]);

            $this->auditLogger->log(
                action: 'stock.purchase',
                auditable: $product,
                newValues: ['qty' => $qty, 'notes' => $notes],
                userId: $actor->id,
            );

            return $movement;
        });
    }

    public function adjustStock(Product $product, int $deltaQty, User $actor, string $reason): StockMovement
    {
        if ($deltaQty === 0) {
            $this->fail('كمية التسوية لا يمكن أن تكون صفراً.');
        }

        $this->validateUnitQuantity($product, abs($deltaQty));

        return DB::transaction(function () use ($product, $deltaQty, $actor, $reason): StockMovement {
            Product::query()->lockForUpdate()->findOrFail($product->id);

            $available = (int) StockMovement::query()
                ->where('product_id', $product->id)
                ->sum('qty');

            if ($available + $deltaQty < 0) {
                $this->fail('لا يمكن أن يصبح رصيد المخزون سالباً بعد التسوية.');
            }

            $movement = StockMovement::create([
                'product_id' => $product->id,
                'qty' => $deltaQty,
                'type' => 'adjustment',
                'user_id' => $actor->id,
                'notes' => $reason,
            ]);

            $this->auditLogger->log(
                action: 'stock.adjusted',
                auditable: $product,
                oldValues: ['balance' => $available],
                newValues: ['balance' => $available + $deltaQty, 'delta' => $deltaQty],
                reason: $reason,
                userId: $actor->id,
            );

            return $movement;
        });
    }

    /**
     * @param  array<int, array{product_id: int, qty: int}>  $items
     */
    public function issueCustody(string $technicianName, array $items, User $actor, ?string $notes = null): Custody
    {
        return DB::transaction(function () use ($technicianName, $items, $actor, $notes): Custody {
            usort($items, fn (array $a, array $b) => $a['product_id'] <=> $b['product_id']);

            $custody = Custody::create([
                'technician_name' => $technicianName,
                'delivered_by' => $actor->id,
                'delivered_at' => now(),
                'notes' => $notes,
            ]);

            $loggedItems = [];

            foreach ($items as $row) {
                $product = Product::query()->lockForUpdate()->findOrFail($row['product_id']);
                $qty = $row['qty'];

                if ($qty <= 0) {
                    $this->fail('الكمية يجب أن تكون أكبر من صفر.');
                }

                $this->validateUnitQuantity($product, $qty);

                $available = (int) StockMovement::query()
                    ->where('product_id', $product->id)
                    ->sum('qty');

                if ($available < $qty) {
                    $this->fail("الكمية غير متوفرة للصنف: {$product->name}");
                }

                StockMovement::create([
                    'product_id' => $product->id,
                    'qty' => -$qty,
                    'type' => 'custody_out',
                    'user_id' => $actor->id,
                    'notes' => "عهدة فني: {$technicianName}",
                ]);

                $custody->items()->create([
                    'product_id' => $product->id,
                    'qty' => $qty,
                ]);

                $loggedItems[] = ['product_id' => $product->id, 'qty' => $qty];
            }

            $this->auditLogger->log(
                action: 'custody.issued',
                auditable: $custody,
                newValues: ['technician_name' => $technicianName, 'items' => $loggedItems],
                reason: $notes,
                userId: $actor->id,
            );

            return $custody->fresh(['items.product', 'deliveredBy']);
        });
    }

    public function returnCustodyItem(CustodyItem $item, int $returnQty, User $actor, ?string $notes = null): void
    {
        if ($returnQty <= 0) {
            $this->fail('كمية الإرجاع يجب أن تكون أكبر من صفر.');
        }

        DB::transaction(function () use ($item, $returnQty, $actor, $notes): void {
            $lockedItem = CustodyItem::query()->lockForUpdate()->findOrFail($item->id);
            $product = Product::query()->lockForUpdate()->findOrFail($lockedItem->product_id);

            $this->validateUnitQuantity($product, $returnQty);

            if ($returnQty > $lockedItem->remainingQty()) {
                $this->fail('كمية الإرجاع أكبر من المتبقي في العهدة.');
            }

            $lockedItem->increment('returned_qty', $returnQty);

            StockMovement::create([
                'product_id' => $product->id,
                'qty' => $returnQty,
                'type' => 'custody_return',
                'user_id' => $actor->id,
                'notes' => $notes ?? "إرجاع من عهدة: {$lockedItem->custody->technician_name}",
            ]);

            $this->auditLogger->log(
                action: 'custody.returned',
                auditable: $lockedItem->custody,
                newValues: ['product_id' => $product->id, 'returned_qty' => $returnQty],
                reason: $notes,
                userId: $actor->id,
            );
        });
    }

    private function validateUnitQuantity(Product $product, int $qty): void
    {
        if ($product->unit === 'قطعة' && $qty % 1000 !== 0) {
            $this->fail("كمية الصنف ({$product->name}) بوحدة قطعة يجب أن تكون عدداً صحيحاً.");
        }
    }

    private function fail(string $message, string $key = 'stock'): never
    {
        throw ValidationException::withMessages([$key => $message]);
    }
}
