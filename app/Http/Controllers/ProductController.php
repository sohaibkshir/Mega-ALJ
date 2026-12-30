<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductRequest;
use App\Models\Product;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function index(): View
    {
        $this->authorize('viewAny', Product::class);

        $products = Product::query()
            ->withSum('stockMovements as stock_balance', 'qty')
            ->orderBy('id')
            ->get();

        return view('products.index', compact('products'));
    }

    public function store(StoreProductRequest $request, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validated();

        $product = Product::create([
            'name' => $data['name'],
            'unit' => $data['unit'],
            'price' => (int) round($data['price'] * 1000),
            'cost' => (int) round($data['cost'] * 1000),
            'max_discount' => (int) round($data['max_discount'] * 1000),
            'min_stock' => (int) round($data['min_stock'] * 1000),
            'is_active' => true,
        ]);

        $auditLogger->log(
            action: 'product.created',
            auditable: $product,
            newValues: ['name' => $product->name, 'unit' => $product->unit, 'price' => $product->price],
        );

        return redirect()->route('products.index')->with('status', "تمت إضافة الصنف {$product->name}.");
    }

    public function update(StoreProductRequest $request, Product $product, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validated();
        $canViewCost = $request->user()->can('viewCost', Product::class);

        $oldValues = [
            'name' => $product->name,
            'unit' => $product->unit,
            'price' => $product->price,
            'max_discount' => $product->max_discount,
            'min_stock' => $product->min_stock,
        ];

        $payload = [
            'name' => $data['name'],
            'unit' => $data['unit'],
            'price' => (int) round($data['price'] * 1000),
            'max_discount' => (int) round($data['max_discount'] * 1000),
            'min_stock' => (int) round($data['min_stock'] * 1000),
        ];

        if ($canViewCost) {
            $oldValues['cost'] = $product->cost;
            $payload['cost'] = (int) round($data['cost'] * 1000);
        }

        $product->update($payload);

        $newValues = [
            'name' => $product->name,
            'unit' => $product->unit,
            'price' => $product->price,
            'max_discount' => $product->max_discount,
            'min_stock' => $product->min_stock,
        ];
        if ($canViewCost) {
            $newValues['cost'] = $product->cost;
        }

        $auditLogger->log(
            action: 'product.updated',
            auditable: $product,
            oldValues: $oldValues,
            newValues: $newValues,
        );

        return redirect()->route('products.index')->with('status', "تم تحديث الصنف {$product->name}.");
    }
}
