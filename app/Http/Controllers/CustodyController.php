<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCustodyRequest;
use App\Models\Custody;
use App\Models\CustodyItem;
use App\Models\Product;
use App\Services\SaleService;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CustodyController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewCustodies', Product::class);

        $tab = $request->query('tab') === 'history' ? 'history' : 'active';

        $products = Product::query()
            ->withSum('stockMovements as stock_balance', 'qty')
            ->orderBy('name')
            ->get();

        $custodiesQuery = Custody::query()
            ->with(['items.product', 'deliveredBy:id,name'])
            ->latest('id');

        if ($tab === 'active') {
            $custodiesQuery->whereHas('items', function ($q) {
                $q->whereRaw('(qty - consumed_qty - returned_qty - sold_qty) > 0');
            });
        } else {
            $custodiesQuery->whereDoesntHave('items', function ($q) {
                $q->whereRaw('(qty - consumed_qty - returned_qty - sold_qty) > 0');
            });
        }

        $custodies = $custodiesQuery->paginate(20)->withQueryString();

        return view('custodies.index', compact('products', 'custodies', 'tab'));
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
        $this->authorize('viewCustodies', Product::class);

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

    public function sellForm(CustodyItem $custodyItem): View
    {
        $this->authorize('sellFromCustody', Product::class);

        $custodyItem->load(['custody', 'product']);
        abort_if($custodyItem->remainingQty() <= 0, 404);

        return view('custodies.sell', compact('custodyItem'));
    }

    public function sell(Request $request, CustodyItem $custodyItem, SaleService $saleService): RedirectResponse
    {
        $this->authorize('sellFromCustody', Product::class);

        $data = $request->validate([
            'contract_no' => ['required', 'string', 'max:50'],
            'subscriber_name' => ['required', 'string', 'max:255'],
            'qty' => ['required', 'integer', 'gt:0'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'payment_type' => ['nullable', 'in:immediate,credit,installment'],
            'method' => ['nullable', 'in:cash,transfer,card,cash_card,cash_transfer'],
            'cash_amount' => ['nullable', 'numeric', 'min:0'],
            'is_new_installation' => ['nullable', 'boolean'],
            'down_payment' => ['nullable', 'numeric', 'min:0'],
            'installments' => ['nullable', 'array'],
            'installments.*.due_date' => ['nullable', 'date'],
            'installments.*.amount' => ['nullable', 'numeric', 'gt:0'],
        ]);

        $sale = $saleService->createFromCustody($custodyItem, $data, $request->user());

        return redirect()->route('sales.invoice', $sale->id)->with('status', 'تم تسجيل البيع من عهدة الفني بنجاح.');
    }
}
