<?php

namespace App\Http\Resources\Employee;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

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
            "selfie_image_url" => Storage::disk("r2")->url($this->selfie_image_url),
            "is_verified_by_admin" => (bool) $this->is_verified_by_admin,
            "employee" => $this->whenLoaded("employee", fn (): array => [
                "employee_code" => $this->employee->employee_code,
                "full_name" => $this->employee->full_name,
            ]),
        ];
    }
}
