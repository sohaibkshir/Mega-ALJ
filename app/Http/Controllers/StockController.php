<?php

namespace App\Http\Controllers;

use App\Http\Requests\StockAdjustmentRequest;
use App\Http\Requests\StockPurchaseRequest;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StockController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Product::class);

        $allProducts = Product::query()
            ->withSum('stockMovements as stock_balance', 'qty')
            ->orderBy('name')
            ->get();

        $search = trim((string) $request->query('q', ''));
        $unit = in_array($request->query('unit'), ['قطعة', 'متر'], true) ? $request->query('unit') : '';
        $status = in_array($request->query('status'), ['low', 'available'], true) ? $request->query('status') : '';
        $selectedProductId = $request->integer('product_id') ?: null;

        $products = $allProducts->filter(function (Product $product) use ($search, $unit, $status, $selectedProductId): bool {
            if ($selectedProductId && $product->id !== $selectedProductId) {
                return false;
            }

            if ($search !== '' && mb_stripos($product->name, $search) === false) {
                return false;
            }

            if ($unit !== '' && $product->unit !== $unit) {
                return false;
            }

            $balance = (int) ($product->stock_balance ?? 0);
            $isLow = $product->min_stock > 0 && $balance <= $product->min_stock;

            if ($status === 'low' && ! $isLow) {
                return false;
            }

            if ($status === 'available' && $isLow) {
                return false;
            }

            return true;
        })->values();

        $selectedProduct = $selectedProductId
            ? $allProducts->firstWhere('id', $selectedProductId)
            : null;

        $movementsQuery = StockMovement::query()
            ->with(['product:id,name,unit', 'user:id,name'])
            ->latest('id');

        if ($selectedProduct) {
            $movementsQuery->where('product_id', $selectedProduct->id);
        } elseif ($search !== '' || $unit !== '' || $status !== '') {
            $filteredIds = $products->pluck('id')->all();
            $movementsQuery->whereIn('product_id', $filteredIds !== [] ? $filteredIds : [-1]);
        }

        $movements = $movementsQuery->paginate(25)->withQueryString();

        return view('stock.index', compact(
            'products',
            'allProducts',
            'movements',
            'selectedProduct',
            'selectedProductId',
            'search',
            'unit',
            'status',
        ));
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
