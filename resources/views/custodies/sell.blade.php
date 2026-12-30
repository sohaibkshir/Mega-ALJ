@extends('layouts.app')

@section('title', 'بيع من عهدة الفني')

@section('content')
<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:14px">
    <h1 class="page-title" style="margin:0">بيع من عهدة الفني</h1>
    <a href="{{ route('custodies.index') }}" class="btn">رجوع إلى العهد</a>
</div>

<div class="card">
    <p style="margin-top:0">
        الفني: <strong>{{ $custodyItem->custody?->technician_name }}</strong>
        | الصنف: <strong>{{ $custodyItem->product?->name }}</strong>
        | السعر: <strong class="num">{{ number_format($custodyItem->product->price / 1000, 3) }}</strong> د.ل
        | المتبقي في العهدة: <strong class="num">{{ $custodyItem->remainingQty() / 1000 }}</strong> {{ $custodyItem->product?->unit }}
    </p>

    <form method="post" action="{{ route('custodies.sell', $custodyItem) }}" id="custody-sell-form">
        @csrf
        <div class="grid-2">
            <div class="field">
                <label for="contract_no">رقم العقد (إجباري)</label>
                <input id="contract_no" name="contract_no" type="text" class="input" value="{{ old('contract_no') }}" required>
            </div>
            <div class="field">
                <label for="qty">الكمية (عدد صحيح)</label>
                <input id="qty" name="qty" type="number" step="1" min="1" max="{{ (int) floor($custodyItem->remainingQty() / 1000) }}" class="input" value="{{ old('qty', 1) }}" required>
            </div>
            @if(auth()->user()->hasPermission('sales.discount') || auth()->user()->hasPermission('sales.discount_override'))
                <div class="field">
                    <label for="discount">تخفيض للوحدة (د.ل)</label>
                    <input id="discount" name="discount" type="number" step="0.001" min="0" class="input" value="{{ old('discount', '0') }}">
                </div>
            @endif
            @if(auth()->user()->hasPermission('sales.credit'))
                <div class="field">
                    <label for="payment_type">نوع البيع</label>
                    <select id="payment_type" name="payment_type">
                        <option value="immediate" {{ old('payment_type', 'immediate') === 'immediate' ? 'selected' : '' }}>فوري</option>
                        <option value="credit" {{ old('payment_type') === 'credit' ? 'selected' : '' }}>آجل</option>
                        <option value="installment" {{ old('payment_type') === 'installment' ? 'selected' : '' }}>تقسيط (تركيب جديد فقط)</option>
                    </select>
                </div>
            @else
                <input type="hidden" name="payment_type" id="payment_type" value="immediate">
            @endif
            <div class="field" id="cs-method-wrap">
                <label for="method">طريقة الدفع</label>
                <select id="method" name="method">
                    <option value="cash" {{ old('method', 'cash') === 'cash' ? 'selected' : '' }}>نقدي</option>
                    <option value="transfer" {{ old('method') === 'transfer' ? 'selected' : '' }}>حوالة</option>
                    <option value="card" {{ old('method') === 'card' ? 'selected' : '' }}>بطاقة</option>
                    <option value="cash_card" {{ old('method') === 'cash_card' ? 'selected' : '' }}>نقدي + بطاقة</option>
                    <option value="cash_transfer" {{ old('method') === 'cash_transfer' ? 'selected' : '' }}>نقدي + حوالة</option>
                </select>
            </div>
            <div class="field" id="cs-cash-wrap" hidden>
                <label for="cash_amount">المبلغ النقدي (د.ل)</label>
                <input id="cash_amount" name="cash_amount" type="number" step="0.001" min="0" class="input" value="{{ old('cash_amount', '') }}">
            </div>
        </div>

        @if(auth()->user()->hasPermission('sales.credit'))
            <div id="cs-installment-wrap" hidden style="margin-top:12px">
                <div class="grid-2">
                    <div class="field">
                        <label for="down_payment">الدفعة المقدمة (د.ل)</label>
                        <input id="down_payment" name="down_payment" type="number" step="0.001" min="0" class="input" value="{{ old('down_payment', '0') }}">
                    </div>
                    <div class="field" style="display:flex;align-items:center;gap:8px;padding-top:26px">
                        <input type="checkbox" name="is_new_installation" value="1" id="is_new_installation" {{ old('is_new_installation') ? 'checked' : '' }}>
                        <label for="is_new_installation" style="margin:0;font-weight:400">تركيب جديد (مطلوب للتقسيط)</label>
                    </div>
                </div>
                <strong>جدول الأقساط:</strong>
                @for($j = 0; $j < 3; $j++)
                    <div class="grid-2" style="margin-top:6px">
                        <input type="date" name="installments[{{ $j }}][due_date]" class="input" value="{{ old("installments.$j.due_date") }}">
                        <input type="number" step="0.001" min="0" name="installments[{{ $j }}][amount]" class="input" placeholder="قيمة القسط (د.ل)" value="{{ old("installments.$j.amount") }}">
                    </div>
                @endfor
            </div>
        @endif

        <div style="margin-top:16px">
            <button type="submit" class="btn btn-primary">تأكيد البيع وإصدار الفاتورة</button>
        </div>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('custody-sell-form');
    const typeEl = document.getElementById('payment_type');
    const methodWrap = document.getElementById('cs-method-wrap');
    const methodEl = document.getElementById('method');
    const cashWrap = document.getElementById('cs-cash-wrap');
    const cashEl = document.getElementById('cash_amount');
    const instWrap = document.getElementById('cs-installment-wrap');
    if (!form) return;

    const sync = () => {
        const type = typeEl?.value || 'immediate';
        const isCredit = type === 'credit';
        const isInst = type === 'installment';
        const method = methodEl?.value || 'cash';
        const isMixed = !isCredit && (method === 'cash_card' || method === 'cash_transfer');

        if (methodWrap) methodWrap.hidden = isCredit;
        if (methodEl) methodEl.disabled = isCredit;
        if (cashWrap) cashWrap.hidden = !isMixed;
        if (cashEl) cashEl.disabled = !isMixed;
        if (instWrap) instWrap.hidden = !isInst;
    };

    form.addEventListener('change', sync);
    sync();
});
</script>
@endsection
