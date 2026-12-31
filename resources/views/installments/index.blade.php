@extends('layouts.app')

@section('title', 'الأقساط والديون')

@section('content')
<h1 class="page-title">الأقساط والديون</h1>

<div class="card">
    <h2 style="margin-top:0;font-size:18px">الأقساط</h2>
    @if($installmentGroups->isEmpty())
        <p>لا توجد أقساط معلقة حالياً.</p>
    @else
        <table>
            <thead>
                <tr>
                    <th>المشترك</th>
                    <th>رقم العقد</th>
                    <th>عهدة الفني</th>
                    <th>عدد الفواتير</th>
                    <th>إجمالي المتبقي</th>
                    <th>التفاصيل</th>
                </tr>
            </thead>
            <tbody>
                @foreach($installmentGroups as $group)
                    <tr>
                        <td>
                            {{ $group['customer'] }}
                            @if($group['overdue_count'] > 0)
                                <span class="badge badge-danger" style="margin-right:6px">متأخر ({{ $group['overdue_count'] }})</span>
                            @endif
                        </td>
                        <td><span class="num">{{ $group['contract_no'] ?? '—' }}</span></td>
                        <td>{{ $group['technicians'] ?: '—' }}</td>
                        <td><span class="num">{{ $group['invoices_count'] }}</span></td>
                        <td><strong class="num">{{ number_format($group['remaining'] / 1000, 3) }}</strong> د.ل</td>
                        <td>
                            <a class="btn btn-primary" style="padding:4px 12px" href="{{ route('installments.show', ['type' => 'installment', 'key' => $group['key']]) }}">تفاصيل</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>

<div class="card">
    <h2 style="margin-top:0;font-size:18px">الديون الآجلة</h2>
    @if($creditGroups->isEmpty())
        <p>لا توجد ديون آجلة معلقة حالياً.</p>
    @else
        <table>
            <thead>
                <tr>
                    <th>المشترك</th>
                    <th>رقم العقد</th>
                    <th>عهدة الفني</th>
                    <th>عدد الفواتير</th>
                    <th>إجمالي المتبقي</th>
                    <th>التفاصيل</th>
                </tr>
            </thead>
            <tbody>
                @foreach($creditGroups as $group)
                    <tr>
                        <td>{{ $group['customer'] }}</td>
                        <td><span class="num">{{ $group['contract_no'] ?? '—' }}</span></td>
                        <td>{{ $group['technicians'] ?: '—' }}</td>
                        <td><span class="num">{{ $group['invoices_count'] }}</span></td>
                        <td><strong class="num">{{ number_format($group['remaining'] / 1000, 3) }}</strong> د.ل</td>
                        <td>
                            <a class="btn btn-primary" style="padding:4px 12px" href="{{ route('installments.show', ['type' => 'credit', 'key' => $group['key']]) }}">تفاصيل</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
@endsection
