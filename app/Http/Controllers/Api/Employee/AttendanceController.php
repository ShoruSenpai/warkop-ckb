<?php

namespace App\Http\Controllers\Api\Employee;

use App\Http\Controllers\Controller;
use App\Exceptions\AttendanceImageUploadException;
use App\Http\Requests\Employee\AttendanceIndexRequest;
use App\Http\Requests\Employee\CheckInRequest;
use App\Http\Resources\Employee\AttendanceResource;
use App\Models\Attendance;
use App\Models\Employee;
use App\Services\R2ImageCleanupService;
use App\Services\R2ImageService;
use App\Services\AttendanceGeofenceService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class AttendanceController extends Controller
{
    public function today(Request $request): AnonymousResourceCollection
    {
        $employee = $this->activeEmployee($request);
        $today = CarbonImmutable::now("Asia/Jakarta")->toDateString();
        $records = $employee->attendances()
            ->with("employee")
            ->whereDate("attendance_date", $today)
            ->orderByDesc("clock_in")
            ->get();

        return AttendanceResource::collection($records)->additional(["success" => true]);
    }

    public function index(AttendanceIndexRequest $request): AnonymousResourceCollection
    {
        $employee = $this->activeEmployee($request);
        $filters = $request->validated();
        $query = $employee->attendances()
            ->with("employee")
            ->orderByDesc("attendance_date")
            ->orderByDesc("clock_in");

        if (isset($filters["from"])) {
            $query->where("attendance_date", ">=", $filters["from"]);
        }

        if (isset($filters["to"])) {
            $query->where("attendance_date", "<=", $filters["to"]);
        }

        $records = $query->paginate($filters["per_page"] ?? 15)->withQueryString();

        return AttendanceResource::collection($records)->additional(["success" => true]);
    }

    public function show(Request $request, string $attendance): AttendanceResource
    {
        $record = $this->activeEmployee($request)
            ->attendances()
            ->with("employee")
            ->findOrFail($attendance);

        return (new AttendanceResource($record))->additional(["success" => true]);
    }

    public function selfie(Attendance $attendance): StreamedResponse
    {
        abort_if(blank($attendance->selfie_image_url), 404);
        abort_unless(Storage::disk("r2")->exists($attendance->selfie_image_url), 404);

        return Storage::disk("r2")->response(
            $attendance->selfie_image_url,
            headers: ["Cache-Control" => "private, max-age=1800"],
        );
    }

    public function checkIn(
        CheckInRequest $request,
        R2ImageService $imageService,
        R2ImageCleanupService $cleanupService,
        AttendanceGeofenceService $geofenceService,
    ): JsonResponse|AttendanceResource {
        $employee = $this->activeEmployee($request);
        $latitude = (float) $request->validated("latitude");
        $longitude = (float) $request->validated("longitude");
        $geofence = $geofenceService->check($latitude, $longitude);

        if (!$geofence->configured) {
            return response()->json([
                "success" => false,
                "code" => "ATTENDANCE_GEOFENCE_NOT_CONFIGURED",
                "message" => "Lokasi presensi belum dapat diverifikasi. Silakan hubungi administrator.",
            ], 503);
        }

        if (!$geofence->validCoordinates) {
            throw ValidationException::withMessages([
                "latitude" => "The provided coordinates are invalid.",
                "longitude" => "The provided coordinates are invalid.",
            ]);
        }

        if (!$geofence->inside) {
            return response()->json([
                "success" => false,
                "code" => "ATTENDANCE_OUTSIDE_GEOFENCE",
                "message" => "Kamu berada di luar area presensi Warkop Cak Kebo. Dekati lokasi usaha lalu coba lagi.",
            ], 422);
        }

        $clockIn = CarbonImmutable::now("Asia/Jakarta");
        $window = $this->currentScheduleWindow($employee, $clockIn);

        if ($window === null) {
            return response()->json([
                "success" => false,
                "code" => "NO_ACTIVE_SCHEDULE",
                "message" => "Tidak ada jadwal presensi aktif saat ini.",
            ], 422);
        }

        $alreadyCheckedInCurrent = $employee->attendances()
            ->where("clock_in", ">=", $window["start"])
            ->where("clock_in", "<", $window["end"])
            ->exists();

        if ($alreadyCheckedInCurrent) {
            return $this->openAttendanceConflict();
        }

        $operationId = (string) Str::uuid();

        try {
            $imagePath = $imageService->uploadAttendanceImage(
                $request->file("selfie_image"),
                $employee->employee_code,
                $clockIn,
                $latitude,
                $longitude,
                $operationId,
            );
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (AttendanceImageUploadException $exception) {
            Log::error("Attendance image upload failed.", [
                "operation_id" => $operationId,
                "employee_id" => $employee->getKey(),
                "exception" => $exception::class,
            ]);

            return response()->json([
                "success" => false,
                "code" => "ATTENDANCE_IMAGE_UPLOAD_FAILED",
                "message" => "Foto presensi belum dapat diunggah. Silakan coba kembali.",
            ], 503);
        } catch (Throwable $exception) {
            Log::error("Attendance image processing failed.", [
                "operation_id" => $operationId,
                "employee_id" => $employee->getKey(),
                "exception" => $exception::class,
            ]);

            return response()->json([
                "success" => false,
                "code" => "ATTENDANCE_SAVE_FAILED",
                "message" => "Presensi belum berhasil disimpan. Silakan coba kembali.",
            ], 500);
        }

        try {
            $result = DB::transaction(function () use ($request, $employee, $clockIn, $window, $imagePath) {
                $lockedEmployee = Employee::query()
                    ->whereKey($employee->getKey())
                    ->lockForUpdate()
                    ->first();

                if (
                    !$lockedEmployee ||
                    (int) $lockedEmployee->user_id !== (int) $request->user()->getKey() ||
                    !$lockedEmployee->is_active
                ) {
                    return ["status" => 403];
                }

                $alreadyCheckedInCurrent = $lockedEmployee->attendances()
                    ->where("clock_in", ">=", $window["start"])
                    ->where("clock_in", "<", $window["end"])
                    ->orderBy("clock_in")
                    ->lockForUpdate()
                    ->first();

                if ($alreadyCheckedInCurrent) {
                    return ["status" => 409];
                }

                $record = $lockedEmployee->attendances()->create([
                    "attendance_type" => "regular",
                    "attendance_date" => $clockIn->toDateString(),
                    "clock_in" => $clockIn,
                    "latitude" => $request->validated("latitude"),
                    "longitude" => $request->validated("longitude"),
                    "selfie_image_url" => $imagePath,
                    "status" => "present",
                    "is_verified_by_admin" => false,
                ]);

                return ["record" => $record];
            }, attempts: 3);
        } catch (Throwable $exception) {
            Log::error("Attendance record persistence failed after image upload.", [
                "operation_id" => $operationId,
                "employee_id" => $employee->getKey(),
                "exception" => $exception::class,
            ]);

            try {
                $cleanupService->deleteOrQueue($imagePath, $operationId);
            } catch (Throwable $cleanupException) {
                Log::critical("Attendance image cleanup could not be completed or queued.", [
                    "operation_id" => $operationId,
                    "employee_id" => $employee->getKey(),
                    "object_key" => $imagePath,
                    "exception" => $cleanupException::class,
                ]);
            }

            return response()->json([
                "success" => false,
                "code" => "ATTENDANCE_SAVE_FAILED",
                "message" => "Presensi belum berhasil disimpan. Silakan coba kembali.",
            ], $this->isTransientDatabaseFailure($exception) ? 503 : 500);
        }

        if (isset($result["status"])) {
            $cleanupService->deleteOrQueue($imagePath, $operationId);

            if ($result["status"] === 409) {
                return $this->openAttendanceConflict();
            }

            return response()->json([
                "success" => false,
                "code" => "FORBIDDEN",
                "message" => "Employee account is not active.",
            ], 403);
        }

        $record = $result["record"]->load("employee");

        return (new AttendanceResource($record))
            ->additional(["success" => true])
            ->response()
            ->setStatusCode(201);
    }

    public function checkOut(Request $request): JsonResponse|AttendanceResource
    {
        $employee = $this->activeEmployee($request);

        try {
            $record = DB::transaction(function () use ($request, $employee): ?Attendance {
                $lockedEmployee = Employee::query()
                    ->whereKey($employee->getKey())
                    ->lockForUpdate()
                    ->first();

                if (
                    !$lockedEmployee ||
                    (int) $lockedEmployee->user_id !== (int) $request->user()->getKey() ||
                    !$lockedEmployee->is_active
                ) {
                    abort(403, "Employee account is not active.");
                }

                $now = CarbonImmutable::now("Asia/Jakarta");
                $window = $this->currentScheduleWindow($lockedEmployee, $now);

                $record = $lockedEmployee->attendances()
                    ->whereNull("clock_out")
                    ->when(
                        $window !== null,
                        fn ($q) => $q
                            ->where("clock_in", ">=", $window["start"])
                            ->where("clock_in", "<", $window["end"]),
                    )
                    ->orderByDesc("clock_in")
                    ->lockForUpdate()
                    ->first();

                if (!$record || $record->clock_out !== null) {
                    return null;
                }

                $record->clock_out = $now;
                $record->save();

                return $record->load("employee");
            }, attempts: 3);
        } catch (HttpExceptionInterface $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::error("Attendance check-out persistence failed.", [
                "employee_id" => $employee->getKey(),
                "exception" => $exception::class,
            ]);

            return response()->json([
                "success" => false,
                "code" => "ATTENDANCE_SAVE_FAILED",
                "message" => "Presensi belum berhasil disimpan. Silakan coba kembali.",
            ], $this->isTransientDatabaseFailure($exception) ? 503 : 500);
        }

        if (!$record) {
            return response()->json([
                "success" => false,
                "code" => "NO_OPEN_ATTENDANCE",
                "message" => "Tidak ada presensi terbuka untuk ditutup.",
            ], 409);
        }

        return (new AttendanceResource($record))->additional(["success" => true]);
    }

    private function currentScheduleWindow(Employee $employee, CarbonImmutable $now): ?array
    {
        $tz = "Asia/Jakarta";
        $today = $now->setTimezone($tz)->toDateString();
        $yesterday = $now->setTimezone($tz)->subDay()->toDateString();

        $schedules = $employee->schedules()
            ->whereIn("schedule_date", [$yesterday, $today])
            ->orderBy("schedule_date")
            ->orderBy("start_time")
            ->get();

        foreach ($schedules as $schedule) {
            $date = $schedule->schedule_date->toDateString();
            $startRaw = (string) $schedule->start_time;
            $endRaw = (string) $schedule->end_time;
            $startStr = strlen($startRaw) === 5 ? "$startRaw:00" : substr($startRaw, 0, 8);
            $endStr = strlen($endRaw) === 5 ? "$endRaw:00" : substr($endRaw, 0, 8);

            $start = CarbonImmutable::createFromFormat("!Y-m-d H:i:s", "$date $startStr", $tz);
            $endDate = $endStr <= $startStr
                ? CarbonImmutable::createFromFormat("!Y-m-d", $date, $tz)->addDay()->toDateString()
                : $date;
            $end = CarbonImmutable::createFromFormat("!Y-m-d H:i:s", "$endDate $endStr", $tz);

            if ($now->greaterThanOrEqualTo($start) && $now->lessThan($end)) {
                return ["schedule" => $schedule, "start" => $start, "end" => $end];
            }
        }

        return null;
    }

    private function activeEmployee(Request $request): Employee
    {
        $employee = Employee::query()
            ->where("user_id", $request->user()->getKey())
            ->firstOrFail();

        abort_unless($employee->is_active, 403, "Employee account is not active.");

        return $employee;
    }

    private function openAttendanceConflict(): JsonResponse
    {
        return response()->json([
            "success" => false,
            "code" => "ATTENDANCE_ALREADY_OPEN",
            "message" => "Masih ada presensi terbuka untuk akun ini.",
        ], 409);
    }

    private function isTransientDatabaseFailure(Throwable $exception): bool
    {
        for ($current = $exception; $current; $current = $current->getPrevious()) {
            if (!$current instanceof \PDOException) {
                continue;
            }

            $sqlState = (string) $current->getCode();
            $errorInfo = $current->errorInfo ?? null;
            if (is_array($errorInfo) && isset($errorInfo[0])) {
                $sqlState = (string) $errorInfo[0];
            }

            if (
                str_starts_with($sqlState, "08") ||
                str_starts_with($sqlState, "40") ||
                in_array($sqlState, ["53300", "57P01", "57P03"], true)
            ) {
                return true;
            }
        }

        return false;
    }
}
