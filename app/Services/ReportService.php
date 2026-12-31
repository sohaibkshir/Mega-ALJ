<?php

namespace App\Services;

use App\Models\Complaint;
use App\Models\Expense;
use App\Models\Installment;
use App\Models\Payment;
use App\Models\Product;
use App\Models\RechargePayment;
use App\Models\RechargeStatement;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\WorkOrder;
use Illuminate\Support\Carbon;

class ReportService
{
    public function summary(string $fromDate, string $toDate, bool $canViewCost): array
    {
        $from = Carbon::parse($fromDate)->startOfDay();
        $to = Carbon::parse($toDate)->endOfDay();

        $salesQuery = Sale::query()
            ->where('status', 'completed')
            ->whereBetween('created_at', [$from, $to]);

        $salesCount = (clone $salesQuery)->count();
        $salesTotal = (int) (clone $salesQuery)->sum('total');
        $sales = (clone $salesQuery)
            ->latest('id')
            ->get();

        $discountsTotal = (int) SaleItem::query()
            ->whereHas('sale', fn ($q) => $q->where('status', 'completed')->whereBetween('created_at', [$from, $to]))
            ->selectRaw('COALESCE(SUM((discount * qty) / 1000), 0) as total_disc')
            ->value('total_disc');

        $costTotal = null;
        $profitTotal = null;
        if ($canViewCost) {
            $costTotal = (int) SaleItem::query()
                ->whereHas('sale', fn ($q) => $q->where('status', 'completed')->whereBetween('created_at', [$from, $to]))
                ->selectRaw('COALESCE(SUM((cost * qty) / 1000), 0) as total_cost')
                ->value('total_cost');
            $profitTotal = $salesTotal - $costTotal;
        }

        $saleCashbox = Payment::query()
            ->whereBetween('paid_at', [$from, $to])
            ->selectRaw('method, COALESCE(SUM(amount), 0) as total_amount')
            ->groupBy('method')
            ->pluck('total_amount', 'method')
            ->all();

        $rechargeCashbox = RechargePayment::query()
            ->whereBetween('paid_at', [$from, $to])
            ->selectRaw('method, COALESCE(SUM(amount), 0) as total_amount')
            ->groupBy('method')
            ->pluck('total_amount', 'method')
            ->all();

        $cashbox = [
            'cash' => (int) ($saleCashbox['cash'] ?? 0) + (int) ($rechargeCashbox['cash'] ?? 0),
            'transfer' => (int) ($saleCashbox['transfer'] ?? 0) + (int) ($rechargeCashbox['transfer'] ?? 0),
            'card' => (int) ($saleCashbox['card'] ?? 0) + (int) ($rechargeCashbox['card'] ?? 0),
        ];

        $cashReceived = $cashbox['cash'];
        $expensesQuery = Expense::query()
            ->whereBetween('expense_date', [$from, $to]);
        $expenses = (clone $expensesQuery)
            ->with(['user:id,name', 'cancelledBy:id,name'])
            ->orderByDesc('expense_date')
            ->latest('id')
            ->get();
        $expensesTotal = (int) (clone $expensesQuery)
            ->whereNull('cancelled_at')
            ->sum('amount');
        $expensesCount = (int) (clone $expensesQuery)
            ->whereNull('cancelled_at')
            ->count();

        $lowStock = Product::query()
            ->withSum('stockMovements as stock_balance', 'qty')
            ->where('is_active', true)
            ->get()
            ->filter(fn (Product $p) => $p->min_stock > 0 && ((int) ($p->stock_balance ?? 0)) <= $p->min_stock)
            ->values();

        $pendingInstallmentsTotal = (int) Installment::query()
            ->whereHas('sale', fn ($q) => $q->where('status', 'completed'))
            ->whereIn('status', ['pending', 'partial'])
            ->selectRaw('COALESCE(SUM(amount - paid_amount), 0) as remaining')
            ->value('remaining');

        $creditDebtTotal = (int) Sale::query()
            ->withSum('payments as paid_sum', 'amount')
            ->where('payment_type', 'credit')
            ->where('status', 'completed')
            ->get()
            ->sum(fn (Sale $s) => max(0, $s->total - (int) ($s->paid_sum ?? 0)));

        $rechargePendingTotal = (int) RechargeStatement::query()
            ->whereIn('status', ['pending', 'partial'])
            ->selectRaw('COALESCE(SUM(net_amount - paid_amount), 0) as remaining')
            ->value('remaining');

        $complaintsOpen = Complaint::query()->whereIn('status', ['open', 'escalated'])->count();
        $workOrdersOpen = WorkOrder::query()->where('status', 'open')->count();

        return [
            'from' => $fromDate,
            'to' => $toDate,
            'sales_count' => $salesCount,
            'sales_total' => $salesTotal,
            'sales' => $sales,
            'discounts_total' => $discountsTotal,
            'cost_total' => $costTotal,
            'profit_total' => $profitTotal,
            'cashbox' => $cashbox,
            'cash_received' => $cashReceived,
            'expenses' => $expenses,
            'expenses_total' => $expensesTotal,
            'expenses_count' => $expensesCount,
            'net_cash' => $cashReceived - $expensesTotal,
            'low_stock' => $lowStock,
            'pending_installments_total' => $pendingInstallmentsTotal,
            'credit_debt_total' => $creditDebtTotal,
            'recharge_pending_total' => $rechargePendingTotal,
            'complaints_open' => $complaintsOpen,
            'work_orders_open' => $workOrdersOpen,
        ];
    }
}
