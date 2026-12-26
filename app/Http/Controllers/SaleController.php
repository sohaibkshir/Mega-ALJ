<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSaleRequest;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Services\SaleService;
use App\Services\SubscriberLookup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SaleController extends Controller
{
    public function index(Request $request, SubscriberLookup $lookup): View
    {
        $this->authorize('viewAny', Sale::class);

        $contract = $request->query('contract');

        return view('sales.pos', [
            'products' => Product::query()
                ->where('is_active', true)
                ->withSum('stockMovements as stock_balance', 'qty')
                ->get(['id', 'name', 'unit', 'price', 'max_discount']),
            'customers' => Customer::query()->orderBy('name')->get(['id', 'name', 'contract_no']),
            'contract' => $contract,
            'name' => $lookup->findName($contract),
            'pending' => Sale::query()
                ->with('user:id,name')
                ->where('status', 'pending')
                ->where(function ($q) use ($request) {
                    $q->whereNull('user_id')->orWhere('user_id', '!=', $request->user()->id);
                })
                ->latest('id')
                ->get(),
        ]);
    }

    public function approvals(Request $request): View
    {
        abort_unless($request->user()->hasPermission('sales.approve'), 403);

        $pending = Sale::query()
            ->with(['user:id,name', 'items.product:id,name,unit'])
            ->where('status', 'pending')
            ->latest('id')
            ->get();

        return view('sales.approvals', compact('pending'));
    }

    public function store(StoreSaleRequest $request, SaleService $saleService): RedirectResponse
    {
        $sale = $saleService->create($request->validated(), $request->user());

        return $sale->status === 'completed'
            ? redirect("/sales/{$sale->id}")
            : redirect('/')->with('msg', 'البيع ينتظر موافقة المدير.');
    }

    public function approve(int $id, Request $request, SaleService $saleService): RedirectResponse
    {
        $sale = Sale::query()->findOrFail($id);
        $this->authorize('approve', $sale);

        $saleService->approve($id, $request->user());

        return redirect("/sales/{$id}");
    }

    public function cancel(int $id, Request $request, SaleService $saleService): RedirectResponse
    {
        $sale = Sale::query()->findOrFail($id);
        $this->authorize('cancel', $sale);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $saleService->cancel($id, $validated['reason'], $request->user());

        return redirect("/sales/{$id}")->with('status', 'تم إلغاء الفاتورة بعكس الحركات المالية والمخزنية.');
    }

    public function invoice(int $id): View
    {
        $this->authorize('viewAny', Sale::class);

        $sale = Sale::query()
            ->with(['items.product', 'user:id,name'])
            ->whereIn('status', ['completed', 'cancelled'])
            ->findOrFail($id);

        return view('sales.invoice', [
            'sale' => $sale,
            'items' => $sale->items,
        ]);
    }
}
