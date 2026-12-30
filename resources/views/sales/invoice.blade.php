<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>فاتورة {{ $sale->invoice_no }}</title>
    <style>
        @page { size: A5; margin: 10mm; }
        body { font-family: "Segoe UI", Tahoma, sans-serif; font-size: 13px; color: #172033; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        td, th { border: 1px solid #444; padding: 5px; text-align: right; }
        .num { font-variant-numeric: tabular-nums; direction: ltr; display: inline-block; }
        .cancelled { color: #a61b1b; border: 2px solid #a61b1b; padding: 4px 10px; display: inline-block; font-weight: 700; margin-bottom: 8px; }
        .meta td, .meta th { border: 1px solid #bbb; padding: 4px 8px; }
        .meta th { background: #f3f4f6; width: 32%; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
    <h2>شركة الإنترنت</h2>
    @if($sale->status === 'cancelled')
        <div class="cancelled">فاتورة ملغاة — {{ $sale->cancel_reason }}</div>
    @endif

    @php
        $typeLabels = ['immediate' => 'فوري', 'credit' => 'آجل', 'installment' => 'تقسيط'];
        $methodLabels = ['cash' => 'نقدي', 'transfer' => 'حوالة', 'card' => 'بطاقة'];
        $positiveByMethod = $sale->payments
            ->where('amount', '>', 0)
            ->groupBy('method')
            ->map(fn ($rows) => (int) $rows->sum('amount'));
    @endphp

    <table class="meta">
        <tr>
            <th>رقم الفاتورة</th>
            <td><strong class="num">{{ $sale->invoice_no }}</strong></td>
        </tr>
        <tr>
            <th>التاريخ</th>
            <td><span class="num">{{ $sale->created_at?->format('Y-m-d H:i') }}</span></td>
        </tr>
        <tr>
            <th>اسم المشترك</th>
            <td>{{ $sale->customer ?? '—' }}</td>
        </tr>
        <tr>
            <th>رقم العقد</th>
            <td><span class="num">{{ $sale->contract_no ?? '—' }}</span></td>
        </tr>
        <tr>
            <th>نوع البيع</th>
            <td>{{ $typeLabels[$sale->payment_type] ?? $sale->payment_type }}</td>
        </tr>
        <tr>
            <th>طريقة الدفع والمبالغ</th>
            <td>
                @if($positiveByMethod->isEmpty())
                    غير مدفوع بعد
                @else
                    @foreach($positiveByMethod as $method => $amount)
                        <div>{{ $methodLabels[$method] ?? $method }}: <strong class="num">{{ number_format($amount / 1000, 3) }}</strong> د.ل</div>
                    @endforeach
                @endif
            </td>
        </tr>
        @if($sale->custody_item_id)
            <tr>
                <th>مصدر البيع</th>
                <td>بيع من عهدة الفني @if($sale->technician_name) — <strong>{{ $sale->technician_name }}</strong> @endif</td>
            </tr>
        @endif
        @if($sale->user)
            <tr>
                <th>البائع</th>
                <td>{{ $sale->user->name }}</td>
            </tr>
        @endif
    </table>

    <table>
        <thead>
            <tr>
                <th>الصنف</th>
                <th>الكمية</th>
                <th>السعر</th>
                <th>التخفيض</th>
                <th>الإجمالي</th>
            </tr>
        </thead>
        <tbody>
            @foreach($items as $l)
                <tr>
                    <td>{{ $l->product->name }}</td>
                    <td><span class="num">{{ $l->qty / 1000 }}</span> {{ $l->product->unit }}</td>
                    <td><span class="num">{{ number_format($l->price / 1000, 3) }}</span></td>
                    <td><span class="num">{{ number_format($l->discount / 1000, 3) }}</span></td>
                    <td><span class="num">{{ number_format(intdiv(($l->price - $l->discount) * $l->qty, 1000) / 1000, 3) }}</span></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h3>الإجمالي: <span class="num">{{ number_format($sale->total / 1000, 3) }}</span> د.ل</h3>
    <p>الختم:</p>

    <div class="no-print" style="margin-top:16px">
        <button onclick="window.print()">طباعة</button>
        <a href="/">رجوع لنقطة البيع</a>

        @can('cancel', $sale)
            <form method="post" action="{{ route('sales.cancel', $sale->id) }}" style="margin-top:14px" onsubmit="return confirm('هل أنت متأكد من إلغاء الفاتورة وعكس المخزون والمدفوعات؟')">
                @csrf
                <input name="reason" type="text" placeholder="سبب الإلغاء (إلزامي)" required>
                <button type="submit">إلغاء الفاتورة</button>
            </form>
        @endcan
    </div>
</body>
</html>
