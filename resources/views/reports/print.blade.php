<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $reportTitle }}</title>
    <style>
        body { font-family: Tahoma, Arial, sans-serif; color: #172033; margin: 24px; }
        h1 { margin-bottom: 8px; }
        .meta { border-bottom: 1px solid #999; padding-bottom: 12px; margin-bottom: 20px; }
        .num { font-variant-numeric: tabular-nums; direction: ltr; display: inline-block; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th, td { border: 1px solid #777; padding: 7px; text-align: right; }
        .actions { margin: 18px 0; }
        @media print { .no-print { display: none !important; } body { margin: 0; } }
    </style>
</head>
<body>
    <div class="actions no-print">
        <button type="button" onclick="window.print()">طباعة</button>
        <a href="{{ route('reports.index', ['from' => $report['from'], 'to' => $report['to']]) }}">رجوع للتقارير</a>
    </div>

    <h1>{{ $reportTitle }}</h1>
    <div class="meta">
        @if(in_array($reportType, ['sales', 'cashbox', 'expenses'], true))
            <div>للفترة من <span class="num">{{ $report['from'] }}</span> إلى <span class="num">{{ $report['to'] }}</span></div>
        @else
            <div>الحالة حتى وقت الطباعة</div>
        @endif
        <div>وقت الطباعة: <span class="num">{{ $printedAt->format('Y-m-d H:i') }}</span></div>
        <div>الموظف: {{ $employeeName }}</div>
    </div>

    @if($reportType === 'sales')
        <p>عدد الفواتير المكتملة: <strong class="num">{{ $report['sales_count'] }}</strong></p>
        <p>إجمالي المبيعات: <strong class="num">{{ number_format($report['sales_total'] / 1000, 3) }}</strong> د.ل</p>
        <p>إجمالي التخفيضات: <strong class="num">{{ number_format($report['discounts_total'] / 1000, 3) }}</strong> د.ل</p>
        @if($canViewCost)
            <p>التكلفة: <strong class="num">{{ number_format($report['cost_total'] / 1000, 3) }}</strong> د.ل</p>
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
    @elseif($reportType === 'cashbox')
        <p>النقدي المقبوض: <strong class="num">{{ number_format($report['cash_received'] / 1000, 3) }}</strong> د.ل</p>
        <p>الحوالات: <strong class="num">{{ number_format(($report['cashbox']['transfer'] ?? 0) / 1000, 3) }}</strong> د.ل</p>
        <p>البطاقات: <strong class="num">{{ number_format(($report['cashbox']['card'] ?? 0) / 1000, 3) }}</strong> د.ل</p>
        <p>المصروفات غير الملغاة: <strong class="num">{{ number_format($report['expenses_total'] / 1000, 3) }}</strong> د.ل</p>
        <p>صافي النقدي للفترة: <strong class="num">{{ number_format($report['net_cash'] / 1000, 3) }}</strong> د.ل</p>
    @elseif($reportType === 'debts')
        <p>الأقساط المتبقية: <strong class="num">{{ number_format($report['pending_installments_total'] / 1000, 3) }}</strong> د.ل</p>
        <p>الديون الآجلة: <strong class="num">{{ number_format($report['credit_debt_total'] / 1000, 3) }}</strong> د.ل</p>
        <p>مستحقات نقاط الشحن: <strong class="num">{{ number_format($report['recharge_pending_total'] / 1000, 3) }}</strong> د.ل</p>
    @elseif($reportType === 'maintenance')
        <p>الشكاوى المفتوحة أو المحولة: <strong class="num">{{ $report['complaints_open'] }}</strong></p>
        <p>أوامر العمل المفتوحة: <strong class="num">{{ $report['work_orders_open'] }}</strong></p>
    @elseif($reportType === 'shortages')
        @if($report['low_stock']->isEmpty())
            <p>لا توجد نواقص حالية.</p>
        @else
            <table>
                <thead><tr><th>الصنف</th><th>الرصيد الحالي</th><th>حد التنبيه</th></tr></thead>
                <tbody>
                    @foreach($report['low_stock'] as $item)
                        <tr>
                            <td>{{ $item->name }}</td>
                            <td><span class="num">{{ $item->stock_balance / 1000 }}</span> {{ $item->unit }}</td>
                            <td><span class="num">{{ $item->min_stock / 1000 }}</span> {{ $item->unit }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @elseif($reportType === 'expenses')
        <p>إجمالي المصروفات غير الملغاة: <strong class="num">{{ number_format($report['expenses_total'] / 1000, 3) }}</strong> د.ل</p>
        @if($report['expenses']->isEmpty())
            <p>لا توجد مصروفات في الفترة.</p>
        @else
            <table>
                <thead><tr><th>التاريخ</th><th>السبب</th><th>المبلغ</th><th>الموظف</th><th>الحالة</th><th>سبب الإلغاء</th></tr></thead>
                <tbody>
                    @foreach($report['expenses'] as $expense)
                        <tr>
                            <td><span class="num">{{ $expense->expense_date->format('Y-m-d') }}</span></td>
                            <td>{{ $expense->reason }}</td>
                            <td><span class="num">{{ number_format($expense->amount / 1000, 3) }}</span> د.ل</td>
                            <td>{{ $expense->user?->name ?? '—' }}</td>
                            <td>{{ $expense->cancelled_at ? 'ملغى' : 'مسجل' }}</td>
                            <td>{{ $expense->cancel_reason ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif
</body>
</html>
