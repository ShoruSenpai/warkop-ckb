<?php

namespace App\Http\Resources\Cashier;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CashierShiftResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $timezone = config('business.timezone', 'Asia/Jakarta');

        $scheduleData = null;
        if ($this->employee_schedule_id !== null || $this->schedule_name_snapshot !== null) {
            $scheduleData = [
                'id' => $this->employee_schedule_id,
                'shift_name' => $this->schedule_name_snapshot ?? $this->schedule?->shift_name,
                'schedule_date' => $this->schedule_date?->toDateString()
                    ?? $this->schedule?->schedule_date?->toDateString(),
                'start_time' => $this->scheduled_start_time ?? $this->schedule?->start_time,
                'end_time' => $this->scheduled_end_time ?? $this->schedule?->end_time,
            ];
        }

        return [
            'id' => $this->id,
            'status' => $this->status,
            'start_time' => $this->start_time?->setTimezone($timezone)->toIso8601String(),
            'end_time' => $this->end_time?->setTimezone($timezone)->toIso8601String(),
            'starting_cash' => (int) $this->starting_cash,
            'ending_cash' => $this->ending_cash !== null ? (int) $this->ending_cash : null,
            'total_sales_cash' => (int) $this->total_sales_cash,
            'total_sales_qris' => (int) $this->total_sales_qris,
            'total_sales_transfer' => (int) $this->total_sales_transfer,
            'cashier' => $this->cashier
                ? [
                    'id' => $this->cashier->id,
                    'employee_code' => $this->cashier->employee_code,
                    'full_name' => $this->cashier->full_name,
                    'position' => $this->cashier->position,
                ]
                : null,
            'schedule' => $scheduleData,
        ];
    }
}

