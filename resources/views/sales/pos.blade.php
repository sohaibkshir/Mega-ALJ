@extends('layouts.app')

@section('title', 'نقطة البيع')

@section('content')
<h1 class="page-title">نقطة البيع (POS)</h1>

@if(session('msg'))
    <div class="alert alert-warning" role="status"><strong>بانتظار الموافقة:</strong> {{ session('msg') }}</div>
@endif

<div class="card">
    <form method="get" action="/" style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap" id="customer-search-form">
        <div class="field autocomplete-wrap" style="flex:1;min-width:220px;margin-bottom:0">
            <label for="contract_search">رقم العقد أو الهاتف أو الاسم (مطابقة تامة)</label>
            <input id="contract_search" name="contract" type="text" class="input" value="{{ $contract }}" autocomplete="off">
            <div id="customer-suggestions" class="autocomplete-list" role="listbox" hidden></div>
        </div>
        <button type="submit" class="btn">بحث في المنظومة</button>
    </form>

    @if($contract !== '')
        <div style="margin-top:12px">
            @if($name)
                <div class="alert alert-success">
                    <strong>المشترك:</strong> {{ $name }}
                    @if($matchedCustomer?->contract_no)
                        | العقد: <span class="num">{{ $matchedCustomer->contract_no }}</span>
                    @endif
                    @if($matchedCustomer?->phone)
                        | الهاتف: <span class="num">{{ $matchedCustomer->phone }}</span>
                    @endif
                </div>
            @else
                <div class="alert alert-warning"><strong>تنبيه:</strong> لم يُعثر على مشترك مطابق.</div>
            @endif
        </div>
    @endif
</div>

