<?php

namespace App\Http\Requests;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user?->can('manage', Product::class)) {
            return false;
        }

        // Creating a new product requires products.view_cost because cost is mandatory in DB.
        if (! $this->route('product') && ! $user->can('viewCost', Product::class)) {
            return false;
        }

        return true;
    }

    public function rules(): array
    {
        $isUpdate = (bool) $this->route('product');
        $canViewCost = $this->user()?->can('viewCost', Product::class) ?? false;

        return [
            'name' => ['required', 'string', 'max:255'],
            'unit' => ['required', 'in:قطعة,متر'],
            'price' => ['required', 'numeric', 'min:0'],
            'cost' => ($isUpdate && ! $canViewCost)
                ? ['prohibited']
                : ['required', 'numeric', 'min:0'],
            'max_discount' => ['required', 'numeric', 'min:0', 'lte:price'],
            'min_stock' => ['required', 'integer', 'min:0'],
        ];
    }
}
