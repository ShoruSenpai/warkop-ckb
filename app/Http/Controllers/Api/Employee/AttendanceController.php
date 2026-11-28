<?php

namespace App\Http\Controllers\Api\Employee;

use App\Http\Controllers\Controller;
use App\Http\Requests\Employee\AttendanceIndexRequest;
use App\Http\Requests\Employee\CheckInRequest;
use App\Http\Resources\Employee\AttendanceResource;
use App\Models\Attendance;
use App\Models\Employee;
use App\Services\R2ImageCleanupService;
use App\Services\R2ImageService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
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

    public function checkIn(
        CheckInRequest $request,
        R2ImageService $imageService,
        R2ImageCleanupService $cleanupService,
    ): JsonResponse|AttendanceResource {
        $employee = $this->activeEmployee($request);

        if ($employee->attendances()->whereNull("clock_out")->exists()) {
            return $this->openAttendanceConflict();
        }

        $clockIn = CarbonImmutable::now("Asia/Jakarta");
        $operationId = (string) Str::uuid();

        try {
            $imagePath = $imageService->uploadAttendanceImage(
                $request->file("selfie_image"),
                $employee->employee_code,
                $clockIn,
                (float) $request->validated("latitude"),
                (float) $request->validated("longitude"),
                $operationId,
            );
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::error("Attendance selfie upload failed.", [
                "operation_id" => $operationId,
                "employee_id" => $employee->getKey(),
                "exception" => $exception::class,
            ]);

            return response()->json([
                "success" => false,
                "code" => "SELFIE_UPLOAD_FAILED",
                "message" => "Attendance photo could not be uploaded.",
            ], 503);
        }

        try {
            $result = DB::transaction(function () use ($request, $employee, $clockIn, $imagePath) {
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

                $openAttendance = $lockedEmployee->attendances()
                    ->whereNull("clock_out")
                    ->orderBy("clock_in")
                    ->lockForUpdate()
                    ->first();

                if ($openAttendance) {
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
            $cleanupService->deleteOrQueue($imagePath, $operationId);
            throw $exception;
        }

        if (isset($result["status"])) {
            $cleanupService->deleteOrQueue($imagePath, $operationId);

            if ($result["status"] === 409) {
                return $this->openAttendanceConflict();
            }

            return response()->json([
                "success" => false,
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

            $record = $lockedEmployee->attendances()
                ->whereNull("clock_out")
                ->orderByDesc("clock_in")
                ->lockForUpdate()
                ->first();

            if (!$record || $record->clock_out !== null) {
                return null;
            }

            $record->clock_out = CarbonImmutable::now("Asia/Jakarta");
            $record->save();

            return $record->load("employee");
        }, attempts: 3);

        if (!$record) {
            return response()->json([
                "success" => false,
                "code" => "NO_OPEN_ATTENDANCE",
                "message" => "Tidak ada presensi terbuka untuk ditutup.",
            ], 409);
        }

        return (new AttendanceResource($record))->additional(["success" => true]);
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
            "code" => "OPEN_ATTENDANCE_EXISTS",
            "message" => "Masih ada presensi terbuka untuk akun ini.",
        ], 409);
    }
}
