@extends('layouts.app')

@section('title', 'عهدة الفنيين')

@section('content')
<h1 class="page-title">عهدة الفنيين</h1>

@can('manageCustody', \App\Models\Product::class)
<div class="card">
    <h2 style="margin-top:0;font-size:18px">تسليم عهدة جديدة لفني</h2>
    <form method="post" action="{{ route('custodies.store') }}">
        @csrf
        @if($errors->any())
            <div class="alert alert-danger" style="margin-bottom:12px">
                <ul style="margin:0;padding-right:18px">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        <div class="grid-2">
            <div class="field autocomplete-wrap">
                <label for="technician_name">اسم الفني</label>
                <input id="technician_name" name="technician_name" type="text" class="input" value="{{ old('technician_name') }}" autocomplete="off" required>
                <div id="technician-suggestions" class="autocomplete-list" role="listbox" hidden></div>
            </div>
            <div class="field">
                <label for="notes">ملاحظات</label>
                <input id="notes" name="notes" type="text" class="input" value="{{ old('notes') }}">
            </div>
        </div>

        <div id="custody-items">
            @foreach(old('items', [['product_id' => '', 'qty' => '']]) as $index => $oldItem)
            <div class="grid-2 custody-item-row" data-row-index="{{ $index }}">
                <div class="field">
                    <label for="item_product_{{ $index }}">الصنف</label>
                    <select id="item_product_{{ $index }}" name="items[{{ $index }}][product_id]">
                        <option value="">اختر صنفاً</option>
                        @foreach($products as $product)
                            <option value="{{ $product->id }}" {{ (string) ($oldItem['product_id'] ?? '') === (string) $product->id ? 'selected' : '' }}>{{ $product->name }} (المتوفر: {{ ($product->stock_balance ?? 0) / 1000 }} {{ $product->unit }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="item_qty_{{ $index }}">الكمية</label>
                    <div style="display:flex;gap:8px;align-items:center">
                        <input id="item_qty_{{ $index }}" name="items[{{ $index }}][qty]" type="number" step="1" min="1" class="input" value="{{ $oldItem['qty'] ?? '' }}">
                        <button type="button" class="btn remove-custody-item" style="padding:6px 10px">حذف</button>
                    </div>
                </div>
            </div>
            @endforeach
        </div>

        <button type="button" id="add-custody-item" class="btn" style="margin:10px 0">+ إضافة صنف آخر</button>

        <button type="submit" class="btn btn-primary">تسليم العهدة وطباعة الإيصال</button>
    </form>
</div>
@endcan

<div class="card">
    <div style="display:flex;gap:8px;margin-bottom:14px;flex-wrap:wrap">
        <a href="{{ route('custodies.index', ['tab' => 'active']) }}" class="btn {{ $tab === 'active' ? 'btn-primary' : '' }}">العهد الحالية</a>
        <a href="{{ route('custodies.index', ['tab' => 'history']) }}" class="btn {{ $tab === 'history' ? 'btn-primary' : '' }}">السجل</a>
    </div>

    @if($selectedTechnician)
        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
            <h2 style="margin-top:0;font-size:18px">
                {{ $tab === 'active' ? 'العهد الحالية' : 'سجل العهد' }}: {{ $selectedTechnician['technician_name'] }}
            </h2>
            <a class="btn" href="{{ route('custodies.index', ['tab' => $tab]) }}">رجوع للقائمة</a>
        </div>

        @foreach($selectedTechnician['custodies'] as $custody)
            <div class="card" style="margin:14px 0;border:1px solid var(--border)">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
                    <div>
                        <strong>إيصال العهدة #{{ $custody->id }}</strong>
                        <span style="margin-right:12px">تاريخ التسليم: <span class="num">{{ $custody->delivered_at?->format('Y-m-d H:i') }}</span></span>
                        <span style="margin-right:12px">المسلِّم: {{ $custody->deliveredBy?->name ?? '—' }}</span>
                    </div>
                    <a class="btn" href="{{ route('custodies.receipt', $custody) }}">إيصال A5</a>
                </div>

                <table style="margin-top:12px">
                    <thead>
                        <tr>
                            <th>الصنف</th>
                            <th>مسلّم</th>
                            <th>مرجع</th>
                            <th>مستهلك</th>
                            <th>مباع</th>
                            <th>متبقي</th>
                            <th>إجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($custody->items as $item)
                            <tr>
                                <td>{{ $item->product?->name }} ({{ $item->product?->unit }})</td>
                                <td><span class="num">{{ $item->qty / 1000 }}</span></td>
                                <td><span class="num">{{ $item->returned_qty / 1000 }}</span></td>
                                <td><span class="num">{{ $item->consumed_qty / 1000 }}</span></td>
                                <td><span class="num">{{ $item->sold_qty / 1000 }}</span></td>
                                <td><strong class="num">{{ $item->remainingQty() / 1000 }}</strong></td>
                                <td>
                                    @if($tab === 'active' && $item->remainingQty() > 0)
                                        <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">
                                            @can('manageCustody', \App\Models\Product::class)
                                                <form method="post" action="{{ route('custodies.return-item', $item) }}" style="display:inline-flex;gap:4px" onsubmit="return confirm('تأكيد إرجاع الكمية للمخزن؟')">
                                                    @csrf
                                                    <input type="number" step="1" min="1" max="{{ (int) floor($item->remainingQty() / 1000) }}" name="qty" class="input" style="width:80px;padding:4px 6px" required>
                                                    <button type="submit" class="btn" style="padding:4px 8px">إرجاع عهدة</button>
                                                </form>
                                            @endcan
                                            @can('sellFromCustody', \App\Models\Product::class)
                                                <a class="btn btn-primary" style="padding:4px 10px" href="{{ route('custodies.sell-form', $item) }}">بيع عهدة</a>
                                            @endcan
                                        </div>
                                    @else
                                        —
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endforeach
    @elseif($technicians->isEmpty())
        <p>{{ $tab === 'active' ? 'لا توجد عهد حالية.' : 'لا توجد عهد منتهية.' }}</p>
    @else
        <h2 style="margin-top:0;font-size:18px">{{ $tab === 'active' ? 'العهد الحالية حسب الفني' : 'سجل العهد حسب الفني' }}</h2>
        <table>
            <thead>
                <tr>
                    <th>الفني</th>
                    <th>الإيصالات {{ $tab === 'active' ? 'المفتوحة' : 'المنتهية' }}</th>
                    <th>المتبقي حسب الصنف</th>
                    <th>آخر تسليم</th>
                    <th>إجراءات</th>
                </tr>
            </thead>
            <tbody>
                @foreach($technicians as $technician)
                    <tr>
                        <td>{{ $technician['technician_name'] }}</td>
                        <td><span class="num">{{ $technician['receipt_count'] }}</span></td>
                        <td>
                            @foreach($technician['items'] as $item)
                                <div>
                                    {{ $item['name'] }}:
                                    <strong class="num">{{ $item['remaining_qty'] / 1000 }}</strong> {{ $item['unit'] }}
                                </div>
                            @endforeach
                        </td>
                        <td><span class="num">{{ $technician['last_delivered_at']?->format('Y-m-d H:i') }}</span></td>
                        <td>
                            <a class="btn btn-primary" href="{{ route('custodies.index', ['tab' => $tab, 'technician' => $technician['technician_name']]) }}">تفاصيل</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <div style="margin-top:14px">
            {{ $technicians->links() }}
        </div>
    @endif
</div>

@can('manageCustody', \App\Models\Product::class)
<script>
document.addEventListener('DOMContentLoaded', () => {
    const input = document.getElementById('technician_name');
    const list = document.getElementById('technician-suggestions');
    const itemsContainer = document.getElementById('custody-items');
    const addItemButton = document.getElementById('add-custody-item');
    const names = @json($technicianNames->values());
    if (!input || !list || !itemsContainer || !addItemButton) return;

    const hideSuggestions = () => {
        list.hidden = true;
        list.innerHTML = '';
    };

    input.addEventListener('input', () => {
        const query = input.value.trim().toLocaleLowerCase();
        const matches = names.filter((name) => name.toLocaleLowerCase().includes(query)).slice(0, 8);
        if (query === '' || matches.length === 0) {
            hideSuggestions();
            return;
        }

        list.innerHTML = '';
        matches.forEach((name) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'autocomplete-item';
            button.setAttribute('role', 'option');
            button.textContent = name;
            button.addEventListener('mousedown', (event) => {
                event.preventDefault();
                input.value = name;
                hideSuggestions();
            });
            list.appendChild(button);
        });
        list.hidden = false;
    });

    input.addEventListener('blur', () => setTimeout(hideSuggestions, 150));

    let nextRowIndex = itemsContainer.querySelectorAll('.custody-item-row').length;
    const syncRemoveButtons = () => {
        const rows = itemsContainer.querySelectorAll('.custody-item-row');
        rows.forEach((row) => {
            row.querySelector('.remove-custody-item').disabled = rows.length === 1;
        });
    };

    const updateRowIndex = (row, index) => {
        row.dataset.rowIndex = String(index);
        row.querySelectorAll('label, select, input').forEach((element) => {
            if (element.id) {
                element.id = element.id.replace(/_\d+$/, `_${index}`);
            }
            if (element.htmlFor) {
                element.htmlFor = element.htmlFor.replace(/_\d+$/, `_${index}`);
            }
            if (element.name) {
                element.name = element.name.replace(/items\[\d+\]/, `items[${index}]`);
            }
        });
    };

    addItemButton.addEventListener('click', () => {
        const template = itemsContainer.querySelector('.custody-item-row');
        const row = template.cloneNode(true);
        row.querySelector('select').value = '';
        row.querySelector('input[type="number"]').value = '';
        updateRowIndex(row, nextRowIndex++);
        itemsContainer.appendChild(row);
        syncRemoveButtons();
    });

    itemsContainer.addEventListener('click', (event) => {
        if (!event.target.classList.contains('remove-custody-item')) return;
        const rows = itemsContainer.querySelectorAll('.custody-item-row');
        if (rows.length === 1) return;
        event.target.closest('.custody-item-row').remove();
        syncRemoveButtons();
    });

    syncRemoveButtons();
});
</script>
@endcan
@endsection
