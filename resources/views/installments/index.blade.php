@extends('layouts.app')

@section('title', 'الأقساط والديون')

@section('content')
<h1 class="page-title">الأقساط والديون</h1>

<div class="card">
    <h2 style="margin-top:0;font-size:18px">الأقساط المستحقة</h2>
    @if($installments->isEmpty())
        <p>لا توجد أقساط معلقة حالياً.</p>
    @else
        <table>
            <thead>
                <tr>
                    <th>الفاتورة</th>
                    <th>العميل</th>
                    <th>تاريخ الاستحقاق</th>
                    <th>المتبقي</th>
                    <th>تسجيل السداد</th>
                </tr>
            </thead>
            <tbody>
                @foreach($installments as $inst)
                    <tr>
                        <td><span class="num">#{{ $inst->sale?->invoice_no }}</span></td>
                        <td>{{ $inst->sale?->customer }} {{ $inst->sale?->contract_no }}</td>
                        <td><span class="num">{{ $inst->due_date?->format('Y-m-d') }}</span></td>
                        <td><strong class="num">{{ number_format($inst->remainingAmount() / 1000, 3) }}</strong> د.ل</td>
                        <td>
                            <form method="post" action="{{ route('installments.pay', $inst) }}" style="display:flex;gap:6px;flex-wrap:wrap">
                                @csrf
                                <input name="amount" type="number" step="0.001" min="0.001" max="{{ $inst->remainingAmount() / 1000 }}" class="input" style="width:120px" value="{{ number_format($inst->remainingAmount() / 1000, 3, '.', '') }}" required>
                                <select name="method" style="width:110px">
                                    <option value="cash">نقدي</option>
                                    <option value="transfer">حوالة</option>
                                    <option value="card">بطاقة</option>
                                </select>
                                <button type="submit" class="btn btn-primary">سداد</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>

<div class="card">
    <h2 style="margin-top:0;font-size:18px">فواتير البيع الآجل غير المسددة</h2>
    @if($creditSales->isEmpty())
        <p>لا توجد ديون آجلة معلقة حالياً.</p>
    @else
        <table>
            <thead>
                <tr>
                    <th>الفاتورة</th>
                    <th>العميل</th>
                    <th>إجمالي الفاتورة</th>
                    <th>المتبقي</th>
                    <th>تسجيل السداد</th>
                </tr>
            </thead>
            <tbody>
                @foreach($creditSales as $sale)
                    @php
                        $remaining = $sale->total - (int) ($sale->paid_sum ?? 0);
                    @endphp
                    <tr>
                        <td><span class="num">#{{ $sale->invoice_no }}</span></td>
                        <td>{{ $sale->customer }} {{ $sale->contract_no }}</td>
                        <td><span class="num">{{ number_format($sale->total / 1000, 3) }}</span> د.ل</td>
                        <td><strong class="num">{{ number_format($remaining / 1000, 3) }}</strong> د.ل</td>
                        <td>
                            <form method="post" action="{{ route('credits.pay', $sale) }}" style="display:flex;gap:6px;flex-wrap:wrap">
                                @csrf
                                <input name="amount" type="number" step="0.001" min="0.001" max="{{ $remaining / 1000 }}" class="input" style="width:120px" value="{{ number_format($remaining / 1000, 3, '.', '') }}" required>
                                <select name="method" style="width:110px">
                                    <option value="cash">نقدي</option>
                                    <option value="transfer">حوالة</option>
                                    <option value="card">بطاقة</option>
                                </select>
                                <button type="submit" class="btn btn-primary">سداد</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
@endsection
