<?php

namespace App\Services\Attendance;

use App\Models\Attendance;
use App\Models\EmployeeSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Schema;

class AttendanceReportService
{
    private const TIMEZONE = 'Asia/Jakarta';

    private const LATE_GRACE_MINUTES = 15;

    public function overview(array $filters): array
    {
        return $this->overviewFrom($filters);
    }

    public function history(array $filters): LengthAwarePaginator
    {
        $report = $this->calculate($filters);
        $records = collect($report['records']);
        $search = mb_strtolower(trim((string) ($filters['search'] ?? '')));

        if ($search !== '') {
            $records = $records->filter(fn (array $record): bool =>
                str_contains(mb_strtolower($record['employee_name']), $search)
                || str_contains(mb_strtolower((string) $record['employee_code']), $search)
            );
        }

        if (! empty($filters['employee_id'])) {
            $employeeId = (int) $filters['employee_id'];
            $records = $records->filter(fn (array $record): bool => $record['employee_id'] === $employeeId);
        }

        if (! empty($filters['position'])) {
            $position = mb_strtolower(trim((string) $filters['position']));
            $records = $records->filter(fn (array $record): bool =>
                mb_strtolower((string) $record['position']) === $position
            );
        }

        if (! empty($filters['status'])) {
            $status = $filters['status'];
            $records = $records->filter(fn (array $record): bool => $record['status'] === $status);
        }

        $records = $records->values();
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 20)));

        return new LengthAwarePaginator(
            $records->forPage($page, $perPage)->values(),
            $records->count(),
            $perPage,
            $page,
            [
                'path' => request()->url(),
                'query' => request()->query(),
            ],
        );
    }

    public function detail(Attendance $attendance): array
    {
        $attendance->loadMissing('employee');
        $date = CarbonImmutable::parse($attendance->attendance_date, self::TIMEZONE);
        $report = $this->calculate([
            'period' => 'custom',
            'from' => $date->subDay()->toDateString(),
            'to' => $date->addDay()->toDateString(),
        ]);
        $record = collect($report['records'])->firstWhere('id', (int) $attendance->getKey());

        if (! $record) {
            $record = $this->formatRecord($attendance, null, 'on_time');
        }

        return [
            ...$record,
            'attendance_type' => $attendance->attendance_type,
            'selfie_image_url' => $attendance->selfie_image_url
                ? Storage::disk('r2')->url($attendance->selfie_image_url)
                : null,
            'gps' => [
                'latitude' => $attendance->latitude,
                'longitude' => $attendance->longitude,
            ],
            'location_validation' => null,
            'is_verified_by_admin' => (bool) $attendance->is_verified_by_admin,
            'notes' => $attendance->notes,
        ];
    }

    public function pdfData(array $filters): array
    {
        $report = $this->calculate($filters);
        $chartPeriod = $filters['chart_period'] ?? $report['period'];
        $chartFilters = ['period' => $chartPeriod];
        if ($chartPeriod === 'custom') {
            $chartFilters['from'] = $filters['chart_from'] ?? $report['from'];
            $chartFilters['to'] = $filters['chart_to'] ?? $report['to'];
        }
        $chartReport = $chartPeriod === $report['period']
            && ($chartPeriod !== 'custom' || (($chartFilters['from'] ?? null) === $report['from'] && ($chartFilters['to'] ?? null) === $report['to']))
            ? $report
            : $this->calculate($chartFilters);
        $from = CarbonImmutable::parse($report['from'], self::TIMEZONE);
        $to = CarbonImmutable::parse($report['to'], self::TIMEZONE);
        $chartFrom = CarbonImmutable::parse($chartReport['from'], self::TIMEZONE);
        $chartTo = CarbonImmutable::parse($chartReport['to'], self::TIMEZONE);

        return [
            'period' => $report['period'],
            'from' => $report['from'],
            'to' => $report['to'],
            'reporting_period' => $from->locale('id')->translatedFormat('j M Y')
                .' – '
                .$to->locale('id')->translatedFormat('j M Y'),
            'metrics' => $report['metrics'],
            'chart' => $chartReport['chart'],
            'records' => $report['records'],
            'chart_period' => $chartReport['period'],
            'chart_from' => $chartReport['from'],
            'chart_to' => $chartReport['to'],
            'chart_period_label' => $chartPeriod === 'today' ? 'Hari ini'
                : ($chartPeriod === 'week' ? '7 hari terakhir'
                    : ($chartPeriod === 'year' ? 'Tahun ini'
                        : ($chartPeriod === 'custom'
                            ? $chartFrom->locale('id')->translatedFormat('j M Y').' â€“ '.$chartTo->locale('id')->translatedFormat('j M Y')
                            : 'Bulan ini'))),
        ];
    }

    private function overviewFrom(array $filters): array
    {
        $report = $this->calculate($filters);

        return [
            'period' => $report['period'],
            'from' => $report['from'],
            'to' => $report['to'],
            'metrics' => $report['metrics'],
            'chart' => $report['chart'],
            'latest' => array_slice($report['records'], 0, 5),
            'unclassified_absence_count' => $report['unclassified_absence_count'],
        ];
    }

    private function calculate(array $filters): array
    {
        [$period, $from, $until] = $this->periodRange($filters);
        $to = $until->subDay();
        $scheduleFrom = $from->subDay()->toDateString();
        $scheduleUntil = $until->toDateString();
        $attendanceFrom = $scheduleFrom;
        $attendanceUntil = $scheduleUntil;

        $schedules = EmployeeSchedule::query()
            ->with('employee')
            ->whereBetween('schedule_date', [$scheduleFrom, $scheduleUntil])
            ->orderBy('schedule_date')
            ->orderBy('start_time')
            ->orderBy('id')
            ->get();

        $attendances = Attendance::query()
            ->with('employee')
            ->whereBetween('attendance_date', [$attendanceFrom, $attendanceUntil])
            ->orderBy('clock_in')
            ->orderBy('id')
            ->get();

        $scheduleById = $schedules->keyBy(fn (EmployeeSchedule $schedule): int => (int) $schedule->getKey());
        $attendanceById = $attendances->keyBy(fn (Attendance $attendance): int => (int) $attendance->getKey());
        $ambiguousSchedules = $this->overlappingScheduleIds($schedules);
        $matches = $this->matchAttendancesToSchedules($attendances, $schedules, $ambiguousSchedules);
        $matchedScheduleIds = array_values($matches['matches']);
        $closedIntervals = $this->closedIntervals();
        $periodFrom = $from->toDateString();
        $periodTo = $to->toDateString();
        $records = [];
        $lateCount = 0;

        foreach ($attendanceById as $attendanceId => $attendance) {
            $scheduleId = $matches['matches'][$attendanceId] ?? null;
            $schedule = $scheduleId === null ? null : $scheduleById->get($scheduleId);
            $scheduleDate = $schedule?->schedule_date->toDateString();
            $attendanceDate = $attendance->attendance_date->toDateString();
            $belongsToPeriod = ($scheduleDate !== null && $scheduleDate >= $periodFrom && $scheduleDate <= $periodTo)
                || ($attendanceDate >= $periodFrom && $attendanceDate <= $periodTo);

            if (! $belongsToPeriod) {
                continue;
            }

            $status = $schedule ? $this->classifyAttendance($attendance, $schedule) : 'on_time';
            $records[] = $this->formatRecord($attendance, $schedule, $status);
            $lateCount += $status === 'late' ? 1 : 0;
        }

        usort($records, fn (array $left, array $right): int =>
            [$right['clock_in_sort'], $right['id']] <=> [$left['clock_in_sort'], $left['id']]
        );

        $absentCount = 0;
        $absentDates = [];
        $unclassifiedAbsenceCount = 0;
        $now = CarbonImmutable::now(self::TIMEZONE);

        foreach ($schedules as $schedule) {
            $scheduleDate = $schedule->schedule_date->toDateString();
            if ($scheduleDate < $periodFrom || $scheduleDate > $periodTo) {
                continue;
            }

            $scheduleId = (int) $schedule->getKey();
            if (in_array($scheduleId, $matches['ambiguous_schedule_ids'], true)) {
                $unclassifiedAbsenceCount++;
                continue;
            }

            if (in_array($scheduleId, $matchedScheduleIds, true)) {
                continue;
            }

            $end = $this->scheduleEndAt($schedule);
            if ($end > $now) {
                continue;
            }

            if ($this->scheduleOverlapsClosure($schedule, $closedIntervals)) {
                $unclassifiedAbsenceCount++;
                continue;
            }

            $absentCount++;
            $absentDates[] = $scheduleDate;
        }

        $totalAttendance = count($records);
        $onTimeCount = $totalAttendance - $lateCount;
        $labels = ['Tepat Waktu', 'Terlambat', 'Tidak Hadir'];
        $values = [$onTimeCount, $lateCount, $absentCount];
        $series = $this->chartSeries($from, $to, $records, $absentDates);

        return [
            'period' => $period,
            'from' => $periodFrom,
            'to' => $periodTo,
            'metrics' => [
                'total_attendance' => $totalAttendance,
                'on_time' => $onTimeCount,
                'late' => $lateCount,
                'absent' => $absentCount,
            ],
            'chart' => [
                'labels' => $labels,
                'values' => $values,
                ...$series,
                'categories' => [
                    ['key' => 'on_time', 'label' => $labels[0], 'value' => $values[0]],
                    ['key' => 'late', 'label' => $labels[1], 'value' => $values[1]],
                    ['key' => 'absent', 'label' => $labels[2], 'value' => $values[2]],
                ],
            ],
            'records' => $records,
            'unclassified_absence_count' => $unclassifiedAbsenceCount,
        ];
    }

    private function chartSeries(CarbonImmutable $from, CarbonImmutable $to, array $records, array $absentDates): array
    {
        $monthly = $from->diffInDays($to) >= 60;
        $keyFor = fn (string $date): string => $monthly ? substr($date, 0, 7) : $date;
        $labelFor = fn (CarbonImmutable $date): string => $monthly
            ? $date->locale('id')->translatedFormat('M Y')
            : $date->locale('id')->translatedFormat('j M');
        $labels = [];
        $series = ['on_time' => [], 'late' => [], 'absent' => []];
        $buckets = [];

        for ($date = $from; $date <= $to; $date = $monthly ? $date->addMonth() : $date->addDay()) {
            $bucketDate = $monthly ? $date->startOfMonth() : $date;
            $key = $keyFor($bucketDate->toDateString());
            if (isset($buckets[$key])) continue;
            $buckets[$key] = count($labels);
            $labels[] = $labelFor($bucketDate);
            foreach ($series as &$values) $values[] = 0;
            unset($values);
        }

        foreach ($records as $record) {
            $key = $keyFor($record['schedule_date']);
            if (! isset($buckets[$key])) continue;
            $series[$record['status']][$buckets[$key]]++;
        }
        foreach ($absentDates as $date) {
            $key = $keyFor($date);
            if (isset($buckets[$key])) $series['absent'][$buckets[$key]]++;
        }

        return ['labels' => $labels, 'series' => $series];
    }

    private function periodRange(array $filters): array
    {
        $period = $filters['period'] ?? 'month';
        $today = CarbonImmutable::today(self::TIMEZONE);

        if ($period === 'custom') {
            $from = CarbonImmutable::createFromFormat('!Y-m-d', $filters['from'], self::TIMEZONE);
            $to = CarbonImmutable::createFromFormat('!Y-m-d', $filters['to'], self::TIMEZONE);

            return [$period, $from, $to->addDay()];
        }

        $from = match ($period) {
            'today' => $today,
            'week' => $today->subDays(6),
            'year' => $today->startOfYear(),
            default => $today->startOfMonth(),
        };
        $until = match ($period) {
            'today', 'week' => $today->addDay(),
            'year' => $from->addYear(),
            default => $from->addMonth(),
        };

        return [$period, $from, $until];
    }

    private function scheduleStartAt(EmployeeSchedule $schedule): CarbonImmutable
    {
        return $this->scheduleDateTime($schedule->schedule_date->toDateString(), (string) $schedule->start_time);
    }

    private function scheduleEndAt(EmployeeSchedule $schedule): CarbonImmutable
    {
        $scheduleDate = $schedule->schedule_date->toDateString();
        $start = $this->scheduleStartAt($schedule);
        $end = $this->scheduleDateTime($scheduleDate, substr((string) $schedule->end_time, 0, 8));

        return $end->lessThan($start) ? $end->addDay() : $end;
    }

    private function scheduleDateTime(string $date, string $time): CarbonImmutable
    {
        $time = strlen($time) === 5 ? $time.':00' : $time;

        return CarbonImmutable::createFromFormat('!Y-m-d H:i:s', $date.' '.$time, self::TIMEZONE);
    }

    private function classifyAttendance(Attendance $attendance, EmployeeSchedule $schedule): string
    {
        $graceEnd = $this->scheduleStartAt($schedule)->addMinutes(self::LATE_GRACE_MINUTES);

        return $attendance->clock_in->setTimezone(self::TIMEZONE)->greaterThan($graceEnd)
            ? 'late'
            : 'on_time';
    }

    private function matchAttendancesToSchedules(
        EloquentCollection $attendances,
        EloquentCollection $schedules,
        array $excludedScheduleIds = [],
    ): array {
        $matches = [];
        $ambiguousScheduleIds = $excludedScheduleIds;
        $employees = $attendances->pluck('employee_id')
            ->merge($schedules->pluck('employee_id'))
            ->unique();

        foreach ($employees as $employeeId) {
            $availableAttendances = $attendances
                ->where('employee_id', $employeeId)
                ->keyBy(fn (Attendance $attendance): int => (int) $attendance->getKey());
            $availableSchedules = $schedules
                ->where('employee_id', $employeeId)
                ->reject(fn (EmployeeSchedule $schedule): bool =>
                    in_array((int) $schedule->getKey(), $excludedScheduleIds, true)
                )
                ->keyBy(fn (EmployeeSchedule $schedule): int => (int) $schedule->getKey());

            while ($availableAttendances->isNotEmpty() && $availableSchedules->isNotEmpty()) {
                $attendanceChoices = [];
                foreach ($availableAttendances as $attendanceId => $attendance) {
                    $choices = $availableSchedules->mapWithKeys(fn (EmployeeSchedule $schedule): array => [
                        (int) $schedule->getKey() => abs(
                            $attendance->clock_in->setTimezone(self::TIMEZONE)->getTimestamp()
                            - $this->scheduleStartAt($schedule)->getTimestamp(),
                        ),
                    ])->filter(fn (int $distance, int $scheduleId): bool =>
                        $this->scheduleCanMatchAttendance($attendance, $availableSchedules->get($scheduleId))
                    );
                    $nearest = $this->uniqueNearest($choices);
                    if ($nearest['id'] !== null) {
                        $attendanceChoices[$attendanceId] = $nearest['id'];
                    } else {
                        foreach ($nearest['ties'] as $scheduleId) {
                            $ambiguousScheduleIds[] = $scheduleId;
                        }
                        $availableAttendances->forget($attendanceId);
                    }
                }

                if ($availableAttendances->isEmpty() || $availableSchedules->isEmpty()) {
                    break;
                }

                $scheduleChoices = [];
                foreach ($availableSchedules as $scheduleId => $schedule) {
                    $choices = $availableAttendances->mapWithKeys(fn (Attendance $attendance): array => [
                        (int) $attendance->getKey() => abs(
                            $attendance->clock_in->setTimezone(self::TIMEZONE)->getTimestamp()
                            - $this->scheduleStartAt($schedule)->getTimestamp(),
                        ),
                    ])->filter(fn (int $distance, int $attendanceId): bool =>
                        $this->scheduleCanMatchAttendance($availableAttendances->get($attendanceId), $schedule)
                    );
                    $nearest = $this->uniqueNearest($choices);
                    if ($nearest['id'] !== null) {
                        $scheduleChoices[$scheduleId] = $nearest['id'];
                    } elseif ($nearest['ties'] !== []) {
                        $ambiguousScheduleIds[] = (int) $scheduleId;
                        $availableSchedules->forget($scheduleId);
                    }
                }

                if ($availableSchedules->isEmpty()) {
                    break;
                }

                $newMatches = [];
                foreach ($attendanceChoices as $attendanceId => $scheduleId) {
                    if (($scheduleChoices[$scheduleId] ?? null) === $attendanceId) {
                        $newMatches[$attendanceId] = $scheduleId;
                    }
                }

                if ($newMatches !== []) {
                    foreach ($newMatches as $attendanceId => $scheduleId) {
                        $matches[$attendanceId] = $scheduleId;
                        $availableAttendances->forget($attendanceId);
                        $availableSchedules->forget($scheduleId);
                    }

                    continue;
                }

                break;
            }
        }

        return [
            'matches' => $matches,
            'ambiguous_schedule_ids' => array_values(array_unique($ambiguousScheduleIds)),
        ];
    }

    private function scheduleCanMatchAttendance(Attendance $attendance, EmployeeSchedule $schedule): bool
    {
        $attendanceDate = $attendance->attendance_date->toDateString();
        $scheduleDate = $schedule->schedule_date->toDateString();

        if ($attendanceDate === $scheduleDate) {
            return true;
        }

        $overnightEndDate = $schedule->schedule_date->addDay()->toDateString();
        if ($this->scheduleEndAt($schedule)->toDateString() !== $overnightEndDate || $attendanceDate !== $overnightEndDate) {
            return false;
        }

        return $attendance->clock_in->setTimezone(self::TIMEZONE)->lessThanOrEqualTo($this->scheduleEndAt($schedule));
    }

    private function uniqueNearest(Collection $distances): array
    {
        if ($distances->isEmpty()) {
            return ['id' => null, 'ties' => []];
        }

        $minimum = $distances->min();
        $nearest = $distances->filter(fn (int $distance): bool => $distance === $minimum);

        return $nearest->count() === 1
            ? ['id' => (int) $nearest->keys()->first(), 'ties' => []]
            : ['id' => null, 'ties' => $nearest->keys()->map(fn ($id): int => (int) $id)->all()];
    }

    private function overlappingScheduleIds(EloquentCollection $schedules): array
    {
        $overlapping = [];
        $byEmployee = $schedules->groupBy('employee_id');

        foreach ($byEmployee as $employeeSchedules) {
            $items = $employeeSchedules->values();
            for ($left = 0; $left < $items->count(); $left++) {
                for ($right = $left + 1; $right < $items->count(); $right++) {
                    $first = $items[$left];
                    $second = $items[$right];
                    $firstStart = $this->scheduleStartAt($first)->getTimestamp();
                    $firstEnd = $this->scheduleEndAt($first)->getTimestamp();
                    $secondStart = $this->scheduleStartAt($second)->getTimestamp();
                    $secondEnd = $this->scheduleEndAt($second)->getTimestamp();

                    if ($firstStart < $secondEnd && $secondStart < $firstEnd) {
                        $overlapping[] = (int) $first->getKey();
                        $overlapping[] = (int) $second->getKey();
                    }
                }
            }
        }

        return array_values(array_unique($overlapping));
    }

    private function closedIntervals(): array
    {
        if (! Schema::hasTable('store_status_logs')) {
            return [];
        }

        $logs = DB::table('store_status_logs')->orderBy('changed_at')->get();
        $intervals = [];
        $closedAt = null;
        $effectiveUntil = null;
        $now = CarbonImmutable::now(self::TIMEZONE);

        foreach ($logs as $log) {
            $changedAt = CarbonImmutable::parse($log->changed_at, self::TIMEZONE)->setTimezone(self::TIMEZONE);

            if (! (bool) $log->new_is_open) {
                $closedAt ??= $changedAt;
                $effectiveUntil = $log->effective_until
                    ? CarbonImmutable::parse($log->effective_until, self::TIMEZONE)->setTimezone(self::TIMEZONE)
                    : null;

                continue;
            }

            if ($closedAt) {
                $closedUntil = $effectiveUntil && $effectiveUntil < $changedAt ? $effectiveUntil : $changedAt;
                if ($closedUntil > $closedAt) {
                    $intervals[] = [$closedAt, $closedUntil];
                }
            }

            $closedAt = null;
            $effectiveUntil = null;
        }

        if ($closedAt) {
            $closedUntil = $effectiveUntil && $effectiveUntil < $now ? $effectiveUntil : $now;
            if ($closedUntil > $closedAt) {
                $intervals[] = [$closedAt, $closedUntil];
            }
        }

        return $intervals;
    }

    private function scheduleOverlapsClosure(EmployeeSchedule $schedule, array $closedIntervals): bool
    {
        $start = $this->scheduleStartAt($schedule)->getTimestamp();
        $end = $this->scheduleEndAt($schedule)->getTimestamp();

        foreach ($closedIntervals as [$closedStart, $closedEnd]) {
            if ($closedStart->getTimestamp() < $end && $start < $closedEnd->getTimestamp()) {
                return true;
            }
        }

        return false;
    }

    private function formatRecord(Attendance $attendance, ?EmployeeSchedule $schedule, string $status): array
    {
        $clockIn = $attendance->clock_in->setTimezone(self::TIMEZONE);
        $scheduleStart = $schedule ? $this->scheduleStartAt($schedule) : null;
        $lateDuration = $status === 'late' && $scheduleStart
            ? (int) floor(($clockIn->getTimestamp() - $scheduleStart->getTimestamp()) / 60)
            : null;

        return [
            'id' => (int) $attendance->getKey(),
            'employee_id' => (int) $attendance->employee_id,
            'employee_name' => $attendance->employee?->full_name ?? 'Karyawan tidak tersedia',
            'employee_code' => $attendance->employee?->employee_code,
            'position' => $attendance->employee?->position,
            'schedule_id' => $schedule ? (int) $schedule->getKey() : null,
            'schedule_date' => $schedule?->schedule_date->toDateString() ?? $attendance->attendance_date->toDateString(),
            'scheduled_start_time' => $schedule ? substr((string) $schedule->start_time, 0, 8) : null,
            'scheduled_end_time' => $schedule ? substr((string) $schedule->end_time, 0, 8) : null,
            'shift_name' => $schedule?->shift_name,
            'clock_in' => $clockIn->toIso8601String(),
            'clock_in_sort' => $clockIn->format('Y-m-d H:i:s'),
            'status' => $status,
            'status_label' => $status === 'late' ? 'Terlambat' : 'Tepat Waktu',
            'late_duration_minutes' => $lateDuration,
        ];
    }
}
