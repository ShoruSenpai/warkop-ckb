<?php

namespace App\Http\Resources\Employee;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $employee = $this->resource;

        return [
            "employee" => [
                "employee_code" => $employee->employee_code,
                "full_name" => $employee->full_name,
                "position" => $employee->position,
                "phone_number" => $employee->phone_number,
                "is_active" => (bool) $employee->is_active,
            ],
            "account" => [
                "username" => $employee->user->username,
                "email" => $employee->user->email,
                "role" => $employee->user->role,
            ],
        ];
    }
}
