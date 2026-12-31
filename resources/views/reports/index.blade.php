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
        <div style="display:flex;align-items:center;justify-content:space-between;gap:12px">
            <h2 style="margin-top:0;font-size:18px">ملخص المبيعات والتخفيضات</h2>
            <a class="btn" href="{{ route('reports.print', ['reportType' => 'sales', 'from' => $report['from'], 'to' => $report['to']]) }}">طباعة</a>
        </div>
        <p>للفترة من <span class="num">{{ $report['from'] }}</span> إلى <span class="num">{{ $report['to'] }}</span></p>
        <p>عدد الفواتير المكتملة: <strong class="num">{{ $report['sales_count'] }}</strong></p>
        <p>إجمالي المبيعات: <strong class="num">{{ number_format($report['sales_total'] / 1000, 3) }}</strong> د.ل</p>
        <p>إجمالي التخفيضات: <strong class="num">{{ number_format($report['discounts_total'] / 1000, 3) }}</strong> د.ل</p>
        @if($canViewCost)
            <p>التكلفة (رأس المال): <strong class="num">{{ number_format($report['cost_total'] / 1000, 3) }}</strong> د.ل</p>
            <p>صافي الربح التقديري: <strong class="num">{{ number_format($report['profit_total'] / 1000, 3) }}</strong> د.ل</p>
        @endif
        @if($report['sales']->isNotEmpty())
            <table>
                <thead>
                    <tr>
                        <th>الفاتورة</th>
                        <th>المشترك</th>
                        <th>عهدة الفني</th>
                        <th>الإجمالي</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($report['sales'] as $sale)
                        <tr>
                            <td><span class="num">#{{ $sale->invoice_no }}</span></td>
                            <td>{{ $sale->customer ?? '—' }}</td>
                            <td>{{ $sale->custody_item_id ? ($sale->technician_name ?? '—') : '—' }}</td>
                            <td><span class="num">{{ number_format($sale->total / 1000, 3) }}</span> د.ل</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="card">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:12px">
            <h2 style="margin-top:0;font-size:18px">حركة الصندوق (المدفوعات)</h2>
            <a class="btn" href="{{ route('reports.print', ['reportType' => 'cashbox', 'from' => $report['from'], 'to' => $report['to']]) }}">طباعة</a>
        </div>
        <p>للفترة من <span class="num">{{ $report['from'] }}</span> إلى <span class="num">{{ $report['to'] }}</span></p>
        <p>النقدي المقبوض: <strong class="num">{{ number_format($report['cash_received'] / 1000, 3) }}</strong> د.ل</p>
        <p>حوالة: <strong class="num">{{ number_format(($report['cashbox']['transfer'] ?? 0) / 1000, 3) }}</strong> د.ل</p>
        <p>بطاقة: <strong class="num">{{ number_format(($report['cashbox']['card'] ?? 0) / 1000, 3) }}</strong> د.ل</p>
        <p>المصروفات: <strong class="num">{{ number_format($report['expenses_total'] / 1000, 3) }}</strong> د.ل</p>
        <p>صافي النقدي للفترة: <strong class="num">{{ number_format($report['net_cash'] / 1000, 3) }}</strong> د.ل</p>
    </div>

    <div class="card">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:12px">
            <h2 style="margin-top:0;font-size:18px">الديون والأقساط ونقاط الشحن</h2>
            <a class="btn" href="{{ route('reports.print', ['reportType' => 'debts', 'from' => $report['from'], 'to' => $report['to']]) }}">طباعة</a>
        </div>
        <p>الحالة حتى وقت الطباعة.</p>
        <p>أقساط معلقة: <strong class="num">{{ number_format($report['pending_installments_total'] / 1000, 3) }}</strong> د.ل</p>
        <p>ديون آجلة: <strong class="num">{{ number_format($report['credit_debt_total'] / 1000, 3) }}</strong> د.ل</p>
        <p>مستحقات نقاط الشحن: <strong class="num">{{ number_format($report['recharge_pending_total'] / 1000, 3) }}</strong> د.ل</p>
    </div>

    <div class="card">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:12px">
            <h2 style="margin-top:0;font-size:18px">الصيانة والشكاوى</h2>
            <a class="btn" href="{{ route('reports.print', ['reportType' => 'maintenance', 'from' => $report['from'], 'to' => $report['to']]) }}">طباعة</a>
        </div>
        <p>الحالة حتى وقت الطباعة.</p>
        <p>شكاوى مفتوحة / محولة: <strong class="num">{{ $report['complaints_open'] }}</strong></p>
        <p>أوامر عمل مفتوحة: <strong class="num">{{ $report['work_orders_open'] }}</strong></p>
    </div>
</div>

<div class="card">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:12px">
        <h2 style="margin-top:0;font-size:18px">النواقص في المخزن</h2>
        <a class="btn" href="{{ route('reports.print', ['reportType' => 'shortages', 'from' => $report['from'], 'to' => $report['to']]) }}">طباعة</a>
    </div>
    <p>الحالة حتى وقت الطباعة.</p>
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

<div class="card">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:12px">
        <h2 style="margin-top:0;font-size:18px">المصروفات</h2>
        <a class="btn" href="{{ route('reports.print', ['reportType' => 'expenses', 'from' => $report['from'], 'to' => $report['to']]) }}">طباعة</a>
    </div>
    <p>للفترة من <span class="num">{{ $report['from'] }}</span> إلى <span class="num">{{ $report['to'] }}</span></p>
    <p>عدد المصروفات غير الملغاة: <strong class="num">{{ $report['expenses_count'] }}</strong></p>
    <p>إجمالي المصروفات: <strong class="num">{{ number_format($report['expenses_total'] / 1000, 3) }}</strong> د.ل</p>
</div>
@endsection
