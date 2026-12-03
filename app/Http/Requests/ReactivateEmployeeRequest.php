<?php

namespace App\Http\Requests;

use App\Models\Employee;
use Illuminate\Validation\Rule;

class ReactivateEmployeeRequest extends StoreUserAccountRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        $employee = $this->route('employee');
        $employeeId = $employee instanceof Employee ? $employee->getKey() : $employee;

        $rules['employee.employee_code'] = [
            'required',
            'string',
            'max:20',
            Rule::unique('employees', 'employee_code')->ignore($employeeId),
        ];

        return $rules;
    }
}