@can('create', \App\Models\Sale::class)
<div class="card">
    <form method="post" action="{{ route('sales.store') }}" id="pos-form">
        @csrf
        <input type="hidden" name="contract_no" id="pos_contract_no" value="{{ $matchedCustomer ? '' : ($name ? $contract : '') }}">

        <div class="grid-2" style="margin-bottom:14px">
            <div class="field">
                <label for="customer_id">عميل مسجل (اختياري)</label>
                <select id="customer_id" name="customer_id">
                    <option value="">بيع نقدي / غير محدد</option>
                    @foreach($customers as $c)
                        <option value="{{ $c->id }}" {{ old('customer_id', $matchedCustomer?->id) == $c->id ? 'selected' : '' }}>
                            {{ $c->name }} {{ $c->contract_no ? "({$c->contract_no})" : '' }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="field" id="payment-method-wrap">
                <label for="method">طريقة الدفع</label>
                <select id="method" name="method">
                    <option value="cash" {{ old('method', 'cash') === 'cash' ? 'selected' : '' }}>نقدي</option>
                    <option value="transfer" {{ old('method') === 'transfer' ? 'selected' : '' }}>حوالة</option>
                    <option value="card" {{ old('method') === 'card' ? 'selected' : '' }}>بطاقة</option>
                    <option value="cash_card" {{ old('method') === 'cash_card' ? 'selected' : '' }}>نقدي + بطاقة</option>
                    <option value="cash_transfer" {{ old('method') === 'cash_transfer' ? 'selected' : '' }}>نقدي + حوالة</option>
                </select>
            </div>
            <div class="field" id="cash-amount-wrap" hidden>
                <label for="cash_amount">المبلغ النقدي (د.ل)</label>
                <input id="cash_amount" name="cash_amount" type="number" step="0.001" min="0" class="input" value="{{ old('cash_amount', '') }}">
                <div style="font-size:13px;margin-top:4px;color:var(--muted)" id="second-method-hint"></div>
            </div>
        </div>

        @if(auth()->user()->hasPermission('sales.credit'))
        <div class="grid-2" style="margin-bottom:14px">
            <div class="field">
                <label for="payment_type">نوع البيع</label>
                <select id="payment_type" name="payment_type">
                    <option value="immediate" {{ old('payment_type', 'immediate') === 'immediate' ? 'selected' : '' }}>فوري</option>
                    <option value="credit" {{ old('payment_type') === 'credit' ? 'selected' : '' }}>آجل (بموافقة المدير)</option>
                    <option value="installment" {{ old('payment_type') === 'installment' ? 'selected' : '' }}>تقسيط (تركيب جديد فقط)</option>
                </select>
            </div>
            <div class="field">
                <label for="down_payment">الدفعة المقدمة للتقسيط (د.ل)</label>
                <input id="down_payment" name="down_payment" type="number" step="0.001" min="0" class="input" value="{{ old('down_payment', '0') }}">
                <label style="display:flex;align-items:center;gap:8px;font-weight:400;margin-top:8px">
                    <input type="checkbox" name="is_new_installation" value="1" {{ old('is_new_installation') ? 'checked' : '' }}>
                    تركيب جديد (مطلوب للتقسيط)
                </label>
            </div>
        </div>
        <div style="margin-bottom:14px">
            <strong>جدول الأقساط (عند اختيار التقسيط):</strong>
            @for($j = 0; $j < 3; $j++)
                <div class="grid-2" style="margin-top:6px">
                    <input type="date" name="installments[{{ $j }}][due_date]" class="input" value="{{ old("installments.$j.due_date") }}">
                    <input type="number" step="0.001" min="0" name="installments[{{ $j }}][amount]" class="input" placeholder="قيمة القسط (د.ل)" value="{{ old("installments.$j.amount") }}">
                </div>
            @endfor
        </div>
        @endif

        <table>
            <thead>
                <tr>
                    <th>الصنف</th>
                    <th>الكمية</th>
                    @if(auth()->user()->hasPermission('sales.discount'))
                        <th>تخفيض للوحدة (د.ل)</th>
                    @endif
                    <th>الإجمالي الفرعي</th>
                </tr>
            </thead>
            <tbody>
                @for($i = 0; $i < 4; $i++)
                    <tr class="pos-row">
                        <td>
                            <select name="items[{{ $i }}][id]" class="pos-product">
                                <option value="" data-price="0">اختر صنفاً</option>
                                @foreach($products as $p)
                                    <option value="{{ $p->id }}" data-price="{{ $p->price }}">
                                        {{ $p->name }} — {{ number_format($p->price / 1000, 3) }} د.ل (متوفر: {{ ($p->stock_balance ?? 0) / 1000 }})
                                    </option>
                                @endforeach
                            </select>
                        </td>
                        <td>
                            <input type="number" step="1" min="1" name="items[{{ $i }}][qty]" class="input pos-qty" value="{{ old("items.$i.qty") }}">
                        </td>
                        @if(auth()->user()->hasPermission('sales.discount'))
                            <td>
                                <input type="number" step="0.001" min="0" name="items[{{ $i }}][discount]" class="input pos-discount" value="{{ old("items.$i.discount", '0') }}">
                            </td>
                        @endif
                        <td><span class="num pos-line-total">0.000</span> د.ل</td>
                    </tr>
                @endfor
            </tbody>
        </table>

        <div style="display:flex;justify-content:space-between;align-items:center;margin-top:16px;flex-wrap:wrap;gap:12px">
            <div style="font-size:22px;font-weight:700">
                الإجمالي: <span id="pos-grand-total" class="num">0.000</span> د.ل
            </div>
            <button type="submit" class="btn btn-primary">حفظ وإصدار الفاتورة</button>
        </div>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('pos-form');
    if (!form) return;

    const methodSelect = document.getElementById('method');
    const methodWrap = document.getElementById('payment-method-wrap');
    const cashWrap = document.getElementById('cash-amount-wrap');
    const cashInput = document.getElementById('cash_amount');
    const secondHint = document.getElementById('second-method-hint');
    const paymentTypeSelect = document.getElementById('payment_type');
    const downPaymentInput = document.getElementById('down_payment');

    const updatePaymentUi = (grand) => {
        const paymentType = paymentTypeSelect ? paymentTypeSelect.value : 'immediate';
        const isCredit = paymentType === 'credit';
        const method = methodSelect ? methodSelect.value : 'cash';
        const isMixed = !isCredit && (method === 'cash_card' || method === 'cash_transfer');

        if (methodWrap) methodWrap.hidden = isCredit;
        if (methodSelect) methodSelect.disabled = isCredit;
        if (cashWrap) cashWrap.hidden = !isMixed;
        if (cashInput) cashInput.disabled = !isMixed;

        if (isMixed && secondHint) {
            const payable = paymentType === 'installment'
                ? Math.round((parseFloat(downPaymentInput?.value || '0') || 0) * 1000)
                : grand;
            const cash = Math.round((parseFloat(cashInput?.value || '0') || 0) * 1000);
            const rest = payable - cash;
            const label = method === 'cash_card' ? 'البطاقة' : 'الحوالة';
            secondHint.textContent = `الباقي على ${label}: ${(rest / 1000).toFixed(3)} د.ل`;
        }
    };

    const recalc = () => {
        let grand = 0;
        form.querySelectorAll('.pos-row').forEach((row) => {
            const select = row.querySelector('.pos-product');
            const price = parseInt(select?.selectedOptions[0]?.dataset.price || '0', 10);
            const qty = Math.round((parseFloat(row.querySelector('.pos-qty')?.value || '0') || 0) * 1000);
            const discInput = row.querySelector('.pos-discount');
            const disc = discInput ? Math.round((parseFloat(discInput.value || '0') || 0) * 1000) : 0;
            const line = qty > 0 && price > 0 ? Math.trunc(((price - disc) * qty) / 1000) : 0;
            grand += Math.max(0, line);
            const out = row.querySelector('.pos-line-total');
            if (out) out.textContent = (Math.max(0, line) / 1000).toFixed(3);
        });
        const totalEl = document.getElementById('pos-grand-total');
        if (totalEl) totalEl.textContent = (grand / 1000).toFixed(3);
        updatePaymentUi(grand);
    };

    form.addEventListener('input', recalc);
    form.addEventListener('change', recalc);
    recalc();
});
</script>
@endcan

