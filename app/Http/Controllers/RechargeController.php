<?php

namespace App\Http\Controllers;

use App\Models\RechargePoint;
use App\Models\RechargeStatement;
use App\Services\AuditLogger;
use App\Services\RechargeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RechargeController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->hasPermission('recharge.manage'), 403);

        $points = RechargePoint::query()->orderBy('name')->get();
        $statements = RechargeStatement::query()
            ->with('rechargePoint:id,name')
            ->latest('id')
            ->paginate(20);

        return view('recharge.index', compact('points', 'statements'));
    }

    public function storePoint(Request $request, AuditLogger $auditLogger): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('recharge.manage'), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:50'],
            'commission_type' => ['required', 'in:percent,fixed'],
            'commission_value' => ['required', 'numeric', 'min:0'],
        ]);

        $multiplier = $data['commission_type'] === 'percent' ? 100 : 1000;

        $point = RechargePoint::create([
            'name' => $data['name'],
            'username' => $data['username'] ?? null,
            'phone' => $data['phone'] ?? null,
            'commission_type' => $data['commission_type'],
            'commission_value' => (int) round($data['commission_value'] * $multiplier),
        ]);

        $auditLogger->log('recharge.point_created', auditable: $point, newValues: ['name' => $point->name]);

        return redirect()->route('recharge.index')->with('status', "تمت إضافة نقطة الشحن {$point->name}.");
    }

    public function storeStatement(Request $request, RechargeService $rechargeService): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('recharge.manage'), 403);

        $data = $request->validate([
            'recharge_point_id' => ['required', 'exists:recharge_points,id'],
            'month' => [
                'required',
                'regex:/^\d{4}-\d{2}$/',
                Rule::unique('recharge_statements')->where(fn ($q) => $q->where('recharge_point_id', $request->input('recharge_point_id'))),
            ],
            'gross_amount' => ['required', 'numeric', 'gt:0'],
        ]);

        $point = RechargePoint::query()->findOrFail($data['recharge_point_id']);

        $rechargeService->createStatement(
            point: $point,
            month: $data['month'],
            grossAmount: (int) round($data['gross_amount'] * 1000),
            actor: $request->user(),
        );

        return redirect()->route('recharge.index')->with('status', 'تم إنشاء كشف نقطة الشحن.');
    }

    public function payStatement(
        Request $request,
        RechargeStatement $statement,
        RechargeService $rechargeService,
    ): RedirectResponse {
        abort_unless($request->user()->hasPermission('recharge.manage'), 403);

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'method' => ['required', 'in:cash,transfer,card'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $rechargeService->recordPayment(
            statement: $statement,
            amount: (int) round($data['amount'] * 1000),
            method: $data['method'],
            actor: $request->user(),
            notes: $data['notes'] ?? null,
        );

        if ($request->user()->hasPermission('sales.list')) {
            return redirect()->route('sales.index')->with('status', 'تم تسجيل سداد نقطة الشحن وإضافته للمقبوضات.');
        }

        return redirect()->route('recharge.index')->with('status', 'تم تسجيل سداد نقطة الشحن.');
    }
}
