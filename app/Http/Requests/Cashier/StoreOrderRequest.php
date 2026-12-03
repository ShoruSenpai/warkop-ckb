<?php

namespace App\Http\Requests\Cashier;

use Illuminate\Foundation\Http\FormRequest;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('invoice_code'))) {
            $this->merge([
                'invoice_code' => trim($this->input('invoice_code')),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'invoice_code' => [
                'required',
                'string',
                'max:50',
                'regex:/^CKB-([A-Za-z0-9_-]{1,20})-(\d{2}-\d{2}-\d{2})-([A-Z0-9]{6})$/',
            ],
            'order_type' => ['required', 'string', 'in:dinein,takeaway'],
            'payment_method' => ['required', 'string', 'in:cash,qris'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'min:1'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'items.*.option_value_ids' => ['nullable', 'array'],
            'items.*.option_value_ids.*' => ['integer', 'min:1'],
        ];
    }
}
