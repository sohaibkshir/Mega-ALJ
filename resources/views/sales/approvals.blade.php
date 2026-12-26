@extends('layouts.app')

@section('title', 'طلبات الموافقة')

@section('content')
<h1 class="page-title">طلبات الموافقة المعلقة</h1>

<div class="card">
    @if($pending->isEmpty())
        <p>لا توجد طلبات بانتظار الموافقة حالياً.</p>
    @else
        <table>
            <thead>
                <tr>
                    <th>رقم الطلب</th>
                    <th>الموظف</th>
                    <th>العميل</th>
                    <th>الأصناف</th>
                    <th>الإجمالي</th>
                    <th>الإجراء</th>
                </tr>
            </thead>
            <tbody>
                @foreach($pending as $sale)
                    <tr>
                        <td><span class="num">#{{ $sale->id }}</span></td>
                        <td>{{ $sale->user?->name ?? '—' }}</td>
                        <td>{{ $sale->customer ?? 'نقدي' }} {{ $sale->contract_no }}</td>
                        <td>
                            @foreach($sale->items as $item)
                                <div>{{ $item->product?->name }} (<span class="num">{{ $item->qty / 1000 }}</span>)</div>
                            @endforeach
                        </td>
                        <td><strong class="num">{{ number_format($sale->total / 1000, 3) }}</strong> د.ل</td>
                        <td>
                            @can('approve', $sale)
                                <form method="post" action="{{ route('sales.approve', $sale->id) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-primary">موافقة وإصدار الفاتورة</button>
                                </form>
                            @else
                                <span class="badge badge-warning">لا يمكن الموافقة على طلبك</span>
                            @endcan
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
@endsection
