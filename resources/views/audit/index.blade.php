@extends('layouts.app')

@section('title', 'سجل العمليات')

@section('content')
<h1 class="page-title">سجل العمليات</h1>

<div class="card">
    <form method="get" action="{{ route('audit.index') }}" class="grid-2">
        <div class="field">
            <label for="user_id">المستخدم</label>
            <select id="user_id" name="user_id">
                <option value="">الكل</option>
                @foreach($users as $u)
                    <option value="{{ $u->id }}" {{ request('user_id') == $u->id ? 'selected' : '' }}>{{ $u->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="field">
            <label for="action">نوع العملية</label>
            <input id="action" name="action" type="text" class="input" value="{{ request('action') }}">
        </div>
        <div>
            <button type="submit" class="btn btn-primary">تصفية</button>
            <a class="btn" href="{{ route('audit.index') }}">إعادة ضبط</a>
        </div>
    </form>
</div>

<div class="card">
    @if($logs->isEmpty())
        <p>لا توجد عمليات مسجلة مطابقة للبحث.</p>
    @else
        <table>
            <thead>
                <tr>
                    <th>الوقت</th>
                    <th>المستخدم</th>
                    <th>العملية</th>
                    <th>التفاصيل</th>
                    <th>السبب</th>
                    <th>IP</th>
                </tr>
            </thead>
            <tbody>
                @foreach($logs as $log)
                    <tr>
                        <td><span class="num">{{ $log->created_at?->format('Y-m-d H:i:s') }}</span></td>
                        <td>{{ $log->user?->name ?? 'نظام / غير مسجل' }}</td>
                        <td><span class="num">{{ $log->action }}</span></td>
                        <td>
                            @if($log->new_values)
                                <code>{{ json_encode($log->new_values, JSON_UNESCAPED_UNICODE) }}</code>
                            @else
                                —
                            @endif
                        </td>
                        <td>{{ $log->reason ?? '—' }}</td>
                        <td><span class="num">{{ $log->ip_address ?? '—' }}</span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <div style="margin-top:14px">
            {{ $logs->links() }}
        </div>
    @endif
</div>
@endsection
