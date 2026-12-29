@extends('layouts.app')

@section('title', 'نقاط الشحن')

@section('content')
<h1 class="page-title">نقاط الشحن والكشوف الشهرية</h1>

<div class="grid-2">
    <div class="card">
        <h2 style="margin-top:0;font-size:18px">إضافة نقطة شحن</h2>
        <form method="post" action="{{ route('recharge.points.store') }}">
            @csrf
            <div class="field">
                <label for="rp_name">اسم النقطة</label>
                <input id="rp_name" name="name" type="text" class="input" required>
            </div>
            <div class="field">
                <label for="rp_user">اسم المستخدم في RADIUS</label>
                <input id="rp_user" name="username" type="text" class="input">
            </div>
            <div class="field">
                <label for="rp_phone">الهاتف</label>
                <input id="rp_phone" name="phone" type="text" class="input">
            </div>
            <div class="grid-2">
                <div class="field">
                    <label for="rp_ctype">نوع العمولة</label>
                    <select id="rp_ctype" name="commission_type">
                        <option value="percent">نسبة مئوية (%)</option>
                        <option value="fixed">مبلغ ثابت (د.ل)</option>
                    </select>
                </div>
                <div class="field">
                    <label for="rp_cval">قيمة العمولة</label>
                    <input id="rp_cval" name="commission_value" type="number" step="0.01" min="0" class="input" required>
                </div>
            </div>
            <button type="submit" class="btn btn-primary">حفظ النقطة</button>
        </form>
    </div>

    <div class="card">
        <h2 style="margin-top:0;font-size:18px">إدخال كشف شهري (يدوي)</h2>
        <form method="post" action="{{ route('recharge.statements.store') }}">
            @csrf
            <div class="field">
                <label for="st_point">نقطة الشحن</label>
                <select id="st_point" name="recharge_point_id" required>
                    <option value="">اختر النقطة</option>
                    @foreach($points as $p)
                        <option value="{{ $p->id }}">{{ $p->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="st_month">الشهر</label>
                <input id="st_month" name="month" type="month" class="input" value="{{ now()->format('Y-m') }}" required>
            </div>
            <div class="field">
                <label for="st_gross">إجمالي الشحن الشهري (د.ل)</label>
                <input id="st_gross" name="gross_amount" type="number" step="0.001" min="0.001" class="input" required>
            </div>
            <button type="submit" class="btn btn-primary">إصدار الكشف</button>
        </form>
    </div>
</div>

<div class="card">
    <h2 style="margin-top:0;font-size:18px">الكشوف الشهرية</h2>
    @if($statements->isEmpty())
        <p>لا توجد كشوف مسجلة بعد.</p>
    @else
        <table>
            <thead>
                <tr>
                    <th>الشهر</th>
                    <th>النقطة</th>
                    <th>الإجمالي / العمولة / الصافي</th>
                    <th>المتبقي</th>
                    <th>رسالة المطالبة والسداد</th>
                </tr>
            </thead>
            <tbody>
                @foreach($statements as $st)
                    <tr>
                        <td><span class="num">{{ $st->month }}</span></td>
                        <td>{{ $st->rechargePoint?->name }}</td>
                        <td>
                            إجمالي: <span class="num">{{ number_format($st->gross_amount / 1000, 3) }}</span><br>
                            عمولة: <span class="num">{{ number_format($st->commission_amount / 1000, 3) }}</span><br>
                            صافي: <strong class="num">{{ number_format($st->net_amount / 1000, 3) }}</strong> د.ل
                        </td>
                        <td>
                            @if($st->status === 'paid')
                                <span class="badge badge-success">مسدد</span>
                            @else
                                <strong class="num">{{ number_format($st->remainingAmount() / 1000, 3) }}</strong> د.ل
                            @endif
                        </td>
                        <td>
                            <button type="button" class="btn" style="margin-bottom:6px;padding:4px 10px" onclick="navigator.clipboard?.writeText({{ json_encode($st->claimMessage()) }})">نسخ رسالة المطالبة</button>
                            @if($st->remainingAmount() > 0)
                                <form method="post" action="{{ route('recharge.statements.pay', $st) }}" style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">
                                    @csrf
                                    <input name="amount" type="number" step="0.001" min="0.001" max="{{ $st->remainingAmount() / 1000 }}" class="input" style="width:110px" value="{{ number_format($st->remainingAmount() / 1000, 3, '.', '') }}" required>
                                    <select name="method" required style="width:100px">
                                        <option value="cash">نقدي</option>
                                        <option value="transfer">حوالة</option>
                                        <option value="card">بطاقة</option>
                                    </select>
                                    <button type="submit" class="btn btn-primary">تسجيل سداد</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <div style="margin-top:14px">{{ $statements->links() }}</div>
    @endif
</div>
@endsection
