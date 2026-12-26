@extends('layouts.app')

@section('title', 'عهدة الفنيين')

@section('content')
<h1 class="page-title">عهدة الفنيين</h1>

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
                    <input id="item_qty_{{ $i }}" name="items[{{ $i }}][qty]" type="number" step="0.001" min="0.001" class="input">
                </div>
            </div>
        @endfor

        <button type="submit" class="btn btn-primary">تسليم العهدة وطباعة الإيصال</button>
    </form>
</div>

<div class="card">
    <h2 style="margin-top:0;font-size:18px">سجل العهد</h2>
    @if($custodies->isEmpty())
        <p>لا توجد عهد مسجلة بعد.</p>
    @else
        <table>
            <thead>
                <tr>
                    <th>رقم الإيصال</th>
                    <th>الفني</th>
                    <th>تاريخ التسليم</th>
                    <th>المسلِّم</th>
                    <th>الأصناف والمتبقي</th>
                    <th>إجراءات</th>
                </tr>
            </thead>
            <tbody>
                @foreach($custodies as $custody)
                    <tr>
                        <td><span class="num">#{{ $custody->id }}</span></td>
                        <td>{{ $custody->technician_name }}</td>
                        <td><span class="num">{{ $custody->delivered_at?->format('Y-m-d H:i') }}</span></td>
                        <td>{{ $custody->deliveredBy?->name }}</td>
                        <td>
                            @foreach($custody->items as $item)
                                <div style="margin-bottom:6px">
                                    {{ $item->product?->name }}:
                                    مسلّم <span class="num">{{ $item->qty / 1000 }}</span>
                                    | متبقي <span class="num">{{ $item->remainingQty() / 1000 }}</span> {{ $item->product?->unit }}
                                    @if($item->remainingQty() > 0)
                                        <form method="post" action="{{ route('custodies.return-item', $item) }}" style="display:inline-flex;gap:4px;margin-right:6px" onsubmit="return confirm('تأكيد إرجاع الكمية للمخزن؟')">
                                            @csrf
                                            <input type="number" step="0.001" min="0.001" max="{{ $item->remainingQty() / 1000 }}" name="qty" class="input" style="width:90px;padding:4px 6px" required>
                                            <button type="submit" class="btn" style="padding:4px 8px">إرجاع</button>
                                        </form>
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
