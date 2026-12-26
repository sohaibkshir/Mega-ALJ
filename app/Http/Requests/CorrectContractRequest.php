<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CorrectContractRequest extends FormRequest
{
    public function authorize(): bool
    {
        $customer = $this->route('customer');

        return $customer && ($this->user()?->can('correctContract', $customer) ?? false);
    }

    public function rules(): array
    {
        $customer = $this->route('customer');

        return [
            'contract_no' => [
                'required',
                'string',
                'max:50',
                Rule::unique('customers', 'contract_no')->ignore($customer?->id),
            ],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }
}
