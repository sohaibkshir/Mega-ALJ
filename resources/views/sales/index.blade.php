@extends('layouts.app')

@section('title', 'المبيعات والمقبوضات')

@push('styles')
<style>
    @media print {
        .sidebar, .topbar, .sidebar-backdrop, .no-print { display: none !important; }
        .app-shell, .main-area, .main-content { display: block !important; margin: 0 !important; padding: 0 !important; }
        .card { box-shadow: none !important; border: 1px solid #999 !important; }
    }
</style>
@endpush

@section('content')
<h1 class="page-title">المبيعات والمقبوضات</h1>

<div class="card no-print">
    <form method="get" action="{{ route('sales.index') }}" class="grid-2" style="align-items:end">
        <div class="field">
            <label for="from">من تاريخ</label>
            <input id="from" name="from" type="date" class="input" value="{{ $from }}">
        </div>
        <div class="field">
            <label for="to">إلى تاريخ</label>
            <input id="to" name="to" type="date" class="input" value="{{ $to }}">
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <button type="submit" class="btn btn-primary">عرض</button>
            <button type="button" class="btn" onclick="window.print()">طباعة نتائج الفترة</button>
        </div>
    </form>
</div>

<div class="grid-2">
    <div class="card">
        <h2 style="margin-top:0;font-size:18px">المبيعات (حسب تاريخ الفاتورة)</h2>
        <p>عدد الفواتير المكتملة: <strong class="num">{{ $salesCount }}</strong></p>
        <p>إجمالي المبيعات: <strong class="num">{{ number_format($salesTotal / 1000, 3) }}</strong> د.ل</p>
    </div>
    <div class="card">
        <h2 style="margin-top:0;font-size:18px">المقبوض (حسب تاريخ الدفع paid_at)</h2>
        <p>نقدي: <strong class="num">{{ number_format($received['cash'] / 1000, 3) }}</strong> د.ل</p>
        <p>حوالة: <strong class="num">{{ number_format($received['transfer'] / 1000, 3) }}</strong> د.ل</p>
        <p>بطاقة: <strong class="num">{{ number_format($received['card'] / 1000, 3) }}</strong> د.ل</p>
        <p style="border-top:1px solid var(--border);padding-top:8px">
            إجمالي المقبوض (يشمل الأقساط والديون ونقاط الشحن والمرتجعات):
            <strong class="num">{{ number_format($receivedTotal / 1000, 3) }}</strong> د.ل
        </p>
        @if($rechargeTotal > 0)
            <p style="font-size:13px;color:var(--muted)">منها سدادات نقاط الشحن: <span class="num">{{ number_format($rechargeTotal / 1000, 3) }}</span> د.ل</p>
        @endif
    </div>
</div>

<div class="card">
    <h2 style="margin-top:0;font-size:18px">قائمة الفواتير ({{ $from }} — {{ $to }})</h2>
    @if($sales->isEmpty())
        <p>لا توجد فواتير في هذه الفترة.</p>
    @else
        @php
            $typeLabels = ['immediate' => 'فوري', 'credit' => 'آجل', 'installment' => 'تقسيط'];
            $methodLabels = ['cash' => 'نقدي', 'transfer' => 'حوالة', 'card' => 'بطاقة'];
        @endphp
        <table>
            <thead>
                <tr>
                    <th>رقم الفاتورة</th>
                    <th>التاريخ</th>
                    <th>المشترك / العقد</th>
                    <th>النوع</th>
                    <th>المدفوع حسب الطريقة</th>
                    <th>الإجمالي</th>
                    <th>الحالة</th>
                    <th class="no-print">عرض</th>
                </tr>
            </thead>
            <tbody>
                @foreach($sales as $sale)
                    @php
                        $netByMethod = $sale->payments
                            ->groupBy('method')
                            ->map(fn ($rows) => (int) $rows->sum('amount'))
                            ->filter(fn ($amt) => $amt !== 0);
                    @endphp
                    <tr>
                        <td><span class="num">#{{ $sale->invoice_no }}</span></td>
                        <td><span class="num">{{ $sale->created_at?->format('Y-m-d H:i') }}</span></td>
                        <td>
                            {{ $sale->customer ?? '—' }} @if($sale->contract_no) (<span class="num">{{ $sale->contract_no }}</span>) @endif
                            @if($sale->custody_item_id)
                                <div>عهدة الفني: {{ $sale->technician_name ?? '—' }}</div>
                            @endif
                        </td>
                        <td>{{ $typeLabels[$sale->payment_type] ?? $sale->payment_type }}</td>
                        <td>
                            @if($netByMethod->isEmpty())
                                غير مدفوع
                            @else
                                @foreach($netByMethod as $m => $amt)
                                    <div>{{ $methodLabels[$m] ?? $m }}: <span class="num">{{ number_format($amt / 1000, 3) }}</span></div>
                                @endforeach
                            @endif
                        </td>
                        <td><strong class="num">{{ number_format($sale->total / 1000, 3) }}</strong> د.ل</td>
                        <td>
                            @if($sale->status === 'cancelled')
                                <span class="badge badge-danger">ملغاة</span>
                            @else
                                <span class="badge badge-success">مكتملة</span>
                            @endif
                        </td>
                        <td class="no-print">
                            <a class="btn" style="padding:4px 10px" href="{{ route('sales.invoice', $sale->id) }}">الفاتورة</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
@endsection
