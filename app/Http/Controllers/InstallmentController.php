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

        $installments = Installment::query()
            ->with('sale:id,invoice_no,customer,contract_no,status')
            ->whereHas('sale', fn ($q) => $q->where('status', 'completed'))
            ->whereIn('status', ['pending', 'partial'])
            ->orderBy('due_date')
            ->get();

        $creditSales = Sale::query()
            ->withSum('payments as paid_sum', 'amount')
            ->where('payment_type', 'credit')
            ->where('status', 'completed')
            ->get()
            ->filter(fn (Sale $sale) => ($sale->total - (int) ($sale->paid_sum ?? 0)) > 0);

        return view('installments.index', compact('installments', 'creditSales'));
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

        return redirect()->route('installments.index')->with('status', 'تم تسجيل سداد الدفعة الآجلة بنجاح.');
    }
}
