@extends('layouts.app')

@section('title', 'المخزن والحركات')

@section('content')
<h1 class="page-title">المخزن والحركات</h1>

<div class="grid-2">
    @can('manageStock', \App\Models\Product::class)
    <div class="card">
        <h2 style="margin-top:0;font-size:18px">توريد بضاعة للمخزن</h2>
        <form method="post" action="{{ route('stock.purchase') }}">
            @csrf
            <div class="field">
                <label for="purchase_product">الصنف</label>
                <select id="purchase_product" name="product_id" required>
                    <option value="">اختر الصنف</option>
                    @foreach($products as $product)
                        <option value="{{ $product->id }}">{{ $product->name }} ({{ $product->unit }})</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="purchase_qty">الكمية الموردة</label>
                <input id="purchase_qty" name="qty" type="number" step="0.001" min="0.001" class="input" required>
            </div>
            <div class="field">
                <label for="purchase_notes">ملاحظة / رقم فاتورة المورد</label>
                <input id="purchase_notes" name="notes" type="text" class="input">
            </div>
            <button type="submit" class="btn btn-primary">تسجيل التوريد</button>
        </form>
    </div>
    @endcan

    @can('adjustStock', \App\Models\Product::class)
    <div class="card">
        <h2 style="margin-top:0;font-size:18px">تسوية المخزن (جرد)</h2>
        <form method="post" action="{{ route('stock.adjust') }}" onsubmit="return confirm('تأكيد تسجيل تسوية المخزن؟')">
            @csrf
            <div class="field">
                <label for="adjust_product">الصنف</label>
                <select id="adjust_product" name="product_id" required>
                    <option value="">اختر الصنف</option>
                    @foreach($products as $product)
                        <option value="{{ $product->id }}">{{ $product->name }} (الرصيد: {{ ($product->stock_balance ?? 0) / 1000 }})</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="adjust_qty">الفرق (+ زيادة / - عجز)</label>
                <input id="adjust_qty" name="qty" type="number" step="0.001" class="input" required>
            </div>
            <div class="field">
                <label for="adjust_reason">سبب التسوية (إلزامي)</label>
                <input id="adjust_reason" name="reason" type="text" class="input" required>
            </div>
            <button type="submit" class="btn btn-primary">حفظ التسوية</button>
        </form>
    </div>
    @endcan
</div>

<div class="card">
    <h2 style="margin-top:0;font-size:18px">سجل حركات المخزن</h2>
    @if($movements->isEmpty())
        <p>لا توجد حركات مسجلة بعد.</p>
    @else
        <table>
            <thead>
                <tr>
                    <th>التاريخ</th>
                    <th>الصنف</th>
                    <th>النوع</th>
                    <th>الكمية</th>
                    <th>بواسطة</th>
                    <th>ملاحظات</th>
                </tr>
            </thead>
            <tbody>
                @php
                    $typeLabels = [
                        'purchase' => 'توريد',
                        'sale' => 'بيع',
                        'adjustment' => 'تسوية',
                        'custody_out' => 'تسليم عهدة',
                        'custody_return' => 'إرجاع عهدة',
                    ];
                @endphp
                @foreach($movements as $movement)
                    <tr>
                        <td><span class="num">{{ $movement->created_at?->format('Y-m-d H:i') }}</span></td>
                        <td>{{ $movement->product?->name }}</td>
                        <td>{{ $typeLabels[$movement->type] ?? $movement->type }}</td>
                        <td><span class="num">{{ $movement->qty / 1000 }}</span> {{ $movement->product?->unit }}</td>
                        <td>{{ $movement->user?->name ?? '—' }}</td>
                        <td>{{ $movement->notes ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <div style="margin-top:14px">
            {{ $movements->links() }}
        </div>
    @endif
</div>
@endsection
