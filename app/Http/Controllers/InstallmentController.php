<?php

namespace App\Http\Controllers;

use App\Models\Installment;
use App\Models\Sale;
use App\Services\InstallmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InstallmentController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->hasPermission('installments.manage'), 403);

        $installmentSales = Sale::query()
            ->with(['installments' => fn ($q) => $q->orderBy('due_date')])
            ->where('payment_type', 'installment')
            ->where('status', 'completed')
            ->get()
            ->filter(fn (Sale $sale) => $sale->installments->sum(fn (Installment $i) => $i->remainingAmount()) > 0);

        $installmentGroups = $installmentSales
            ->groupBy(fn (Sale $sale) => $this->subscriberKey($sale))
            ->map(function ($sales, string $key) {
                $first = $sales->first();
                $remaining = (int) $sales->sum(
                    fn (Sale $sale) => $sale->installments->sum(fn (Installment $i) => $i->remainingAmount())
                );
                $overdueCount = (int) $sales->sum(
                    fn (Sale $sale) => $sale->installments->filter(
                        fn (Installment $i) => $i->remainingAmount() > 0 && $i->due_date?->isBefore(today())
                    )->count()
                );

                return [
                    'key' => $key,
                    'customer' => $first->customer ?? '—',
                    'contract_no' => $first->contract_no,
                    'technicians' => $sales
                        ->pluck('technician_name')
                        ->filter()
                        ->unique()
                        ->implode('، '),
                    'invoices_count' => $sales->count(),
                    'remaining' => $remaining,
                    'overdue_count' => $overdueCount,
                ];
            })
            ->sortBy('customer')
            ->values();

        $creditSales = Sale::query()
            ->withSum('payments as paid_sum', 'amount')
            ->where('payment_type', 'credit')
            ->where('status', 'completed')
            ->get()
            ->filter(fn (Sale $sale) => ($sale->total - (int) ($sale->paid_sum ?? 0)) > 0);

        $creditGroups = $creditSales
            ->groupBy(fn (Sale $sale) => $this->subscriberKey($sale))
            ->map(function ($sales, string $key) {
                $first = $sales->first();
                $remaining = (int) $sales->sum(fn (Sale $sale) => max(0, $sale->total - (int) ($sale->paid_sum ?? 0)));

                return [
                    'key' => $key,
                    'customer' => $first->customer ?? '—',
                    'contract_no' => $first->contract_no,
                    'technicians' => $sales
                        ->pluck('technician_name')
                        ->filter()
                        ->unique()
                        ->implode('، '),
                    'invoices_count' => $sales->count(),
                    'remaining' => $remaining,
                ];
            })
            ->sortBy('customer')
            ->values();

        return view('installments.index', compact('installmentGroups', 'creditGroups'));
    }

    public function show(Request $request): View
    {
        abort_unless($request->user()->hasPermission('installments.manage'), 403);

        $validated = $request->validate([
            'type' => ['required', 'in:installment,credit'],
            'key' => ['required', 'string', 'max:120'],
        ]);

        $type = $validated['type'];
        $key = $validated['key'];

        $query = Sale::query()
            ->where('payment_type', $type)
            ->where('status', 'completed');

        if (str_starts_with($key, 'contract:')) {
            $query->where('contract_no', substr($key, 9));
        } elseif (str_starts_with($key, 'customer:')) {
            $query->whereNull('contract_no')->where('customer_id', (int) substr($key, 9));
        } elseif (str_starts_with($key, 'sale:')) {
            $query->where('id', (int) substr($key, 5));
        } else {
            abort(404);
        }

        if ($type === 'installment') {
            $sales = $query
                ->with(['installments' => fn ($q) => $q->orderBy('due_date')])
                ->latest('id')
                ->get();
        } else {
            $sales = $query
                ->withSum('payments as paid_sum', 'amount')
                ->latest('id')
                ->get();
        }

        abort_if($sales->isEmpty(), 404);

        $subscriber = $sales->first();

        return view('installments.show', compact('type', 'key', 'subscriber', 'sales'));
    }

    public function payInstallment(
        Request $request,
        Installment $installment,
        InstallmentService $installmentService,
    ): RedirectResponse {
        abort_unless($request->user()->hasPermission('installments.manage'), 403);

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'method' => ['required', 'in:cash,transfer,card'],
        ]);

        $installmentService->payInstallment(
            installment: $installment,
            amount: (int) round($validated['amount'] * 1000),
            method: $validated['method'],
            actor: $request->user(),
        );

        $sale = $installment->sale()->first();
        if ($sale) {
            return redirect()
                ->route('installments.show', ['type' => 'installment', 'key' => $this->subscriberKey($sale)])
                ->with('status', 'تم تسجيل سداد القسط بنجاح.');
        }

        return redirect()->route('installments.index')->with('status', 'تم تسجيل سداد القسط بنجاح.');
    }

    public function payCredit(
        Request $request,
        Sale $sale,
        InstallmentService $installmentService,
    ): RedirectResponse {
        abort_unless($request->user()->hasPermission('installments.manage'), 403);

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'method' => ['required', 'in:cash,transfer,card'],
        ]);

        $installmentService->payCreditSale(
            sale: $sale,
            amount: (int) round($validated['amount'] * 1000),
            method: $validated['method'],
            actor: $request->user(),
        );

        return redirect()
            ->route('installments.show', ['type' => 'credit', 'key' => $this->subscriberKey($sale)])
            ->with('status', 'تم تسجيل سداد الدفعة الآجلة بنجاح.');
    }

    private function subscriberKey(Sale $sale): string
    {
        if (! empty($sale->contract_no)) {
            return 'contract:'.$sale->contract_no;
        }

        if (! empty($sale->customer_id)) {
            return 'customer:'.$sale->customer_id;
        }

        return 'sale:'.$sale->id;
    }
}
