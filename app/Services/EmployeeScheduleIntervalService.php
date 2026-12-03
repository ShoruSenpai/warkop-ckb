<?php

namespace App\Services;

use App\Models\EmployeeSchedule;
use Carbon\CarbonImmutable;

class EmployeeScheduleIntervalService
{
    private const TIMEZONE = 'Asia/Jakarta';

    public function hasOverlap(
        int $employeeId,
        string $scheduleDate,
        string $startTime,
        string $endTime,
        ?int $ignoreScheduleId = null,
    ): bool {
        $start = $this->dateTime($scheduleDate, $startTime);
        $endDate = $endTime < $startTime
            ? CarbonImmutable::createFromFormat('!Y-m-d', $scheduleDate, self::TIMEZONE)->addDay()->toDateString()
            : $scheduleDate;
        $end = $this->dateTime($endDate, $endTime);

        $candidateStart = $start->getTimestamp();
        $candidateEnd = $end->getTimestamp();
        $firstRelevantDate = CarbonImmutable::createFromFormat('!Y-m-d', $scheduleDate, self::TIMEZONE)
            ->subDay()
            ->toDateString();

        $schedules = EmployeeSchedule::query()
            ->where('employee_id', $employeeId)
            ->whereBetween('schedule_date', [$firstRelevantDate, $endDate])
            ->when($ignoreScheduleId !== null, fn ($query) => $query->whereKeyNot($ignoreScheduleId))
            ->get(['id', 'schedule_date', 'start_time', 'end_time']);

        foreach ($schedules as $schedule) {
            $existingDate = $schedule->schedule_date->toDateString();
            $existingStartTime = substr((string) $schedule->start_time, 0, 8);
            $existingEndTime = substr((string) $schedule->end_time, 0, 8);
            $existingEndDate = $existingEndTime < $existingStartTime
                ? CarbonImmutable::createFromFormat('!Y-m-d', $existingDate, self::TIMEZONE)->addDay()->toDateString()
                : $existingDate;

            $existingStart = $this->dateTime($existingDate, $existingStartTime)->getTimestamp();
            $existingEnd = $this->dateTime($existingEndDate, $existingEndTime)->getTimestamp();

            if ($candidateStart < $existingEnd && $existingStart < $candidateEnd) {
                return true;
            }
        }

        return false;
    }

    private function dateTime(string $date, string $time): CarbonImmutable
    {
        $normalizedTime = strlen($time) === 5 ? $time.':00' : $time;

        return CarbonImmutable::createFromFormat(
            '!Y-m-d H:i:s',
            $date.' '.$normalizedTime,
            self::TIMEZONE,
        );
    }
}
