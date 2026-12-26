@extends('layouts.app')

@section('title', 'التقارير')

@section('content')
<h1 class="page-title">التقارير</h1>

<div class="card">
    <form method="get" action="{{ route('reports.index') }}" class="grid-2">
        <div class="field">
            <label for="from">من تاريخ</label>
            <input id="from" name="from" type="date" class="input" value="{{ $report['from'] }}">
        </div>
        <div class="field">
            <label for="to">إلى تاريخ</label>
            <input id="to" name="to" type="date" class="input" value="{{ $report['to'] }}">
        </div>
        <div>
            <button type="submit" class="btn btn-primary">عرض التقرير</button>
        </div>
    </form>
</div>

<div class="grid-2">
    <div class="card">
        <h2 style="margin-top:0;font-size:18px">ملخص المبيعات والتخفيضات</h2>
        <p>عدد الفواتير المكتملة: <strong class="num">{{ $report['sales_count'] }}</strong></p>
        <p>إجمالي المبيعات: <strong class="num">{{ number_format($report['sales_total'] / 1000, 3) }}</strong> د.ل</p>
        <p>إجمالي التخفيضات: <strong class="num">{{ number_format($report['discounts_total'] / 1000, 3) }}</strong> د.ل</p>
        @if($canViewCost)
            <p>التكلفة (رأس المال): <strong class="num">{{ number_format($report['cost_total'] / 1000, 3) }}</strong> د.ل</p>
            <p>صافي الربح التقديري: <strong class="num">{{ number_format($report['profit_total'] / 1000, 3) }}</strong> د.ل</p>
        @endif
    </div>

    <div class="card">
        <h2 style="margin-top:0;font-size:18px">حركة الصندوق (المدفوعات)</h2>
        <p>نقدي: <strong class="num">{{ number_format(($report['cashbox']['cash'] ?? 0) / 1000, 3) }}</strong> د.ل</p>
        <p>حوالة: <strong class="num">{{ number_format(($report['cashbox']['transfer'] ?? 0) / 1000, 3) }}</strong> د.ل</p>
        <p>بطاقة: <strong class="num">{{ number_format(($report['cashbox']['card'] ?? 0) / 1000, 3) }}</strong> د.ل</p>
    </div>

    <div class="card">
        <h2 style="margin-top:0;font-size:18px">الديون والأقساط ونقاط الشحن</h2>
        <p>أقساط معلقة: <strong class="num">{{ number_format($report['pending_installments_total'] / 1000, 3) }}</strong> د.ل</p>
        <p>ديون آجلة: <strong class="num">{{ number_format($report['credit_debt_total'] / 1000, 3) }}</strong> د.ل</p>
        <p>مستحقات نقاط الشحن: <strong class="num">{{ number_format($report['recharge_pending_total'] / 1000, 3) }}</strong> د.ل</p>
    </div>

    <div class="card">
        <h2 style="margin-top:0;font-size:18px">الصيانة والشكاوى</h2>
        <p>شكاوى مفتوحة / محولة: <strong class="num">{{ $report['complaints_open'] }}</strong></p>
        <p>أوامر عمل مفتوحة: <strong class="num">{{ $report['work_orders_open'] }}</strong></p>
    </div>
</div>

<div class="card">
    <h2 style="margin-top:0;font-size:18px">النواقص في المخزن</h2>
    @if($report['low_stock']->isEmpty())
        <p>لا توجد نواقص حالياً.</p>
    @else
        <table>
            <thead>
                <tr>
                    <th>الصنف</th>
                    <th>الرصيد الحالي</th>
                    <th>حد التنبيه</th>
                </tr>
            </thead>
            <tbody>
                @foreach($report['low_stock'] as $item)
                    <tr>
                        <td>{{ $item->name }}</td>
                        <td><span class="num">{{ ($item->stock_balance ?? 0) / 1000 }}</span> {{ $item->unit }}</td>
                        <td><span class="num">{{ $item->min_stock / 1000 }}</span> {{ $item->unit }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
@endsection
