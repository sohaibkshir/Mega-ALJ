@extends('layouts.app')

@section('title', 'تفاصيل المشترك')

@section('content')
<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:14px">
    <h1 class="page-title" style="margin:0">
        {{ $type === 'installment' ? 'تفاصيل الأقساط' : 'تفاصيل الديون الآجلة' }}:
        {{ $subscriber->customer ?? '—' }}
        @if($subscriber->contract_no)
            (<span class="num">{{ $subscriber->contract_no }}</span>)
        @endif
    </h1>
    <a href="{{ route('installments.index') }}" class="btn">رجوع إلى الأقساط والديون</a>
</div>

@if($type === 'installment')
    @foreach($sales as $sale)
        @php
            $firstDate = $sale->installments->first()?->due_date;
            $lastDate = $sale->installments->last()?->due_date;
            $durationDays = ($firstDate && $lastDate) ? (int) $firstDate->diffInDays($lastDate) : 0;
        @endphp
        <div class="card">
            <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:10px">
                <div>
                    <h2 style="margin:0;font-size:18px">فاتورة <span class="num">#{{ $sale->invoice_no }}</span></h2>
                    <div style="font-size:13px;color:var(--muted)">
                        تاريخ الفاتورة: <span class="num">{{ $sale->created_at?->format('Y-m-d') }}</span> |
                        الإجمالي: <strong class="num">{{ number_format($sale->total / 1000, 3) }}</strong> د.ل
                        @if($sale->custody_item_id)
                            | عهدة الفني: {{ $sale->technician_name ?? '—' }}
                        @endif
                        @if($firstDate && $lastDate)
                            | المدة: من <span class="num">{{ $firstDate->format('Y-m-d') }}</span> إلى <span class="num">{{ $lastDate->format('Y-m-d') }}</span> (<span class="num">{{ $durationDays }}</span> يوم)
                        @endif
                    </div>
                </div>
                <a class="btn" style="padding:4px 10px" href="{{ route('sales.invoice', $sale->id) }}">عرض الفاتورة</a>
            </div>

            <table>
                <thead>
                    <tr>
                        <th>تاريخ الاستحقاق</th>
                        <th>المبلغ</th>
                        <th>المدفوع</th>
                        <th>المتبقي</th>
                        <th>الحالة</th>
                        <th>السداد</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($sale->installments as $inst)
                        @php
                            $remaining = $inst->remainingAmount();
                            $isOverdue = $remaining > 0 && $inst->due_date?->isBefore(today());
                        @endphp
                        <tr>
                            <td><span class="num">{{ $inst->due_date?->format('Y-m-d') }}</span></td>
                            <td><span class="num">{{ number_format($inst->amount / 1000, 3) }}</span> د.ل</td>
                            <td><span class="num">{{ number_format($inst->paid_amount / 1000, 3) }}</span> د.ل</td>
                            <td><strong class="num">{{ number_format($remaining / 1000, 3) }}</strong> د.ل</td>
                            <td>
                                @if($remaining === 0)
                                    <span class="badge badge-success">مدفوع</span>
                                @elseif($isOverdue)
                                    <span class="badge badge-danger">متأخر</span>
                                @else
                                    <span class="badge badge-warning">مستحق</span>
                                @endif
                            </td>
                            <td>
                                @if($remaining > 0)
                                    <form method="post" action="{{ route('installments.pay', $inst) }}" style="display:flex;gap:6px;flex-wrap:wrap">
                                        @csrf
                                        <input name="amount" type="number" step="0.001" min="0.001" max="{{ $remaining / 1000 }}" class="input" style="width:110px" value="{{ number_format($remaining / 1000, 3, '.', '') }}" required>
                                        <select name="method" style="width:100px">
                                            <option value="cash">نقدي</option>
                                            <option value="transfer">حوالة</option>
                                            <option value="card">بطاقة</option>
                                        </select>
                                        <button type="submit" class="btn btn-primary">سداد</button>
                                    </form>
                                @else
                                    —
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endforeach
@else
    <div class="card">
        <h2 style="margin-top:0;font-size:18px">فواتير البيع الآجل</h2>
        <table>
            <thead>
                <tr>
                    <th>الفاتورة</th>
                    <th>التاريخ</th>
                    <th>عهدة الفني</th>
                    <th>الإجمالي</th>
                    <th>المدفوع</th>
                    <th>المتبقي</th>
                    <th>السداد</th>
                </tr>
            </thead>
            <tbody>
                @foreach($sales as $sale)
                    @php
                        $paid = (int) ($sale->paid_sum ?? 0);
                        $remaining = max(0, $sale->total - $paid);
                    @endphp
                    <tr>
                        <td><a href="{{ route('sales.invoice', $sale->id) }}"><span class="num">#{{ $sale->invoice_no }}</span></a></td>
                        <td><span class="num">{{ $sale->created_at?->format('Y-m-d') }}</span></td>
                        <td>{{ $sale->custody_item_id ? ($sale->technician_name ?? '—') : '—' }}</td>
                        <td><span class="num">{{ number_format($sale->total / 1000, 3) }}</span> د.ل</td>
                        <td><span class="num">{{ number_format($paid / 1000, 3) }}</span> د.ل</td>
                        <td><strong class="num">{{ number_format($remaining / 1000, 3) }}</strong> د.ل</td>
                        <td>
                            @if($remaining > 0)
                                <form method="post" action="{{ route('credits.pay', $sale) }}" style="display:flex;gap:6px;flex-wrap:wrap">
                                    @csrf
                                    <input name="amount" type="number" step="0.001" min="0.001" max="{{ $remaining / 1000 }}" class="input" style="width:110px" value="{{ number_format($remaining / 1000, 3, '.', '') }}" required>
                                    <select name="method" style="width:100px">
                                        <option value="cash">نقدي</option>
                                        <option value="transfer">حوالة</option>
                                        <option value="card">بطاقة</option>
                                    </select>
                                    <button type="submit" class="btn btn-primary">سداد</button>
                                </form>
                            @else
                                <span class="badge badge-success">مسدد</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
@endsection
