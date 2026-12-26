@extends('layouts.app')

@section('title', 'العملاء وربط العقود')

@section('content')
<h1 class="page-title">العملاء وربط العقود (RADIUS)</h1>

<div class="grid-2">
    <div class="card">
        <h2 style="margin-top:0;font-size:18px">الاستعلام من منظومة المشتركين (قراءة فقط)</h2>
        <form method="get" action="{{ route('customers.index') }}">
            <div class="field">
                <label for="lookup_contract">رقم العقد (مثل MJ1001)</label>
                <input id="lookup_contract" name="lookup_contract" type="text" class="input" value="{{ $lookupContract }}">
            </div>
            <button type="submit" class="btn btn-primary">تحقق من الاسم</button>
        </form>

        @if($lookupContract !== '')
            <div style="margin-top:12px">
                @if($lookupName)
                    <div class="alert alert-success"><strong>الاسم في المنظومة:</strong> {{ $lookupName }}</div>
                @else
                    <div class="alert alert-warning"><strong>تنبيه:</strong> رقم العقد غير موجود في منظومة المشتركين.</div>
                @endif
            </div>
        @endif
    </div>

    @can('create', \App\Models\Customer::class)
    <div class="card">
        <h2 style="margin-top:0;font-size:18px">إضافة عميل جديد</h2>
        <form method="post" action="{{ route('customers.store') }}">
            @csrf
            <div class="field">
                <label for="name">اسم العميل</label>
                <input id="name" name="name" type="text" class="input" value="{{ old('name', $lookupName) }}" required>
            </div>
            <div class="field">
                <label for="phone">رقم الهاتف</label>
                <input id="phone" name="phone" type="text" class="input" value="{{ old('phone') }}">
            </div>
            <div class="field">
                <label for="contract_no">رقم العقد MJ (اختياري — يُثبت مرة واحدة)</label>
                <input id="contract_no" name="contract_no" type="text" class="input" value="{{ old('contract_no', $lookupName ? $lookupContract : '') }}">
            </div>
            <div class="field">
                <label for="notes">ملاحظات</label>
                <input id="notes" name="notes" type="text" class="input" value="{{ old('notes') }}">
            </div>
            <button type="submit" class="btn btn-primary">حفظ العميل</button>
        </form>
    </div>
    @endcan
</div>

<div class="card">
    <form method="get" action="{{ route('customers.index') }}" style="display:flex;gap:10px;margin-bottom:14px">
        <input name="q" type="text" class="input" value="{{ $search }}" placeholder="بحث بالاسم أو رقم العقد أو الهاتف">
        <button type="submit" class="btn">بحث</button>
    </form>

    @if($customers->isEmpty())
        <p>لا يوجد عملاء مسجلون بعد.</p>
    @else
        <table>
            <thead>
                <tr>
                    <th>العميل</th>
                    <th>رقم العقد</th>
                    <th>الهاتف</th>
                    <th>الإجراءات</th>
                </tr>
            </thead>
            <tbody>
                @foreach($customers as $customer)
                    <tr>
                        <td>{{ $customer->name }}</td>
                        <td>
                            @if($customer->contract_no)
                                <span class="badge badge-success num">{{ $customer->contract_no }}</span>
                            @else
                                <span class="badge badge-warning">غير مربوط</span>
                            @endif
                        </td>
                        <td><span class="num">{{ $customer->phone ?? '—' }}</span></td>
                        <td>
                            @can('bindContract', $customer)
                                <form method="post" action="{{ route('customers.bind-contract', $customer) }}" style="display:flex;gap:6px;flex-wrap:wrap">
                                    @csrf
                                    <input name="contract_no" type="text" class="input" style="width:140px" placeholder="MJ1001" required>
                                    <button type="submit" class="btn btn-primary">ربط العقد</button>
                                </form>
                            @endcan

                            @can('correctContract', $customer)
                                <form method="post" action="{{ route('customers.correct-contract', $customer) }}" style="display:flex;gap:6px;flex-wrap:wrap" onsubmit="return confirm('تأكيد تصحيح رقم العقد وتسجيله في سجل العمليات؟')">
                                    @csrf
                                    <input name="contract_no" type="text" class="input" style="width:120px" value="{{ $customer->contract_no }}" required>
                                    <input name="reason" type="text" class="input" style="width:180px" placeholder="سبب التصحيح (إلزامي)" required>
                                    <button type="submit" class="btn">تصحيح العقد</button>
                                </form>
                            @endcan
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <div style="margin-top:14px">
            {{ $customers->links() }}
        </div>
    @endif
</div>
@endsection
