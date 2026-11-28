<?php

namespace App\Http\Requests\Employee;

use Illuminate\Foundation\Http\FormRequest;

class AttendanceIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            "from" => ["sometimes", "date_format:Y-m-d"],
            "to" => ["sometimes", "date_format:Y-m-d", "after_or_equal:from"],
            "per_page" => ["sometimes", "integer", "min:1", "max:100"],
        ];
    }
}