<script>
document.addEventListener('DOMContentLoaded', () => {
    const input = document.getElementById('contract_search');
    const list = document.getElementById('customer-suggestions');
    const customerSelect = document.getElementById('customer_id');
    const hiddenContract = document.getElementById('pos_contract_no');
    if (!input || !list) return;

    let timer = null;
    const hideList = () => {
        list.hidden = true;
        list.innerHTML = '';
    };

    const pickCustomer = (item) => {
        input.value = item.contract_no || item.phone || item.name;
        if (customerSelect) customerSelect.value = String(item.id);
        if (hiddenContract) hiddenContract.value = '';
        hideList();
    };

    input.addEventListener('input', () => {
        clearTimeout(timer);
        const q = input.value.trim();
        if (q.length < 1) {
            hideList();
            return;
        }

        timer = setTimeout(async () => {
            try {
                const res = await fetch(`{{ route('customers.suggest') }}?q=${encodeURIComponent(q)}`, {
                    headers: { 'Accept': 'application/json' },
                });
                if (!res.ok) return hideList();
                const items = await res.json();
                if (!Array.isArray(items) || items.length === 0) {
                    hideList();
                    return;
                }

                list.innerHTML = '';
                items.forEach((item) => {
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'autocomplete-item';
                    btn.setAttribute('role', 'option');
                    const meta = [item.contract_no, item.phone].filter(Boolean).join(' · ');
                    btn.textContent = meta ? `${item.name} — ${meta}` : item.name;
                    btn.addEventListener('mousedown', (e) => {
                        e.preventDefault();
                        pickCustomer(item);
                    });
                    list.appendChild(btn);
                });
                list.hidden = false;
            } catch {
                hideList();
            }
        }, 200);
    });

    input.addEventListener('blur', () => setTimeout(hideList, 150));
    input.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') hideList();
    });
});
</script>

@if(auth()->user()->hasPermission('sales.approve') && $pending->isNotEmpty())
<div class="card">
    <h2 style="margin-top:0;font-size:18px">طلبات بانتظار الموافقة</h2>
    @foreach($pending as $s)
        <form method="post" action="{{ route('sales.approve', $s->id) }}" style="display:flex;justify-content:space-between;align-items:center;padding:8px 0;border-bottom:1px solid var(--border)">
            @csrf
            <span>
                طلب <span class="num">#{{ $s->id }}</span> ({{ $s->user?->name ?? '—' }}) —
                <strong class="num">{{ number_format($s->total / 1000, 3) }}</strong> د.ل
            </span>
            <button type="submit" class="btn btn-primary">موافقة</button>
        </form>
    @endforeach
</div>
@endif
@endsection
