@extends('layouts.app')

@section('title', 'المخزن والحركات')

@section('content')
<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:14px">
    <h1 class="page-title" style="margin:0">المخزن والحركات</h1>
    @if(auth()->user()->hasPermission('stock.stocktake') || auth()->user()->hasPermission('stock.adjust'))
        <a href="{{ route('stocktakes.index') }}" class="btn btn-primary">جرد</a>
    @endif
</div>

<div class="card">
    <h2 style="margin-top:0;font-size:18px">تصفية المخزن</h2>
    <form method="get" action="{{ route('stock.index') }}" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end">
        <div class="field" style="flex:1;min-width:180px;margin-bottom:0">
            <label for="filter_q">بحث باسم الصنف</label>
            <input id="filter_q" name="q" type="text" class="input" value="{{ $search }}" placeholder="مثال: راوتر، كابل...">
        </div>
        <div class="field" style="min-width:180px;margin-bottom:0">
            <label for="filter_product">اختيار صنف معين</label>
            <select id="filter_product" name="product_id">
                <option value="">كل الأصناف</option>
                @foreach($allProducts as $p)
                    <option value="{{ $p->id }}" {{ $selectedProductId === $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="field" style="min-width:130px;margin-bottom:0">
            <label for="filter_unit">الوحدة</label>
            <select id="filter_unit" name="unit">
                <option value="">الكل</option>
                <option value="قطعة" {{ $unit === 'قطعة' ? 'selected' : '' }}>قطعة</option>
                <option value="متر" {{ $unit === 'متر' ? 'selected' : '' }}>متر</option>
            </select>
        </div>
        <div class="field" style="min-width:140px;margin-bottom:0">
            <label for="filter_status">الحالة</label>
            <select id="filter_status" name="status">
                <option value="">الكل</option>
                <option value="low" {{ $status === 'low' ? 'selected' : '' }}>نقص مخزون</option>
                <option value="available" {{ $status === 'available' ? 'selected' : '' }}>متوفر</option>
            </select>
        </div>
        <div style="display:flex;gap:8px">
            <button type="submit" class="btn btn-primary">تصفية</button>
            <a href="{{ route('stock.index') }}" class="btn">إعادة تعيين</a>
        </div>
    </form>
</div>

<div class="card">
    <h2 style="margin-top:0;font-size:18px">أرصدة الأصناف (<span class="num">{{ $products->count() }}</span>)</h2>
    @if($products->isEmpty())
        <p>لا توجد أصناف مطابقة للتصفية.</p>
    @else
        <table>
            <thead>
                <tr>
                    <th>الصنف</th>
                    <th>الوحدة</th>
                    <th>الرصيد المتبقي</th>
                    <th>حد التنبيه</th>
                    <th>الحالة</th>
                    <th>حركة الصنف</th>
                </tr>
            </thead>
            <tbody>
                @foreach($products as $product)
                    @php
                        $balance = (int) ($product->stock_balance ?? 0);
                        $isLow = $product->min_stock > 0 && $balance <= $product->min_stock;
                    @endphp
                    <tr style="{{ $selectedProduct && $selectedProduct->id === $product->id ? 'background:#eef2ff' : '' }}">
                        <td>{{ $product->name }}</td>
                        <td>{{ $product->unit }}</td>
                        <td><strong class="num">{{ $balance / 1000 }}</strong> {{ $product->unit }}</td>
                        <td><span class="num">{{ $product->min_stock / 1000 }}</span> {{ $product->unit }}</td>
                        <td>
                            @if($isLow)
                                <span class="badge badge-warning">نقص مخزون</span>
                            @else
                                <span class="badge badge-success">متوفر</span>
                            @endif
                        </td>
                        <td>
                            <a class="btn" style="padding:4px 10px" href="{{ route('stock.index', ['product_id' => $product->id]) }}">عرض الحركة</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>

<div class="card">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:12px">
        <h2 style="margin:0;font-size:18px">
            @if($selectedProduct)
                سجل حركات: {{ $selectedProduct->name }} (الرصيد: <span class="num">{{ ($selectedProduct->stock_balance ?? 0) / 1000 }}</span> {{ $selectedProduct->unit }})
            @else
                سجل حركات المخزن (الكل)
            @endif
        </h2>
        @if($selectedProduct)
            <a class="btn" style="padding:4px 10px" href="{{ route('stock.index') }}">إظهار كل الأصناف</a>
        @endif
    </div>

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
                        'sale_cancel' => 'إلغاء بيع',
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

@if(auth()->user()->can('manageStock', \App\Models\Product::class) || auth()->user()->can('adjustStock', \App\Models\Product::class))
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
                    @foreach($allProducts as $product)
                        <option value="{{ $product->id }}">{{ $product->name }} ({{ $product->unit }})</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="purchase_qty">الكمية الموردة</label>
                <input id="purchase_qty" name="qty" type="number" step="1" min="1" class="input" required>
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
        <h2 style="margin-top:0;font-size:18px">تسوية المخزن (يدوي)</h2>
        <form method="post" action="{{ route('stock.adjust') }}" onsubmit="return confirm('تأكيد تسجيل تسوية المخزن؟')">
            @csrf
            <div class="field">
                <label for="adjust_product">الصنف</label>
                <select id="adjust_product" name="product_id" required>
                    <option value="">اختر الصنف</option>
                    @foreach($allProducts as $product)
                        <option value="{{ $product->id }}">{{ $product->name }} (الرصيد: {{ ($product->stock_balance ?? 0) / 1000 }})</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="adjust_qty">الفرق (+ زيادة / - عجز)</label>
                <input id="adjust_qty" name="qty" type="number" step="1" class="input" required>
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
@endif
@endsection
