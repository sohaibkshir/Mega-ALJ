<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BindContractRequest extends FormRequest
{
    public function authorize(): bool
    {
        $customer = $this->route('customer');

        return $customer && ($this->user()?->can('bindContract', $customer) ?? false);
    }

    public function rules(): array
    {
        return [
            'contract_no' => ['required', 'string', 'max:50', 'unique:customers,contract_no'],
        ];
    }
}
