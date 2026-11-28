<?php

namespace App\Http\Resources\Employee;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ScheduleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            "id" => $this->id,
            "shift_name" => $this->shift_name,
            "schedule_date" => $this->schedule_date->toDateString(),
            "start_time" => (string) $this->start_time,
            "end_time" => (string) $this->end_time,
        ];
    }
}
