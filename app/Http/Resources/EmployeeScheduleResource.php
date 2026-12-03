<?php

namespace App\Http\Resources;

use App\Models\EmployeeSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EmployeeScheduleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var EmployeeSchedule $schedule */
        $schedule = $this->resource;
        $date = $schedule->schedule_date->toDateString();
        $startTime = substr((string) $schedule->start_time, 0, 8);
        $endTime = substr((string) $schedule->end_time, 0, 8);
        $endsNextDay = $endTime < $startTime;
        $endDate = CarbonImmutable::createFromFormat('!Y-m-d', $date, 'Asia/Jakarta');

        if ($endsNextDay) {
            $endDate = $endDate->addDay();
        }

        return [
            'id' => $schedule->id,
            'employee_id' => $schedule->employee_id,
            'shift_name' => $schedule->shift_name,
            'schedule_date' => $date,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'end_date' => $endDate->toDateString(),
            'ends_next_day' => $endsNextDay,
            'employee' => [
                'id' => $schedule->employee->id,
                'employee_code' => $schedule->employee->employee_code,
                'full_name' => $schedule->employee->full_name,
                'position' => $schedule->employee->position,
                'is_active' => (bool) $schedule->employee->is_active,
            ],
        ];
    }
}
