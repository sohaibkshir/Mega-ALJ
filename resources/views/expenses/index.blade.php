@extends('layouts.app')

@section('title', 'المصروفات')

@section('content')
<div style="display:flex;align-items:center;justify-content:space-between;gap:12px">
    <h1 class="page-title">سجل المصروفات</h1>
    @if($canCreateExpenses)
        <a class="btn btn-primary" href="{{ route('expenses.create') }}">تسجيل مصروف</a>
    @endif
</div>

<div class="card">
    @if($expenses->isEmpty())
        <p>لا توجد مصروفات مسجلة.</p>
    @else
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>التاريخ</th>
                        <th>السبب</th>
                        <th>المبلغ</th>
                        <th>الموظف</th>
                        <th>الحالة والتدقيق</th>
                        @if($canCancelExpenses)
                            <th>إجراء</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach($expenses as $expense)
                        <tr>
                            <td><span class="num">{{ $expense->expense_date->format('Y-m-d') }}</span></td>
                            <td>{{ $expense->reason }}</td>
                            <td><span class="num">{{ number_format($expense->amount / 1000, 3) }}</span> د.ل</td>
                            <td>{{ $expense->user?->name ?? '—' }}</td>
                            <td>
                                @if($expense->cancelled_at)
                                    <strong>ملغى</strong>
                                    <div>ألغاه: {{ $expense->cancelledBy?->name ?? '—' }}</div>
                                    <div>وقت الإلغاء: <span class="num">{{ $expense->cancelled_at->format('Y-m-d H:i') }}</span></div>
                                    <div>سبب الإلغاء: {{ $expense->cancel_reason }}</div>
                                @else
                                    مسجل
                                @endif
                            </td>
                            @if($canCancelExpenses)
                                <td>
                                    @if(!$expense->cancelled_at)
                                        <form method="post" action="{{ route('expenses.cancel', $expense) }}" onsubmit="return confirm('تأكيد إلغاء هذا المصروف؟')">
                                            @csrf
                                            <input name="cancel_reason" type="text" maxlength="255" placeholder="سبب الإلغاء" required>
                                            <button type="submit" class="btn">إلغاء</button>
                                        </form>
                                    @else
                                        —
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $expenses->links() }}
    @endif
</div>
@endsection
