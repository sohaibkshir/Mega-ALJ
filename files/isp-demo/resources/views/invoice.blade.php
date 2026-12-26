<!doctype html><html lang="ar" dir="rtl"><meta charset="utf-8"><title>فاتورة {{ $sale->invoice_no }}</title>
<style>@page{size:A5;margin:10mm}body{font-family:Tahoma;font-size:12px}table{width:100%;border-collapse:collapse}td,th{border:1px solid #444;padding:4px}@media print{.no{display:none}}</style>
<h2>اسم الشركة</h2><p>فاتورة رقم {{ $sale->invoice_no }} | {{ $sale->created_at }}<br>العميل: {{ $sale->customer ?? 'نقدي' }} {{ $sale->contract_no }}<br>الدفع: {{ ['cash'=>'نقدي','transfer'=>'حوالة','card'=>'بطاقة'][$sale->method] }}</p>
<table><tr><th>الصنف</th><th>الكمية</th><th>السعر</th><th>التخفيض</th><th>الإجمالي</th></tr>
@foreach($items as $l)<tr><td>{{$l->name}}</td><td>{{ $l->qty/1000 }} {{$l->unit}}</td><td>{{ number_format($l->price/1000,3) }}</td><td>{{ number_format($l->discount/1000,3) }}</td><td>{{ number_format(intdiv(($l->price-$l->discount)*$l->qty,1000)/1000,3) }}</td></tr>@endforeach</table>
<h3>الإجمالي: {{ number_format($sale->total/1000,3) }} د.ل</h3><p>الختم:</p>
<button class="no" onclick="print()">طباعة</button> <a class="no" href="/">رجوع</a>
