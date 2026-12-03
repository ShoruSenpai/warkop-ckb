<?php

namespace App\Http\Resources\Employee;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\URL;

class AttendanceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            "id" => $this->id,
            "attendance_date" => $this->attendance_date->toDateString(),
            "clock_in" => $this->clock_in->setTimezone("Asia/Jakarta")->format("Y-m-d\\TH:i:sP"),
            "clock_out" => $this->clock_out?->setTimezone("Asia/Jakarta")->format("Y-m-d\\TH:i:sP"),
            "attendance_type" => $this->attendance_type,
            "status" => $this->status,
            "latitude" => $this->latitude,
            "longitude" => $this->longitude,
            "selfie_image_url" => $this->selfie_image_url
                ? URL::temporarySignedRoute(
                    "api.employee.attendances.selfie",
                    now()->addMinutes(30),
                    ["attendance" => $this->id],
                )
                : null,
            "is_verified_by_admin" => (bool) $this->is_verified_by_admin,
            "employee" => $this->whenLoaded("employee", fn (): array => [
                "employee_code" => $this->employee->employee_code,
                "full_name" => $this->employee->full_name,
            ]),
        ];
    }
}
