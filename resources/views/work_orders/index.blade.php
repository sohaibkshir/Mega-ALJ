@extends('layouts.app')

@section('title', 'أوامر العمل والصيانة')

@section('content')
<h1 class="page-title">أوامر العمل والصيانة</h1>

<div class="card">
    <h2 style="margin-top:0;font-size:18px">إنشاء أمر عمل مباشر (صيانة / تركيب جديد)</h2>
    <form method="post" action="{{ route('work-orders.store') }}">
        @csrf
        <div class="grid-2">
            <div class="field">
                <label for="wo_customer_id">عميل مسجل (اختياري)</label>
                <select id="wo_customer_id" name="customer_id">
                    <option value="">إدخال يدوي</option>
                    @foreach($customers as $c)
                        <option value="{{ $c->id }}">{{ $c->name }} {{ $c->contract_no ? "({$c->contract_no})" : '' }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="wo_customer_name">اسم المشترك (عند الإدخال اليدوي)</label>
                <input id="wo_customer_name" name="customer_name" type="text" class="input">
            </div>
            <div class="field">
                <label for="wo_type">النوع</label>
                <select id="wo_type" name="type">
                    <option value="maintenance">صيانة</option>
                    <option value="installation">تركيب جديد</option>
                </select>
            </div>
            <div class="field">
                <label for="wo_tech">اسم الفني</label>
                <input id="wo_tech" name="technician_name" type="text" class="input" required>
            </div>
        </div>
        <div class="field">
            <label for="wo_desc">التفاصيل</label>
            <textarea id="wo_desc" name="description" class="input" rows="2" required></textarea>
        </div>
        <button type="submit" class="btn btn-primary">إنشاء أمر العمل</button>
    </form>
</div>

<div class="card">
    <h2 style="margin-top:0;font-size:18px">أوامر العمل</h2>
    @if($workOrders->isEmpty())
        <p>لا توجد أوامر عمل مسجلة حالياً.</p>
    @else
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>النوع والفني</th>
                    <th>المشترك</th>
                    <th>الهاتف</th>
                    <th>نص قروب الواتساب</th>
                    <th>الحالة / الإغلاق</th>
                </tr>
            </thead>
            <tbody>
                @foreach($workOrders as $order)
                    <tr>
                        <td><span class="num">#{{ $order->id }}</span></td>
                        <td>
                            {{ $order->type === 'installation' ? 'تركيب جديد' : 'صيانة' }}<br>
                            <strong>{{ $order->technician_name }}</strong>
                        </td>
                        <td>{{ $order->customer_name }} {{ $order->contract_no }}</td>
                        <td>
                            @if($order->phone)
                                <span>{{ $order->phone }}</span>
                                <button type="button" class="btn copy-phone" data-phone="{{ $order->phone }}" style="padding:4px 10px;margin-right:6px">نسخ</button>
                            @else
                                —
                            @endif
                        </td>
                        <td>
                            <pre style="margin:0;white-space:pre-wrap;font-family:inherit;font-size:13px">{{ $order->whatsappMessage() }}</pre>
                            <button type="button" class="btn" style="margin-top:6px;padding:4px 10px" onclick="navigator.clipboard?.writeText(this.previousElementSibling.textContent)">نسخ للواتساب</button>
                        </td>
                        <td>
                            @if($order->status === 'closed')
                                <span class="badge badge-success">مغلق</span>
                                <div style="font-size:14px;margin-top:4px">{{ $order->technician_report }}</div>
                            @else
                                <form method="post" action="{{ route('work-orders.close', $order) }}" style="display:flex;flex-direction:column;gap:6px">
                                    @csrf
                                    <input name="technician_report" type="text" class="input" placeholder="تقرير الفني من القروب" required>
                                    <select name="custody_item_id">
                                        <option value="">بدون خصم من العهدة</option>
                                        @foreach($custodyItems as $ci)
                                            <option value="{{ $ci->id }}">
                                                {{ $ci->custody?->technician_name }} — {{ $ci->product?->name }} (متبقي: {{ $ci->remainingQty() / 1000 }})
                                            </option>
                                        @endforeach
                                    </select>
                                    <input name="consumed_qty" type="number" step="1" min="0" class="input" placeholder="الكمية المستهلكة">
                                    <button type="submit" class="btn btn-primary">إغلاق الأمر</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <div style="margin-top:14px">{{ $workOrders->links() }}</div>
    @endif
</div>
<script>
document.querySelectorAll('.copy-phone').forEach((button) => {
    button.addEventListener('click', async () => {
        const phoneNumber = button.dataset.phone;
        const originalText = button.textContent;
        const fallbackCopy = () => {
            const textArea = document.createElement('textarea');
            textArea.value = phoneNumber;
            textArea.style.position = 'fixed';
            textArea.style.opacity = '0';
            document.body.appendChild(textArea);
            textArea.focus();
            textArea.select();
            const copied = document.execCommand('copy');
            textArea.remove();
            return copied;
        };

        try {
            if (navigator.clipboard && window.isSecureContext) {
                await navigator.clipboard.writeText(phoneNumber);
            } else if (!fallbackCopy()) {
                throw new Error('copy failed');
            }
            button.textContent = 'تم النسخ';
            setTimeout(() => { button.textContent = originalText; }, 1500);
        } catch (error) {
            button.textContent = 'تعذر النسخ';
            setTimeout(() => { button.textContent = originalText; }, 1500);
        }
    });
});
</script>
@endsection
