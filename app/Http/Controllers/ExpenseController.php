<?php

namespace App\Http\Controllers;

use App\Http\Requests\CancelExpenseRequest;
use App\Http\Requests\StoreExpenseRequest;
use App\Models\Expense;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ExpenseController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->hasPermission('expenses.view'), 403);

        $expenses = Expense::query()
            ->with(['user:id,name', 'cancelledBy:id,name'])
            ->orderByDesc('expense_date')
            ->latest('id')
            ->paginate(25);

        $canCancelExpenses = $request->user()->hasPermission('expenses.cancel');
        $canCreateExpenses = $request->user()->hasPermission('expenses.create');

        return view('expenses.index', compact('expenses', 'canCancelExpenses', 'canCreateExpenses'));
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->hasPermission('expenses.create'), 403);

        return view('expenses.create');
    }

    public function store(StoreExpenseRequest $request, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($data, $request, $auditLogger): void {
            $expense = Expense::query()->create([
                'amount' => (int) round((float) $data['amount'] * 1000),
                'reason' => $data['reason'],
                'user_id' => $request->user()->id,
                'expense_date' => $data['expense_date'],
            ]);

            $auditLogger->log(
                action: 'expense.created',
                auditable: $expense,
                newValues: [
                    'amount' => $expense->amount,
                    'reason' => $expense->reason,
                    'expense_date' => $expense->expense_date->toDateString(),
                ],
            );
        });

        $destination = $request->user()->hasPermission('expenses.view')
            ? 'expenses.index'
            : 'expenses.create';

        return redirect()->route($destination)->with('status', 'تم تسجيل المصروف.');
    }

    public function cancel(
        CancelExpenseRequest $request,
        Expense $expense,
        AuditLogger $auditLogger,
    ): RedirectResponse {
        $data = $request->validated();

        DB::transaction(function () use ($expense, $data, $request, $auditLogger): void {
            $lockedExpense = Expense::query()->lockForUpdate()->findOrFail($expense->id);
            abort_if($lockedExpense->cancelled_at !== null, 409);

            $lockedExpense->update([
                'cancelled_by' => $request->user()->id,
                'cancelled_at' => now(),
                'cancel_reason' => $data['cancel_reason'],
            ]);

            $auditLogger->log(
                action: 'expense.cancelled',
                auditable: $lockedExpense,
                oldValues: ['cancelled_at' => null],
                newValues: [
                    'cancelled_by' => $lockedExpense->cancelled_by,
                    'cancelled_at' => $lockedExpense->cancelled_at?->toDateTimeString(),
                ],
                reason: $lockedExpense->cancel_reason,
            );
        });

        return redirect()->route('expenses.index')->with('status', 'تم إلغاء المصروف وتسجيل السبب.');
    }
}
