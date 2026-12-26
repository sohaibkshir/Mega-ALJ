<?php

namespace App\Http\Requests;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;

class StoreCustodyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageCustody', Product::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'technician_name' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['nullable', 'exists:products,id'],
            'items.*.qty' => ['nullable', 'numeric', 'gt:0'],
        ];
    }
}
