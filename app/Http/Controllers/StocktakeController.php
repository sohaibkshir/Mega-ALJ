<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Stocktake;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StocktakeController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless(
            $request->user()->hasPermission('stock.stocktake') || $request->user()->hasPermission('stock.adjust'),
            403,
        );

        $products = Product::query()
            ->withSum('stockMovements as stock_balance', 'qty')
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $stocktakes = Stocktake::query()
            ->with(['user:id,name', 'appliedBy:id,name', 'cancelledBy:id,name', 'items.product:id,name,unit'])
            ->latest('id')
            ->paginate(15);

        return view('stock.stocktakes', compact('products', 'stocktakes'));
    }

    public function store(Request $request, AuditLogger $auditLogger): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('stock.stocktake'), 403);

        $data = $request->validate([
            'notes' => ['nullable', 'string', 'max:255'],
            'counts' => ['required', 'array'],
            'counts.*' => ['nullable', 'integer', 'min:0'],
        ]);

        $entries = [];
        foreach ($data['counts'] as $productId => $actualRaw) {
            if ($actualRaw === null || $actualRaw === '') {
                continue;
            }

            $pid = (int) $productId;
            if ($pid <= 0 || isset($entries[$pid])) {
                continue;
            }

            $entries[$pid] = (int) $actualRaw * 1000;
        }

        if ($entries === []) {
            throw ValidationException::withMessages(['stocktake' => 'أدخل العدد الفعلي لصنف واحد على الأقل.']);
        }

        $productIds = array_keys($entries);

        // Reject if any selected product already exists in an open draft stocktake.
        $openProductIds = DB::table('stocktake_items')
            ->join('stocktakes', 'stocktakes.id', '=', 'stocktake_items.stocktake_id')
            ->where('stocktakes.status', 'draft')
            ->whereIn('stocktake_items.product_id', $productIds)
            ->pluck('stocktake_items.product_id')
            ->unique()
            ->all();

        if ($openProductIds !== []) {
            $names = Product::query()->whereIn('id', $openProductIds)->pluck('name')->implode('، ');
            throw ValidationException::withMessages([
                'stocktake' => "لا يمكن إنشاء مسودة جرد جديدة لأن الأصناف التالية لديها مسودة جرد مفتوحة: {$names}",
            ]);
        }

        $stocktake = DB::transaction(function () use ($entries, $productIds, $data, $request, $auditLogger): Stocktake {
            $products = Product::query()
                ->whereIn('id', $productIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($products->count() !== count($productIds)) {
                throw ValidationException::withMessages(['stocktake' => 'أحد الأصناف المختارة غير موجود.']);
            }

            $stocktake = Stocktake::create([
                'user_id' => $request->user()->id,
                'status' => 'draft',
                'notes' => $data['notes'] ?? null,
            ]);

            $itemsPayload = [];
            foreach ($entries as $pid => $actualQty) {
                $systemQty = (int) StockMovement::query()->where('product_id', $pid)->sum('qty');
                $itemsPayload[] = [
                    'product_id' => $pid,
                    'system_qty' => $systemQty,
                    'actual_qty' => $actualQty,
                    'diff_qty' => $actualQty - $systemQty,
                ];
            }

            $stocktake->items()->createMany($itemsPayload);

            $auditLogger->log(
                action: 'stocktake.created',
                auditable: $stocktake,
                newValues: ['items_count' => count($itemsPayload), 'notes' => $stocktake->notes],
                userId: $request->user()->id,
            );

            return $stocktake;
        });

        return redirect()->route('stocktakes.index')->with('status', "تم حفظ مسودة الجرد #{$stocktake->id} (لم يتغير المخزون بعد).");
    }

    public function apply(Request $request, Stocktake $stocktake, AuditLogger $auditLogger): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('stock.adjust'), 403);

        DB::transaction(function () use ($stocktake, $request, $auditLogger): void {
            $locked = Stocktake::query()->lockForUpdate()->findOrFail($stocktake->id);

            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages(['stocktake' => 'لا يمكن اعتماد هذا الجرد لأن حالته ليست مسودة.']);
            }

            $items = $locked->items()->with('product:id,name')->orderBy('product_id')->get();

            foreach ($items as $item) {
                if ($item->diff_qty === 0) {
                    continue;
                }

                Product::query()->lockForUpdate()->findOrFail($item->product_id);
                $available = (int) StockMovement::query()->where('product_id', $item->product_id)->sum('qty');

                if ($available + $item->diff_qty < 0) {
                    $productName = $item->product?->name ?? "#{$item->product_id}";
                    throw ValidationException::withMessages([
                        'stocktake' => "تعذر اعتماد الجرد: تطبيق الفرق سيجعل رصيد الصنف ({$productName}) سالباً.",
                    ]);
                }
            }

            foreach ($items as $item) {
                if ($item->diff_qty === 0) {
                    continue;
                }

                StockMovement::create([
                    'product_id' => $item->product_id,
                    'qty' => $item->diff_qty,
                    'type' => 'adjustment',
                    'user_id' => $request->user()->id,
                    'notes' => "اعتماد فرق جرد #{$locked->id}",
                ]);
            }

            $locked->update([
                'status' => 'applied',
                'applied_by' => $request->user()->id,
                'applied_at' => now(),
            ]);

            $auditLogger->log(
                action: 'stocktake.applied',
                auditable: $locked,
                oldValues: ['status' => 'draft'],
                newValues: ['status' => 'applied'],
                userId: $request->user()->id,
            );
        });

        return redirect()->route('stocktakes.index')->with('status', "تم اعتماد فروقات الجرد #{$stocktake->id} وتحديث المخزون.");
    }

    public function cancel(Request $request, Stocktake $stocktake, AuditLogger $auditLogger): RedirectResponse
    {
        abort_unless(
            $request->user()->hasPermission('stock.stocktake') || $request->user()->hasPermission('stock.adjust'),
            403,
        );

        DB::transaction(function () use ($stocktake, $request, $auditLogger): void {
            $locked = Stocktake::query()->lockForUpdate()->findOrFail($stocktake->id);

            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages(['stocktake' => 'لا يمكن إلغاء جرد غير مفتوح.']);
            }

            $locked->update([
                'status' => 'cancelled',
                'cancelled_by' => $request->user()->id,
                'cancelled_at' => now(),
            ]);

            $auditLogger->log(
                action: 'stocktake.cancelled',
                auditable: $locked,
                oldValues: ['status' => 'draft'],
                newValues: ['status' => 'cancelled'],
                userId: $request->user()->id,
            );
        });

        return redirect()->route('stocktakes.index')->with('status', "تم إلغاء مسودة الجرد #{$stocktake->id}.");
    }
}
