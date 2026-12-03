<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $employee = $this->input('employee', []);

        if (is_array($employee)) {
            foreach (["employee_code", "full_name", "position", "phone_number", "pin_code"] as $field) {
                if (isset($employee[$field]) && is_string($employee[$field])) {
                    $employee[$field] = trim($employee[$field]);
                }
            }
        }

        $this->merge([
            'username' => is_string($this->input('username')) ? trim($this->input('username')) : $this->input('username'),
            'email' => is_string($this->input('email')) ? trim($this->input('email')) : $this->input('email'),
            'employee' => $employee,
        ]);
    }

    public function rules(): array
    {
        return [
            'username' => ['required', 'string', 'max:20', 'unique:users,username'],
            'email' => ['required', 'string', 'email:rfc', 'max:50', 'unique:users,email'],
            'password' => ['required', 'string'],
            'role' => ['required', 'string', Rule::in(User::ROLES)],
            'employee' => ['required', 'array'],
            'employee.employee_code' => ['required', 'string', 'max:20', 'unique:employees,employee_code'],
            'employee.full_name' => ['required', 'string', 'max:100'],
            'employee.position' => ['required', 'string', 'max:50'],
            'employee.phone_number' => ['nullable', 'string', 'max:30'],
            'employee.pin_code' => ['nullable', 'string', 'max:10'],
        ];
    }

    public function messages(): array
    {
        return [
            'role.in' => 'Role harus owner, admin, cashier, atau employee.',
            'employee.pin_code.max' => 'PIN maksimal 10 karakter.',
        ];
    }
}
