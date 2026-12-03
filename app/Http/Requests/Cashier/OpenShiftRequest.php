<?php

namespace App\Http\Requests\Cashier;

use Illuminate\Foundation\Http\FormRequest;

class OpenShiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('pin_code'))) {
            $this->merge([
                'pin_code' => trim($this->input('pin_code')),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'pin_code' => ['required', 'string', 'max:10'],
            'schedule_id' => ['nullable', 'integer', 'min:1'],
            'starting_cash' => ['nullable', 'integer', 'min:0', 'max:99999999999999'],
        ];
    }
}

