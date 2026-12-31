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
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CustodyController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewCustodies', Product::class);

        $tab = $request->query('tab') === 'history' ? 'history' : 'active';
        $selectedTechnicianName = $this->normalizeTechnicianName((string) $request->query('technician', ''));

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

        $custodies = $custodiesQuery->get();
        $technicianGroups = $custodies
            ->groupBy(fn (Custody $custody): string => $this->normalizeTechnicianName($custody->technician_name))
            ->map(function ($technicianCustodies, string $technicianName): array {
                $items = $technicianCustodies->flatMap->items;

                return [
                    'technician_name' => $technicianName,
                    'custodies' => $technicianCustodies->sortByDesc('delivered_at')->values(),
                    'receipt_count' => $technicianCustodies->count(),
                    'last_delivered_at' => $technicianCustodies->max('delivered_at'),
                    'items' => $items
                        ->groupBy('product_id')
                        ->map(function ($productItems): array {
                            $firstItem = $productItems->first();

                            return [
                                'name' => $firstItem->product?->name,
                                'unit' => $firstItem->product?->unit,
                                'qty' => (int) $productItems->sum('qty'),
                                'returned_qty' => (int) $productItems->sum('returned_qty'),
                                'consumed_qty' => (int) $productItems->sum('consumed_qty'),
                                'sold_qty' => (int) $productItems->sum('sold_qty'),
                                'remaining_qty' => (int) $productItems->sum(fn (CustodyItem $item): int => $item->remainingQty()),
                            ];
                        })
                        ->sortBy('name')
                        ->values(),
                ];
            })
            ->sortByDesc(fn (array $group): int => $group['last_delivered_at']?->timestamp ?? 0)
            ->values();

        $page = LengthAwarePaginator::resolveCurrentPage();
        $perPage = 20;
        $technicians = new LengthAwarePaginator(
            $technicianGroups->forPage($page, $perPage)->values(),
            $technicianGroups->count(),
            $perPage,
            $page,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ],
        );

        $selectedTechnician = $selectedTechnicianName !== ''
            ? $technicianGroups->firstWhere('technician_name', $selectedTechnicianName)
            : null;

        $technicianNames = Custody::query()
            ->pluck('technician_name')
            ->map(fn (string $name): string => $this->normalizeTechnicianName($name))
            ->filter()
            ->unique()
            ->sort()
            ->values();

        return view('custodies.index', compact('products', 'technicians', 'technicianNames', 'selectedTechnician', 'tab'));
    }

    public function store(StoreCustodyRequest $request, StockService $stockService): RedirectResponse
    {
        $data = $request->validated();
        $items = [];
        $validationErrors = [];
        $seenProductIds = [];

        foreach ($data['items'] as $index => $row) {
            $productId = $row['product_id'] ?? null;
            $quantity = $row['qty'] ?? null;

            if ($productId === null || $productId === '' || $quantity === null || $quantity === '') {
                $validationErrors["items.{$index}"] = 'يجب تحديد الصنف والكمية في كل صف.';

                continue;
            }

            if (isset($seenProductIds[(int) $productId])) {
                $validationErrors['items'] = 'الصنف مكرر؛ ادمج الكمية في صف واحد قبل التسليم.';

                continue;
            }

            $seenProductIds[(int) $productId] = true;

            $items[] = [
                'product_id' => (int) $productId,
                'qty' => (int) round($quantity * 1000),
            ];
        }

        if ($validationErrors !== []) {
            throw ValidationException::withMessages($validationErrors);
        }

        if ($items === []) {
            throw ValidationException::withMessages(['items' => 'أضف صنفاً وكمية واحدة على الأقل.']);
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

        $custodyItem->load('custody');
        $technicianName = $this->normalizeTechnicianName($custodyItem->custody?->technician_name ?? '');
        $hasOpenCustody = Custody::query()
            ->with('items')
            ->get()
            ->contains(function (Custody $custody) use ($technicianName): bool {
                return $this->normalizeTechnicianName($custody->technician_name) === $technicianName
                    && $custody->items->contains(fn (CustodyItem $item): bool => $item->remainingQty() > 0);
            });

        $redirect = $hasOpenCustody
            ? redirect()->route('custodies.index', ['tab' => 'active', 'technician' => $technicianName])
            : redirect()->route('custodies.index');

        return $redirect->with('status', 'تم إرجاع الكمية من العهدة إلى المخزن.');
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

    private function normalizeTechnicianName(string $name): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }
}
