@extends('layouts.app')

@section('title', 'جرد المخزن')

@section('content')
<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:14px">
    <h1 class="page-title" style="margin:0">جرد المخزن</h1>
    <a href="{{ route('stock.index') }}" class="btn">رجوع إلى المخزن</a>
</div>

@if(auth()->user()->hasPermission('stock.stocktake'))
<div class="card">
    <h2 style="margin-top:0;font-size:18px">إنشاء مسودة جرد جديدة</h2>
    <p style="font-size:13px;color:var(--muted);margin-top:0">
        أدخل العدد الفعلي (أرقام صحيحة فقط، والصفر مقبول) للأصناف المراد جردها فقط. الأصناف الفارغة لن تُسجل، وحفظ المسودة لا يغيّر المخزون.
    </p>
    <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;margin-bottom:12px">
        <div class="field" style="flex:1;min-width:180px;margin-bottom:0">
            <label for="st_filter_q">تصفية باسم الصنف</label>
            <input id="st_filter_q" type="text" class="input" placeholder="ابحث عن صنف لتسهيل الجرد...">
        </div>
        <div class="field" style="min-width:140px;margin-bottom:0">
            <label for="st_filter_unit">نوع الوحدة</label>
            <select id="st_filter_unit">
                <option value="">الكل</option>
                <option value="قطعة">قطعة</option>
                <option value="متر">متر</option>
            </select>
        </div>
        <button type="button" class="btn" id="st_filter_reset">إظهار الكل</button>
    </div>
    <form method="post" action="{{ route('stocktakes.store') }}">
        @csrf
        <div class="field">
            <label for="stocktake_notes">ملاحظات (اختياري)</label>
            <input id="stocktake_notes" name="notes" type="text" class="input" value="{{ old('notes') }}">
        </div>
        <table id="stocktake-products-table">
            <thead>
                <tr>
                    <th>الصنف</th>
                    <th>الرصيد الحالي بالنظام</th>
                    <th>العدد الفعلي</th>
                </tr>
            </thead>
            <tbody>
                @foreach($products as $product)
                    <tr data-name="{{ mb_strtolower($product->name) }}" data-unit="{{ $product->unit }}">
                        <td>{{ $product->name }} ({{ $product->unit }})</td>
                        <td><span class="num">{{ ($product->stock_balance ?? 0) / 1000 }}</span></td>
                        <td>
                            <input
                                type="number"
                                step="1"
                                min="0"
                                name="counts[{{ $product->id }}]"
                                class="input"
                                style="width:140px"
                                placeholder="غير مُدخل"
                                value="{{ old("counts.{$product->id}") }}"
                            >
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <div style="margin-top:14px">
            <button type="submit" class="btn btn-primary">حفظ مسودة الجرد</button>
        </div>
    </form>
</div>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const qInput = document.getElementById('st_filter_q');
    const unitSelect = document.getElementById('st_filter_unit');
    const resetBtn = document.getElementById('st_filter_reset');
    const table = document.getElementById('stocktake-products-table');
    if (!qInput || !unitSelect || !table) return;

    const applyFilter = () => {
        const q = qInput.value.trim().toLowerCase();
        const unit = unitSelect.value;
        table.querySelectorAll('tbody tr').forEach((row) => {
            const name = row.dataset.name || '';
            const rowUnit = row.dataset.unit || '';
            const matchQ = q === '' || name.includes(q);
            const matchUnit = unit === '' || rowUnit === unit;
            row.hidden = !(matchQ && matchUnit);
        });
    };

    qInput.addEventListener('input', applyFilter);
    unitSelect.addEventListener('change', applyFilter);
    resetBtn?.addEventListener('click', () => {
        qInput.value = '';
        unitSelect.value = '';
        applyFilter();
    });
});
</script>
@endif

<div class="card">
    <h2 style="margin-top:0;font-size:18px">سجل عمليات الجرد</h2>
    @if($stocktakes->isEmpty())
        <p>لا توجد عمليات جرد مسجلة بعد.</p>
    @else
        @php
            $statusLabels = ['draft' => 'مسودة', 'applied' => 'معتمد', 'cancelled' => 'ملغى'];
        @endphp
        @foreach($stocktakes as $st)
            <div style="border:1px solid var(--border);border-radius:8px;padding:12px;margin-bottom:14px">
                <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:8px">
                    <div>
                        <strong>جرد <span class="num">#{{ $st->id }}</span></strong>
                        — بواسطة: {{ $st->user?->name ?? '—' }}
                        — <span class="num">{{ $st->created_at?->format('Y-m-d H:i') }}</span>
                        @if($st->status === 'applied')
                            <span class="badge badge-success" style="margin-right:6px">معتمد</span>
                        @elseif($st->status === 'cancelled')
                            <span class="badge badge-danger" style="margin-right:6px">ملغى</span>
                        @else
                            <span class="badge badge-warning" style="margin-right:6px">مسودة</span>
                        @endif
                    </div>
                    @if($st->status === 'draft')
                        <div style="display:flex;gap:8px">
                            @if(auth()->user()->hasPermission('stock.adjust'))
                                <form method="post" action="{{ route('stocktakes.apply', $st) }}" onsubmit="return confirm('تأكيد اعتماد الفروقات وتحديث رصيد المخزن؟')">
                                    @csrf
                                    <button type="submit" class="btn btn-primary" style="padding:4px 12px">اعتماد الفرق</button>
                                </form>
                            @endif
                            <form method="post" action="{{ route('stocktakes.cancel', $st) }}" onsubmit="return confirm('تأكيد إلغاء مسودة الجرد؟')">
                                @csrf
                                <button type="submit" class="btn" style="padding:4px 12px">إلغاء المسودة</button>
                            </form>
                        </div>
                    @endif
                </div>
                @if($st->notes)
                    <div style="font-size:13px;color:var(--muted);margin-bottom:8px">ملاحظات: {{ $st->notes }}</div>
                @endif
                <table>
                    <thead>
                        <tr>
                            <th>الصنف</th>
                            <th>رصيد النظام وقت الحفظ</th>
                            <th>العدد الفعلي</th>
                            <th>الفرق</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($st->items as $item)
                            <tr>
                                <td>{{ $item->product?->name }}</td>
                                <td><span class="num">{{ $item->system_qty / 1000 }}</span> {{ $item->product?->unit }}</td>
                                <td><span class="num">{{ $item->actual_qty / 1000 }}</span> {{ $item->product?->unit }}</td>
                                <td><strong class="num">{{ $item->diff_qty / 1000 }}</strong> {{ $item->product?->unit }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endforeach
        <div style="margin-top:12px">{{ $stocktakes->links() }}</div>
    @endif
</div>
@endsection
