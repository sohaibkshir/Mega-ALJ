<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>إيصال استلام عهدة #{{ $custody->id }}</title>
    <style>
        @page { size: A5; margin: 10mm; }
        body { font-family: "Segoe UI", Tahoma, sans-serif; font-size: 13px; color: #172033; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th, td { border: 1px solid #444; padding: 6px; text-align: right; }
        .num { font-variant-numeric: tabular-nums; direction: ltr; display: inline-block; }
        .sign { display: flex; justify-content: space-between; margin-top: 32px; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
    <h2>إيصال استلام عهدة فني</h2>
    <p>
        رقم الإيصال: <span class="num">#{{ $custody->id }}</span> |
        التاريخ: <span class="num">{{ $custody->delivered_at?->format('Y-m-d H:i') }}</span><br>
        اسم الفني: <strong>{{ $custody->technician_name }}</strong><br>
        سلّمها: {{ $custody->deliveredBy?->name }}
    </p>
    @if($custody->notes)
        <p>ملاحظات: {{ $custody->notes }}</p>
    @endif

    <table>
        <thead>
            <tr>
                <th>الصنف</th>
                <th>الوحدة</th>
                <th>مسلّم</th>
                <th>مرجع</th>
                <th>مستهلك</th>
                <th>مباع</th>
                <th>متبقي</th>
            </tr>
        </thead>
        <tbody>
            @foreach($custody->items as $item)
                <tr>
                    <td>{{ $item->product?->name }}</td>
                    <td>{{ $item->product?->unit }}</td>
                    <td><span class="num">{{ $item->qty / 1000 }}</span></td>
                    <td><span class="num">{{ $item->returned_qty / 1000 }}</span></td>
                    <td><span class="num">{{ $item->consumed_qty / 1000 }}</span></td>
                    <td><span class="num">{{ $item->sold_qty / 1000 }}</span></td>
                    <td><strong class="num">{{ $item->remainingQty() / 1000 }}</strong></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="sign">
        <div>توقيع المستلم (الفني): ........................</div>
        <div>توقيع المسلّم: ........................</div>
    </div>

    <div class="no-print" style="margin-top:20px">
        <button onclick="window.print()">طباعة</button>
        <a href="{{ route('custodies.index') }}">رجوع</a>
    </div>
</body>
</html>
