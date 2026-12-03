<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function employeesOnDutyToday(): JsonResponse
    {
        $timezone = "Asia/Jakarta";
        $today = CarbonImmutable::now($timezone)->toDateString();

        $employees = Employee::query()
            ->active()
            ->whereHas("schedules", fn ($query) => $query->where("schedule_date", $today))
            ->with([
                "schedules" => fn ($query) => $query
                    ->where("schedule_date", $today)
                    ->orderBy("start_time")
                    ->orderBy("id")
                    ->select(["id", "employee_id", "shift_name", "schedule_date", "start_time", "end_time"]),
                "attendances" => fn ($query) => $query
                    ->where("attendance_date", $today)
                    ->orderByDesc("clock_in"),
            ])
            ->orderBy("full_name")
            ->get(["id", "full_name", "position"])
            ->map(function (Employee $employee) use ($timezone): array {
                $attendance = $employee->attendances->first(
                    fn ($record) => $record->clock_out === null,
                ) ?? $employee->attendances->first();

                $attendanceStatus = match (true) {
                    $attendance === null => "not_checked_in",
                    $attendance->clock_out === null => "not_checked_out",
                    default => "completed",
                };

                return [
                    "id" => $employee->id,
                    "full_name" => $employee->full_name,
                    "position" => $employee->position,
                    "schedules" => $employee->schedules->map(fn ($schedule): array => [
                        "id" => $schedule->id,
                        "shift_name" => $schedule->shift_name,
                        "start_time" => $schedule->start_time,
                        "end_time" => $schedule->end_time,
                    ])->values(),
                    "attendance_status" => $attendanceStatus,
                    "clock_in" => $attendance?->clock_in?->setTimezone($timezone)->toIso8601String(),
                    "clock_out" => $attendance?->clock_out?->setTimezone($timezone)->toIso8601String(),
                ];
            })
            ->values();

        return response()->json([
            "success" => true,
            "message" => "Get Employees On Duty Today",
            "data" => $employees,
            "meta" => ["date" => $today],
        ]);
    }
}
