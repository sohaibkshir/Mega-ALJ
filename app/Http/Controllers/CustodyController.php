<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCustodyRequest;
use App\Models\Custody;
use App\Models\CustodyItem;
use App\Models\Product;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CustodyController extends Controller
{
    public function index(): View
    {
        $this->authorize('manageCustody', Product::class);

        $products = Product::query()
            ->withSum('stockMovements as stock_balance', 'qty')
            ->orderBy('name')
            ->get();

        $custodies = Custody::query()
            ->with(['items.product', 'deliveredBy:id,name'])
            ->latest('id')
            ->paginate(20);

        return view('custodies.index', compact('products', 'custodies'));
    }

    public function store(StoreCustodyRequest $request, StockService $stockService): RedirectResponse
    {
        $data = $request->validated();
        $items = [];

        foreach ($data['items'] as $row) {
            if (empty($row['product_id']) || empty($row['qty'])) {
                continue;
            }

            $items[] = [
                'product_id' => (int) $row['product_id'],
                'qty' => (int) round($row['qty'] * 1000),
            ];
        }

        if ($items === []) {
            throw ValidationException::withMessages(['stock' => 'اختر صنفاً واحداً وكمية على الأقل.']);
        }

        $custody = $stockService->issueCustody(
            technicianName: $data['technician_name'],
            items: $items,
            actor: $request->user(),
            notes: $data['notes'] ?? null,
        );

        return redirect()->route('custodies.receipt', $custody);
    }

    public function receipt(Custody $custody): View
    {
        $this->authorize('manageCustody', Product::class);

        $custody->load(['items.product', 'deliveredBy:id,name']);

        return view('custodies.receipt', compact('custody'));
    }

    public function returnItem(Request $request, CustodyItem $custodyItem, StockService $stockService): RedirectResponse
    {
        $this->authorize('manageCustody', Product::class);

        $validated = $request->validate([
            'qty' => ['required', 'integer', 'gt:0'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $stockService->returnCustodyItem(
            item: $custodyItem,
            returnQty: (int) round($validated['qty'] * 1000),
            actor: $request->user(),
            notes: $validated['notes'] ?? null,
        );

        return redirect()->route('custodies.index')->with('status', 'تم إرجاع الكمية من العهدة إلى المخزن.');
    }
}
