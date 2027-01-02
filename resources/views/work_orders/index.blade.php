@extends('layouts.app')

@section('title', 'أوامر العمل والصيانة')

@section('content')
<h1 class="page-title">أوامر العمل والصيانة</h1>

@php
    $selectedCustomer = $customers->firstWhere('id', old('customer_id'));
    $customerOptions = $customers->map(function ($customer): array {
        return [
            'id' => (string) $customer->id,
            'name' => $customer->name,
            'contract_no' => $customer->contract_no,
            'phone' => $customer->phone,
        ];
    })->values();
@endphp

<div class="card">
    <h2 style="margin-top:0;font-size:18px">إنشاء أمر عمل مباشر (صيانة / تركيب جديد)</h2>
    <form method="post" action="{{ route('work-orders.store') }}">
        @csrf
        <div class="grid-2">
            <div class="field autocomplete-wrap">
                <label for="wo-customer-search">عميل مسجل (اختياري)</label>
                <div style="display:flex;gap:6px;align-items:center">
                    <input id="wo-customer-search" type="text" class="input" value="{{ $selectedCustomer ? $selectedCustomer->name . ($selectedCustomer->contract_no ? " ({$selectedCustomer->contract_no})" : '') : '' }}" autocomplete="off" placeholder="اكتب الاسم أو رقم العقد أو الهاتف">
                    <button id="wo-clear-customer" type="button" class="btn" title="إلغاء العميل المسجل">إلغاء</button>
                </div>
                <input id="wo_customer_id" name="customer_id" type="hidden" value="{{ old('customer_id') }}">
                <div id="wo-customer-suggestions" class="autocomplete-list" role="listbox" hidden></div>
            </div>
            <div class="field">
                <label for="wo_customer_name">اسم المشترك (عند الإدخال اليدوي)</label>
                <input id="wo_customer_name" name="customer_name" type="text" class="input" value="{{ old('customer_name') }}" required>
            </div>
            <div class="field">
                <label for="wo_contract_no">رقم العقد</label>
                <input id="wo_contract_no" name="contract_no" type="text" class="input" value="{{ old('contract_no') }}" required>
            </div>
            <div class="field">
                <label for="wo_phone">رقم الهاتف</label>
                <input id="wo_phone" name="phone" type="text" class="input" value="{{ old('phone') }}" required pattern="\+?[0-9]+" inputmode="tel">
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
                            <button type="button" class="btn copy-whatsapp" style="margin-top:6px;padding:4px 10px">نسخ للواتساب</button>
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
document.addEventListener('DOMContentLoaded', () => {
    const input = document.getElementById('wo-customer-search');
    const hiddenId = document.getElementById('wo_customer_id');
    const list = document.getElementById('wo-customer-suggestions');
    const clearButton = document.getElementById('wo-clear-customer');
    const customerName = document.getElementById('wo_customer_name');
    const contractNo = document.getElementById('wo_contract_no');
    const phone = document.getElementById('wo_phone');
    const customers = @json($customerOptions);

    if (!input || !hiddenId || !list) return;

    const hideSuggestions = () => {
        list.hidden = true;
        list.innerHTML = '';
    };

    const clearCustomerFields = () => {
        hiddenId.value = '';
        customerName.value = '';
        contractNo.value = '';
        phone.value = '';
        customerName.readOnly = false;
        contractNo.readOnly = false;
        phone.readOnly = false;
    };

    const clearCustomer = () => {
        input.value = '';
        clearCustomerFields();
        hideSuggestions();
    };

    const selectCustomer = (customer) => {
        input.value = customer.contract_no
            ? customer.name + ' (' + customer.contract_no + ')'
            : customer.name;
        hiddenId.value = customer.id;
        customerName.value = customer.name || '';
        contractNo.value = customer.contract_no || '';
        phone.value = customer.phone || '';
        customerName.readOnly = true;
        contractNo.readOnly = true;
        phone.readOnly = Boolean(customer.phone);
        hideSuggestions();
    };

    const showSuggestions = (clearSelectedCustomer = false) => {
        if (clearSelectedCustomer && hiddenId.value) {
            clearCustomerFields();
        }

        const query = input.value.trim().toLocaleLowerCase();
        if (!query) {
            hideSuggestions();
            return;
        }

        const matches = customers.filter((customer) => [customer.name, customer.contract_no, customer.phone]
            .filter(Boolean)
            .some((value) => value.toLocaleLowerCase().includes(query)))
            .slice(0, 12);

        if (matches.length === 0) {
            hideSuggestions();
            return;
        }

        list.innerHTML = '';
        matches.forEach((customer) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'autocomplete-item';
            button.setAttribute('role', 'option');
            const meta = [customer.contract_no, customer.phone].filter(Boolean).join(' · ');
            button.textContent = meta ? customer.name + ' — ' + meta : customer.name;
            button.addEventListener('mousedown', (event) => {
                event.preventDefault();
                selectCustomer(customer);
            });
            list.appendChild(button);
        });
        list.hidden = false;
    };

    input.addEventListener('input', () => showSuggestions(true));
    input.addEventListener('focus', showSuggestions);
    input.addEventListener('blur', () => setTimeout(hideSuggestions, 150));
    clearButton?.addEventListener('click', clearCustomer);
});
</script>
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

document.querySelectorAll('.copy-whatsapp').forEach((button) => {
    button.addEventListener('click', async () => {
        const text = button.previousElementSibling.textContent;
        const originalText = button.textContent;
        const fallbackCopy = () => {
            const textArea = document.createElement('textarea');
            textArea.value = text;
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
                await navigator.clipboard.writeText(text);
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
