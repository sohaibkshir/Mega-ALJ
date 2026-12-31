@extends('layouts.app')

@section('title', 'عهدة الفنيين')

@section('content')
<h1 class="page-title">عهدة الفنيين</h1>

@can('manageCustody', \App\Models\Product::class)
<div class="card">
    <h2 style="margin-top:0;font-size:18px">تسليم عهدة جديدة لفني</h2>
    <form method="post" action="{{ route('custodies.store') }}">
        @csrf
        <div class="grid-2">
            <div class="field">
                <label for="technician_name">اسم الفني</label>
                <input id="technician_name" name="technician_name" type="text" class="input" value="{{ old('technician_name') }}" required>
            </div>
            <div class="field">
                <label for="notes">ملاحظات</label>
                <input id="notes" name="notes" type="text" class="input" value="{{ old('notes') }}">
            </div>
        </div>

        @for($i = 0; $i < 3; $i++)
            <div class="grid-2">
                <div class="field">
                    <label for="item_product_{{ $i }}">صنف {{ $i + 1 }}</label>
                    <select id="item_product_{{ $i }}" name="items[{{ $i }}][product_id]">
                        <option value="">اختر صنفاً</option>
                        @foreach($products as $product)
                            <option value="{{ $product->id }}">{{ $product->name }} (المتوفر: {{ ($product->stock_balance ?? 0) / 1000 }} {{ $product->unit }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="item_qty_{{ $i }}">الكمية</label>
                    <input id="item_qty_{{ $i }}" name="items[{{ $i }}][qty]" type="number" step="1" min="1" class="input">
                </div>
            </div>
        @endfor

        <button type="submit" class="btn btn-primary">تسليم العهدة وطباعة الإيصال</button>
    </form>
</div>
@endcan

<div class="card">
    <div style="display:flex;gap:8px;margin-bottom:14px;flex-wrap:wrap">
        <a href="{{ route('custodies.index', ['tab' => 'active']) }}" class="btn {{ $tab === 'active' ? 'btn-primary' : '' }}">العهد الحالية</a>
        <a href="{{ route('custodies.index', ['tab' => 'history']) }}" class="btn {{ $tab === 'history' ? 'btn-primary' : '' }}">السجل (المنتهية)</a>
    </div>

    <h2 style="margin-top:0;font-size:18px">{{ $tab === 'active' ? 'العهد الحالية (بنود متبقية فقط)' : 'سجل العهد المنتهية' }}</h2>
    @if($custodies->isEmpty())
        <p>{{ $tab === 'active' ? 'لا توجد عهد بها بنود متبقية حالياً.' : 'لا توجد عهد منتهية بعد.' }}</p>
    @else
        <table>
            <thead>
                <tr>
                    <th>رقم الإيصال</th>
                    <th>الفني</th>
                    <th>تاريخ التسليم</th>
                    <th>المسلِّم</th>
                    <th>{{ $tab === 'active' ? 'البنود المتبقية' : 'الأصناف' }}</th>
                    <th>إجراءات</th>
                </tr>
            </thead>
            <tbody>
                @foreach($custodies as $custody)
                    @php
                        $visibleItems = $tab === 'active'
                            ? $custody->items->filter(fn ($i) => $i->remainingQty() > 0)
                            : $custody->items;
                    @endphp
                    <tr>
                        <td><span class="num">#{{ $custody->id }}</span></td>
                        <td>{{ $custody->technician_name }}</td>
                        <td><span class="num">{{ $custody->delivered_at?->format('Y-m-d H:i') }}</span></td>
                        <td>{{ $custody->deliveredBy?->name }}</td>
                        <td>
                            @foreach($visibleItems as $item)
                                <div style="margin-bottom:8px;padding-bottom:6px;border-bottom:1px dashed var(--border)">
                                    <strong>{{ $item->product?->name }}</strong> ({{ $item->product?->unit }})<br>
                                    <span style="font-size:13px">
                                        مسلّم: <span class="num">{{ $item->qty / 1000 }}</span>
                                        | مرجع: <span class="num">{{ $item->returned_qty / 1000 }}</span>
                                        | مستهلك: <span class="num">{{ $item->consumed_qty / 1000 }}</span>
                                        | مباع: <span class="num">{{ $item->sold_qty / 1000 }}</span>
                                        | متبقي: <strong class="num">{{ $item->remainingQty() / 1000 }}</strong>
                                    </span>
                                    @if($tab === 'active' && $item->remainingQty() > 0)
                                        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-top:6px">
                                            @can('manageCustody', \App\Models\Product::class)
                                                <form method="post" action="{{ route('custodies.return-item', $item) }}" style="display:inline-flex;gap:4px" onsubmit="return confirm('تأكيد إرجاع الكمية للمخزن؟')">
                                                    @csrf
                                                    <input type="number" step="1" min="1" max="{{ (int) floor($item->remainingQty() / 1000) }}" name="qty" class="input" style="width:80px;padding:4px 6px" required>
                                                    <button type="submit" class="btn" style="padding:4px 8px">إرجاع عهدة</button>
                                                </form>
                                            @endcan
                                            @can('sellFromCustody', \App\Models\Product::class)
                                                <a class="btn btn-primary" style="padding:4px 10px" href="{{ route('custodies.sell-form', $item) }}">بيع عهدة</a>
                                            @endcan
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </td>
                        <td>
                            <a class="btn" href="{{ route('custodies.receipt', $custody) }}">إيصال A5</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <div style="margin-top:14px">
            {{ $custodies->links() }}
        </div>
    @endif
</div>
@endsection
