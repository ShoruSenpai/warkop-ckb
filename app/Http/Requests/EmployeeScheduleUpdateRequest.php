<?php

namespace App\Http\Requests;

use App\Models\EmployeeSchedule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class EmployeeScheduleUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'shift_name' => ['required', 'string', 'max:50'],
            'schedule_date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $start = $this->input('start_time');
            $end = $this->input('end_time');

            if (is_string($start) && $start !== '' && $start === $end) {
                $validator->errors()->add('end_time', 'Jam selesai tidak boleh sama dengan jam mulai.');
            }

            $employeeId = $this->input('employee_id');
            $schedule = $this->route('schedule');
            $schedule = $schedule instanceof EmployeeSchedule
                ? $schedule
                : EmployeeSchedule::query()->find($schedule);

            if (
                $employeeId &&
                $schedule &&
                (int) $employeeId === (int) $schedule->employee_id
            ) {
                return;
            }

            if ($employeeId && !\App\Models\Employee::query()->active()->whereKey($employeeId)->exists()) {
                $validator->errors()->add('employee_id', 'Pilih karyawan aktif.');
            }
        });
    }
}
