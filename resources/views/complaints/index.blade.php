@extends('layouts.app')

@section('title', 'الشكاوى والدعم الفني')

@section('content')
<h1 class="page-title">الشكاوى والدعم الفني</h1>

<div class="card">
    <h2 style="margin-top:0;font-size:18px">تسجيل شكوى جديدة</h2>
    <form method="post" action="{{ route('complaints.store') }}">
        @csrf
        <div class="grid-2">
            <div class="field">
                <label for="customer_id">عميل مسجل (اختياري)</label>
                <select id="customer_id" name="customer_id">
                    <option value="">إدخال يدوي</option>
                    @foreach($customers as $c)
                        <option value="{{ $c->id }}">{{ $c->name }} {{ $c->contract_no ? "({$c->contract_no})" : '' }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="customer_name">اسم المشترك (عند الإدخال اليدوي)</label>
                <input id="customer_name" name="customer_name" type="text" class="input" value="{{ old('customer_name') }}">
            </div>
            <div class="field">
                <label for="contract_no">رقم العقد</label>
                <input id="contract_no" name="contract_no" type="text" class="input" value="{{ old('contract_no') }}">
            </div>
            <div class="field">
                <label for="phone">الهاتف</label>
                <input id="phone" name="phone" type="text" class="input" value="{{ old('phone') }}">
            </div>
        </div>
        <div class="field">
            <label for="description">وصف الشكوى</label>
            <textarea id="description" name="description" class="input" rows="2" required>{{ old('description') }}</textarea>
        </div>
        <button type="submit" class="btn btn-primary">تسجيل الشكوى</button>
    </form>
</div>

<div class="card">
    <h2 style="margin-top:0;font-size:18px">قائمة الشكاوى</h2>
    @if($complaints->isEmpty())
        <p>لا توجد شكاوى مسجلة حالياً.</p>
    @else
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>المشترك</th>
                    <th>الوصف</th>
                    <th>الحالة</th>
                    <th>الإجراء</th>
                </tr>
            </thead>
            <tbody>
                @foreach($complaints as $complaint)
                    <tr>
                        <td><span class="num">#{{ $complaint->id }}</span></td>
                        <td>{{ $complaint->customer_name }} {{ $complaint->contract_no }}</td>
                        <td>
                            {{ $complaint->description }}
                            @if($complaint->remote_notes)
                                <div style="color:var(--muted);font-size:14px">متابعة: {{ $complaint->remote_notes }}</div>
                            @endif
                        </td>
                        <td>
                            @if($complaint->status === 'resolved')
                                <span class="badge badge-success">تم الحل</span>
                            @elseif($complaint->status === 'escalated')
                                <span class="badge badge-warning">محولة لأمر عمل</span>
                            @else
                                <span class="badge badge-warning">مفتوحة</span>
                            @endif
                        </td>
                        <td>
                            @if($complaint->status === 'open')
                                <form method="post" action="{{ route('complaints.resolve', $complaint) }}" style="margin-bottom:8px;display:flex;gap:6px;flex-wrap:wrap">
                                    @csrf
                                    <input name="remote_notes" type="text" class="input" style="width:180px" placeholder="نتيجة المتابعة عن بعد" required>
                                    <button type="submit" class="btn">حل عن بعد</button>
                                </form>
                                <form method="post" action="{{ route('complaints.escalate', $complaint) }}" style="display:flex;gap:6px;flex-wrap:wrap">
                                    @csrf
                                    <input name="technician_name" type="text" class="input" style="width:150px" placeholder="اسم الفني" required>
                                    <button type="submit" class="btn btn-primary">تحويل لأمر عمل</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <div style="margin-top:14px">{{ $complaints->links() }}</div>
    @endif
</div>
@endsection
