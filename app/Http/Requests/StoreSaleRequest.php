<?php

namespace App\Http\Requests;

use App\Models\Sale;
use Illuminate\Foundation\Http\FormRequest;

class StoreSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Sale::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'method' => ['nullable', 'in:cash,transfer,card,cash_card,cash_transfer'],
            'cash_amount' => ['nullable', 'numeric', 'min:0'],
            'payment_type' => ['nullable', 'in:immediate,credit,installment'],
            'is_new_installation' => ['nullable', 'boolean'],
            'down_payment' => ['nullable', 'numeric', 'min:0'],
            'installments' => ['nullable', 'array'],
            'installments.*.due_date' => ['nullable', 'date'],
            'installments.*.amount' => ['nullable', 'numeric', 'gt:0'],
            'customer_id' => ['nullable', 'exists:customers,id'],
            'contract_no' => ['nullable', 'string', 'max:50'],
            'items' => ['required', 'array'],
            'items.*.id' => ['nullable', 'exists:products,id'],
            'items.*.qty' => ['nullable', 'integer', 'gt:0'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
