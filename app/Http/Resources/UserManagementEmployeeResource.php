<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserManagementEmployeeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'employee_code' => $this->employee_code,
            'full_name' => $this->full_name,
            'position' => $this->position,
            'phone_number' => $this->phone_number,
            'is_active' => (bool) $this->is_active,
            'has_pin' => filled($this->pin_code),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
