<?php

namespace App\Http\Controllers;

use App\Http\Requests\StockAdjustmentRequest;
use App\Http\Requests\StockPurchaseRequest;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class StockController extends Controller
{
    public function index(): View
    {
        $this->authorize('viewAny', Product::class);

        $products = Product::query()
            ->withSum('stockMovements as stock_balance', 'qty')
            ->orderBy('name')
            ->get();

        $movements = StockMovement::query()
            ->with(['product:id,name,unit', 'user:id,name'])
            ->latest('id')
            ->paginate(25);

        return view('stock.index', compact('products', 'movements'));
    }

    public function purchase(StockPurchaseRequest $request, StockService $stockService): RedirectResponse
    {
        $data = $request->validated();
        $product = Product::query()->findOrFail($data['product_id']);
        $qty = (int) round($data['qty'] * 1000);

        $stockService->addStock($product, $qty, $request->user(), $data['notes'] ?? null);

        return redirect()->route('stock.index')->with('status', "تم توريد {$product->name} إلى المخزن.");
    }

    public function adjust(StockAdjustmentRequest $request, StockService $stockService): RedirectResponse
    {
        $data = $request->validated();
        $product = Product::query()->findOrFail($data['product_id']);
        $delta = (int) round($data['qty'] * 1000);

        $stockService->adjustStock($product, $delta, $request->user(), $data['reason']);

        return redirect()->route('stock.index')->with('status', "تمت تسوية مخزون {$product->name} وتسجيلها.");
    }
}
