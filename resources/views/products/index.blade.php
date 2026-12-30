@extends('layouts.app')

@section('title', 'الأصناف والأسعار')

@section('content')
<h1 class="page-title">الأصناف والأسعار</h1>

@if(auth()->user()->can('manage', \App\Models\Product::class) && auth()->user()->can('viewCost', \App\Models\Product::class))
<div class="card">
    <h2 style="margin-top:0;font-size:18px">إضافة صنف جديد</h2>
    <form method="post" action="{{ route('products.store') }}">
        @csrf
        <div class="grid-2">
            <div class="field">
                <label for="name">اسم الصنف</label>
                <input id="name" name="name" type="text" class="input" value="{{ old('name') }}" required>
            </div>
            <div class="field">
                <label for="unit">الوحدة</label>
                <select id="unit" name="unit">
                    <option value="قطعة" {{ old('unit') === 'قطعة' ? 'selected' : '' }}>قطعة</option>
                    <option value="متر" {{ old('unit') === 'متر' ? 'selected' : '' }}>متر</option>
                </select>
            </div>
            <div class="field">
                <label for="price">سعر البيع (د.ل)</label>
                <input id="price" name="price" type="number" step="0.001" min="0" class="input" value="{{ old('price') }}" required>
            </div>
            <div class="field">
                <label for="cost">رأس المال / التكلفة (د.ل)</label>
                <input id="cost" name="cost" type="number" step="0.001" min="0" class="input" value="{{ old('cost') }}" required>
            </div>
            <div class="field">
                <label for="max_discount">سقف التخفيض للوحدة (د.ل)</label>
                <input id="max_discount" name="max_discount" type="number" step="0.001" min="0" class="input" value="{{ old('max_discount', '0') }}" required>
            </div>
            <div class="field">
                <label for="min_stock">حد التنبيه للنواقص</label>
                <input id="min_stock" name="min_stock" type="number" step="1" min="0" class="input" value="{{ old('min_stock', '0') }}" required>
            </div>
        </div>
        <button type="submit" class="btn btn-primary">حفظ الصنف</button>
    </form>
</div>
@endif

<div class="card">
    <h2 style="margin-top:0;font-size:18px">قائمة الأصناف</h2>
    @if($products->isEmpty())
        <p>لا توجد أصناف مسجلة بعد.</p>
    @else
        <table>
            <thead>
                <tr>
                    <th>الصنف</th>
                    <th>الوحدة</th>
                    <th>السعر</th>
                    @can('viewCost', \App\Models\Product::class)
                        <th>رأس المال</th>
                    @endcan
                    <th>سقف التخفيض</th>
                    <th>الرصيد الحالي</th>
                    <th>الحالة</th>
                    @can('manage', \App\Models\Product::class)
                        <th>تعديل</th>
                    @endcan
                </tr>
            </thead>
            <tbody>
                @foreach($products as $product)
                    @php
                        $balance = (int) ($product->stock_balance ?? 0);
                        $isLow = $product->min_stock > 0 && $balance <= $product->min_stock;
                    @endphp
                    <tr>
                        <td>{{ $product->name }}</td>
                        <td>{{ $product->unit }}</td>
                        <td><span class="num">{{ number_format($product->price / 1000, 3) }}</span></td>
                        @can('viewCost', \App\Models\Product::class)
                            <td><span class="num">{{ number_format($product->cost / 1000, 3) }}</span></td>
                        @endcan
                        <td><span class="num">{{ number_format($product->max_discount / 1000, 3) }}</span></td>
                        <td><span class="num">{{ $balance / 1000 }}</span></td>
                        <td>
                            @if($isLow)
                                <span class="badge badge-warning">نقص مخزون</span>
                            @else
                                <span class="badge badge-success">متوفر</span>
                            @endif
                        </td>
                        @can('manage', \App\Models\Product::class)
                            <td>
                                <details>
                                    <summary class="btn" style="padding:4px 10px;cursor:pointer;display:inline-block">تعديل</summary>
                                    <form method="post" action="{{ route('products.update', $product) }}" style="margin-top:8px;min-width:260px;padding:10px;border:1px solid var(--border);border-radius:8px;background:#fff">
                                        @csrf
                                        @method('PUT')
                                        <div class="field">
                                            <label>اسم الصنف</label>
                                            <input name="name" type="text" class="input" value="{{ $product->name }}" required>
                                        </div>
                                        <div class="field">
                                            <label>الوحدة</label>
                                            <select name="unit">
                                                <option value="قطعة" {{ $product->unit === 'قطعة' ? 'selected' : '' }}>قطعة</option>
                                                <option value="متر" {{ $product->unit === 'متر' ? 'selected' : '' }}>متر</option>
                                            </select>
                                        </div>
                                        <div class="field">
                                            <label>السعر (د.ل)</label>
                                            <input name="price" type="number" step="0.001" min="0" class="input" value="{{ number_format($product->price / 1000, 3, '.', '') }}" required>
                                        </div>
                                        @can('viewCost', \App\Models\Product::class)
                                            <div class="field">
                                                <label>التكلفة (د.ل)</label>
                                                <input name="cost" type="number" step="0.001" min="0" class="input" value="{{ number_format($product->cost / 1000, 3, '.', '') }}" required>
                                            </div>
                                        @endcan
                                        <div class="field">
                                            <label>سقف التخفيض (د.ل)</label>
                                            <input name="max_discount" type="number" step="0.001" min="0" class="input" value="{{ number_format($product->max_discount / 1000, 3, '.', '') }}" required>
                                        </div>
                                        <div class="field">
                                            <label>حد التنبيه</label>
                                            <input name="min_stock" type="number" step="1" min="0" class="input" value="{{ (int) ($product->min_stock / 1000) }}" required>
                                        </div>
                                        <button type="submit" class="btn btn-primary">حفظ التعديل</button>
                                    </form>
                                </details>
                            </td>
                        @endcan
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
@endsection
