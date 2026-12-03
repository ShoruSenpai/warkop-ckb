<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\EmployeeScheduleIndexRequest;
use App\Http\Requests\EmployeeScheduleStoreRequest;
use App\Http\Requests\EmployeeScheduleUpdateRequest;
use App\Http\Resources\EmployeeScheduleResource;
use App\Models\Employee;
use App\Models\EmployeeSchedule;
use App\Services\EmployeeScheduleIntervalService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EmployeeScheduleController extends Controller
{
    private const TIMEZONE = 'Asia/Jakarta';

    public function index(EmployeeScheduleIndexRequest $request)
    {
        $filters = $request->validated();
        $previousDate = CarbonImmutable::createFromFormat(
            '!Y-m-d',
            $filters['from'],
            self::TIMEZONE,
        )->subDay()->toDateString();
        $query = EmployeeSchedule::query()
            ->with('employee')
            ->where(function (Builder $dates) use ($filters, $previousDate): void {
                $dates->whereBetween('schedule_date', [$filters['from'], $filters['to']])
                    ->orWhere(function (Builder $carryover) use ($previousDate): void {
                        $carryover->where('schedule_date', $previousDate)
                            ->whereColumn('end_time', '<', 'start_time')
                            ->where('end_time', '>', '00:00:00');
                    });
            })
            ->orderBy('schedule_date')
            ->orderBy('start_time')
            ->orderBy('id');

        if (!empty($filters['position'])) {
            $query->whereHas('employee', fn (Builder $employee) =>
                $employee->where('position', $filters['position'])
            );
        }

        if (!empty($filters['q'])) {
            $search = mb_strtolower(trim($filters['q']));
            $query->whereHas('employee', fn (Builder $employee) => $employee->where(
                fn (Builder $terms) => $terms
                    ->whereRaw('LOWER(full_name) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(employee_code) LIKE ?', ["%{$search}%"]),
            ));
        }

        return EmployeeScheduleResource::collection($query->get())
            ->additional(['success' => true]);
    }

    public function show(int $schedule)
    {
        $record = EmployeeSchedule::query()->with('employee')->findOrFail($schedule);

        return (new EmployeeScheduleResource($record))->additional(['success' => true]);
    }

    public function employees(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'is_active' => ['sometimes', 'boolean'],
            'include_id' => ['sometimes', 'integer', 'exists:employees,id'],
        ]);
        $activeOnly = !array_key_exists('is_active', $filters) || (bool) $filters['is_active'];

        $employees = Employee::query()
            ->when($activeOnly, function (Builder $query) use ($filters): void {
                $query->where(function (Builder $active) use ($filters): void {
                    $active->where('is_active', true);

                    if (isset($filters['include_id'])) {
                        $active->orWhereKey($filters['include_id']);
                    }
                });
            })
            ->orderBy('full_name')
            ->get(['id', 'employee_code', 'full_name', 'position', 'is_active'])
            ->map(fn (Employee $employee): array => [
                'id' => $employee->id,
                'employee_code' => $employee->employee_code,
                'full_name' => $employee->full_name,
                'position' => $employee->position,
                'is_active' => (bool) $employee->is_active,
            ]);

        return response()->json([
            'success' => true,
            'data' => $employees,
        ]);
    }

    public function store(
        EmployeeScheduleStoreRequest $request,
        EmployeeScheduleIntervalService $intervals,
    ) {
        $data = $request->validated();

        $schedule = DB::transaction(function () use ($data, $intervals): EmployeeSchedule {
            $employee = Employee::query()
                ->active()
                ->whereKey($data['employee_id'])
                ->lockForUpdate()
                ->first();

            if (!$employee) {
                throw ValidationException::withMessages(['employee_id' => 'Pilih karyawan aktif.']);
            }

            $this->rejectOverlap($intervals, $data);

            $schedule = EmployeeSchedule::query()->create($data);

            return $schedule->load('employee');
        });

        return (new EmployeeScheduleResource($schedule))
            ->additional(['success' => true, 'message' => 'Jadwal berhasil dibuat.'])
            ->response()
            ->setStatusCode(201);
    }

    public function update(
        EmployeeScheduleUpdateRequest $request,
        int $schedule,
        EmployeeScheduleIntervalService $intervals,
    ) {
        $data = $request->validated();

        $record = DB::transaction(function () use ($schedule, $data, $intervals): EmployeeSchedule {
            $record = EmployeeSchedule::query()->lockForUpdate()->findOrFail($schedule);
            $this->ensureManageable($record);

            $employeeIds = collect([$record->employee_id, $data['employee_id']])
                ->map(fn ($id): int => (int) $id)
                ->unique()
                ->sort()
                ->values();
            $employees = Employee::query()
                ->whereIn('id', $employeeIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy(fn (Employee $employee): int => (int) $employee->id);
            $newEmployee = $employees->get((int) $data['employee_id']);

            if (!$newEmployee) {
                throw ValidationException::withMessages(['employee_id' => 'Karyawan tidak ditemukan.']);
            }

            if (!$newEmployee->is_active && (int) $newEmployee->id !== (int) $record->employee_id) {
                throw ValidationException::withMessages(['employee_id' => 'Pilih karyawan aktif.']);
            }

            $this->rejectOverlap($intervals, $data, (int) $record->id);
            $record->fill($data)->save();

            return $record->load('employee');
        });

        return (new EmployeeScheduleResource($record))
            ->additional(['success' => true, 'message' => 'Jadwal berhasil diperbarui.']);
    }

    public function destroy(int $schedule): JsonResponse
    {
        DB::transaction(function () use ($schedule): void {
            $record = EmployeeSchedule::query()->lockForUpdate()->findOrFail($schedule);
            $this->ensureManageable($record);

            Employee::query()
                ->whereKey($record->employee_id)
                ->lockForUpdate()
                ->firstOrFail();

            $attendanceExists = DB::table('attendances')
                ->whereDate('attendance_date', $record->schedule_date->toDateString())
                ->where(function ($query) use ($record): void {
                    $query->where('employee_id', $record->employee_id)
                        ->orWhere('replacement_for_id', $record->employee_id);
                })
                ->exists();

            if ($attendanceExists) {
                throw new HttpResponseException(response()->json([
                    'success' => false,
                    'code' => 'SCHEDULE_ATTENDANCE_EXISTS',
                    'message' => 'Jadwal memiliki data presensi terkait dan tidak dapat dihapus.',
                ], 409));
            }

            $record->delete();
        });

        return response()->json([
            'success' => true,
            'message' => 'Jadwal berhasil dihapus.',
        ]);
    }

    private function rejectOverlap(
        EmployeeScheduleIntervalService $intervals,
        array $data,
        ?int $ignoreId = null,
    ): void {
        if ($intervals->hasOverlap(
            (int) $data['employee_id'],
            $data['schedule_date'],
            $data['start_time'],
            $data['end_time'],
            $ignoreId,
        )) {
            throw ValidationException::withMessages([
                'start_time' => 'Jadwal bertumpang tindih dengan jadwal karyawan yang sudah ada.',
            ]);
        }
    }

    private function ensureManageable(EmployeeSchedule $schedule): void
    {
        $today = CarbonImmutable::now(self::TIMEZONE)->toDateString();

        if ($schedule->schedule_date->toDateString() < $today) {
            throw new HttpResponseException(response()->json([
                'success' => false,
                'code' => 'SCHEDULE_PAST_IMMUTABLE',
                'message' => 'Jadwal yang sudah lewat tidak dapat diubah atau dihapus.',
            ], 409));
        }
    }
}
