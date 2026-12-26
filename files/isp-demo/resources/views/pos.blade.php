<!doctype html><html lang="ar" dir="rtl"><meta charset="utf-8"><title>نقطة البيع</title>
<style>body{font-family:Tahoma;max-width:640px;margin:20px auto}input,select,button{padding:6px;margin:3px}</style>
<p>الدور: <b>{{ session('role','employee')==='manager' ? 'مدير' : 'موظف' }}</b> | <a href="/as/employee">موظف</a> | <a href="/as/manager">مدير</a></p>
<p style="color:#b00">{{ $errors->first() }} {{ session('msg') }}</p>
<form><input name="contract" value="{{ $contract }}" placeholder="رقم العقد (اختياري)"><button>بحث</button></form>
@if($contract)<p>{{ $name ? "المشترك: $name (لو صحيح أكمل البيع)" : 'غير موجود' }}</p>@endif
<form method="post" action="/sales">@csrf
<input type="hidden" name="contract_no" value="{{ $name ? $contract : '' }}">
@for($i=0;$i<3;$i++)<div><select name="items[{{$i}}][id]"><option value="">صنف</option>@foreach($products as $p)<option value="{{$p->id}}">{{$p->name}} - {{ number_format($p->price/1000,3) }}</option>@endforeach</select>
<input type="number" step="0.001" name="items[{{$i}}][qty]" placeholder="الكمية"><input type="number" step="0.001" name="items[{{$i}}][discount]" placeholder="تخفيض للوحدة"></div>@endfor
<select name="method"><option value="cash">نقدي</option><option value="transfer">حوالة</option><option value="card">بطاقة</option></select><button>حفظ البيع</button></form>
@if(session('role')==='manager')<h3>بانتظار الموافقة</h3>@foreach($pending as $s)<form method="post" action="/sales/{{$s->id}}/approve">@csrf طلب {{$s->id}}: {{ number_format($s->total/1000,3) }} د.ل <button>موافقة</button></form>@endforeach @endif
