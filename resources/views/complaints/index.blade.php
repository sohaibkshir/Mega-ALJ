@extends('layouts.app')

@section('title', 'الشكاوى والدعم الفني')

@section('content')
<h1 class="page-title">الشكاوى والدعم الفني</h1>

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
    <h2 style="margin-top:0;font-size:18px">تسجيل شكوى جديدة</h2>
    <form method="post" action="{{ route('complaints.store') }}">
        @csrf
        <div class="grid-2">
            <div class="field autocomplete-wrap">
                <label for="customer-search">عميل مسجل (اختياري)</label>
                <div style="display:flex;gap:6px;align-items:center">
                    <input id="customer-search" type="text" class="input" value="{{ $selectedCustomer ? $selectedCustomer->name . ($selectedCustomer->contract_no ? " ({$selectedCustomer->contract_no})" : '') : '' }}" autocomplete="off" placeholder="اكتب الاسم أو رقم العقد أو الهاتف">
                    <button id="clear-customer" type="button" class="btn" title="إلغاء العميل المسجل">إلغاء</button>
                </div>
                <input id="customer_id" name="customer_id" type="hidden" value="{{ old('customer_id') }}">
                <div id="complaint-customer-suggestions" class="autocomplete-list" role="listbox" hidden></div>
            </div>
            <div class="field">
                <label for="customer_name">اسم المشترك (عند الإدخال اليدوي)</label>
                <input id="customer_name" name="customer_name" type="text" class="input" value="{{ old('customer_name') }}" required>
            </div>
            <div class="field">
                <label for="contract_no">رقم العقد</label>
                <input id="contract_no" name="contract_no" type="text" class="input" value="{{ old('contract_no') }}" required>
            </div>
            <div class="field">
                <label for="phone">الهاتف</label>
                <input id="phone" name="phone" type="text" class="input" value="{{ old('phone') }}" required pattern="\+?[0-9]+" inputmode="tel">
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
                    <th>الهاتف</th>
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
                            @if($complaint->phone)
                                <span>{{ $complaint->phone }}</span>
                                <button type="button" class="btn copy-phone" data-phone="{{ $complaint->phone }}" style="padding:4px 10px;margin-right:6px">نسخ</button>
                            @else
                                —
                            @endif
                        </td>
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

<script>
document.addEventListener('DOMContentLoaded', () => {
    const input = document.getElementById('customer-search');
    const hiddenId = document.getElementById('customer_id');
    const list = document.getElementById('complaint-customer-suggestions');
    const clearButton = document.getElementById('clear-customer');
    const customerName = document.getElementById('customer_name');
    const contractNo = document.getElementById('contract_no');
    const phone = document.getElementById('phone');
    const customers = @json($customerOptions);

    if (!input || !hiddenId || !list) return;

    const hideSuggestions = () => {
        list.hidden = true;
        list.innerHTML = '';
    };

    const clearCustomer = () => {
        input.value = '';
        hiddenId.value = '';
        customerName.value = '';
        contractNo.value = '';
        phone.value = '';
        customerName.readOnly = false;
        contractNo.readOnly = false;
        phone.readOnly = false;
        hideSuggestions();
    };

    const selectCustomer = (customer) => {
        input.value = customer.contract_no
            ? `${customer.name} (${customer.contract_no})`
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
            hiddenId.value = '';
            customerName.value = '';
            contractNo.value = '';
            phone.value = '';
            customerName.readOnly = false;
            contractNo.readOnly = false;
            phone.readOnly = false;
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
            button.textContent = meta ? `${customer.name} — ${meta}` : customer.name;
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

    window.copyPhone = async (button) => {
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
    };

    document.querySelectorAll('.copy-phone').forEach((button) => {
        button.addEventListener('click', () => window.copyPhone(button));
    });
});
</script>
@endsection
