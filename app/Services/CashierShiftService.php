<?php

namespace App\Services;

use App\Models\CashierShift;
use App\Models\Employee;
use App\Models\EmployeeSchedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\TransientToken;

class CashierShiftService
{
    private const ELIGIBLE_POSITIONS = ['cashier', 'kasir'];
    private const MAX_PIN_ATTEMPTS = 5;
    private const PIN_DECAY_SECONDS = 60;
    private const MAX_LOGOUT_ATTEMPTS = 5;
    private const LOGOUT_DECAY_SECONDS = 60;
    private const SUPERVISOR_ROLES = ['owner', 'admin'];

    public function __construct(
        private readonly StoreOperationService $storeOperationService,
    ) {
    }

    public function current(): ?CashierShift
    {
        return CashierShift::query()
            ->with(['cashier:id,employee_code,full_name,position', 'schedule'])
            ->where('status', 'open')
            ->latest('id')
            ->first();
    }

    public function open(
        string $pinCode,
        ?int $scheduleId,
        int $startingCash,
        string $rateLimitKey,
    ): CashierShift {
        if (RateLimiter::tooManyAttempts($rateLimitKey, self::MAX_PIN_ATTEMPTS)) {
            $retryAfter = RateLimiter::availableIn($rateLimitKey);

            throw new HttpResponseException(response()->json([
                'success' => false,
                'code' => 'TOO_MANY_PIN_ATTEMPTS',
                'message' => 'Terlalu banyak percobaan PIN. Silakan coba lagi nanti.',
                'retry_after' => $retryAfter,
            ], 429));
        }

        $timezone = config('business.timezone', 'Asia/Jakarta');
        $now = CarbonImmutable::now($timezone);

        $storeStatus = $this->storeOperationService->evaluate($now);
        if (!$storeStatus['is_open']) {
            throw new HttpResponseException(response()->json([
                'success' => false,
                'code' => 'STORE_CLOSED',
                'message' => $storeStatus['reason'] ?? 'Toko sedang tutup.',
            ], 422));
        }

        $matchingEmployees = Employee::query()
            ->where('pin_code', $pinCode)
            ->get();

        if ($matchingEmployees->count() !== 1) {
            $this->recordFailedPinAttempt($rateLimitKey);
            $this->throwInvalidPinResponse();
        }

        /** @var Employee $employee */
        $employee = $matchingEmployees->first();

        if (!$employee->is_active || !$this->isEligibleCashier($employee)) {
            $this->recordFailedPinAttempt($rateLimitKey);
            $this->throwInvalidPinResponse();
        }

        RateLimiter::clear($rateLimitKey);

        $today = $now->toDateString();
        $schedules = EmployeeSchedule::query()
            ->where('employee_id', $employee->id)
            ->whereDate('schedule_date', $today)
            ->orderBy('start_time')
            ->orderBy('id')
            ->get();

        if ($schedules->isEmpty()) {
            throw new HttpResponseException(response()->json([
                'success' => false,
                'code' => 'NO_SCHEDULE_TODAY',
                'message' => 'Karyawan tidak memiliki jadwal kerja hari ini.',
            ], 422));
        }

        $selectedSchedule = $this->resolveSchedule($schedules, $scheduleId);

        try {
            return DB::transaction(function () use ($employee, $selectedSchedule, $startingCash, $now): CashierShift {
                $existingOpenShift = CashierShift::query()
                    ->where('status', 'open')
                    ->lockForUpdate()
                    ->first();

                if ($existingOpenShift) {
                    throw new HttpResponseException(response()->json([
                        'success' => false,
                        'code' => 'ACTIVE_SHIFT_EXISTS',
                        'message' => 'Masih terdapat shift kasir yang aktif.',
                    ], 409));
                }

                $shift = CashierShift::query()->create([
                    'cashier_id' => $employee->id,
                    'employee_schedule_id' => $selectedSchedule->id,
                    'schedule_name_snapshot' => $selectedSchedule->shift_name,
                    'schedule_date' => $selectedSchedule->schedule_date->toDateString(),
                    'scheduled_start_time' => $selectedSchedule->start_time,
                    'scheduled_end_time' => $selectedSchedule->end_time,
                    'start_time' => $now->utc(),
                    'starting_cash' => $startingCash,
                    'total_sales_cash' => 0,
                    'total_sales_qris' => 0,
                    'total_sales_transfer' => 0,
                    'status' => 'open',
                ]);

                return $shift->load(['cashier:id,employee_code,full_name,position', 'schedule']);
            }, 3);
        } catch (QueryException $exception) {
            if ($this->isUniqueConstraintViolation($exception)) {
                throw new HttpResponseException(response()->json([
                    'success' => false,
                    'code' => 'ACTIVE_SHIFT_EXISTS',
                    'message' => 'Masih terdapat shift kasir yang aktif.',
                ], 409));
            }

            throw $exception;
        }
    }

    public function close(?int $endingCash = null): CashierShift
    {
        $timezone = config('business.timezone', 'Asia/Jakarta');
        $now = CarbonImmutable::now($timezone);

        return DB::transaction(function () use ($endingCash, $now): CashierShift {
            $shift = CashierShift::query()
                ->where('status', 'open')
                ->lockForUpdate()
                ->latest('id')
                ->first();

            if (!$shift) {
                throw new HttpResponseException(response()->json([
                    'success' => false,
                    'code' => 'NO_ACTIVE_SHIFT',
                    'message' => 'Tidak ada shift kasir aktif untuk ditutup.',
                ], 409));
            }

            $totals = DB::table('orders')
                ->where('cashier_shift_id', $shift->id)
                ->where('status', 'completed')
                ->where('payment_status', 'paid')
                ->selectRaw("
                    COALESCE(SUM(CASE WHEN payment_method = 'cash' THEN final_amount ELSE 0 END), 0) AS cash_sales,
                    COALESCE(SUM(CASE WHEN payment_method = 'qris' THEN final_amount ELSE 0 END), 0) AS qris_sales,
                    COALESCE(SUM(CASE WHEN payment_method = 'transfer' THEN final_amount ELSE 0 END), 0) AS transfer_sales
                ")
                ->first();

            $cashSales = (int) ($totals->cash_sales ?? 0);
            $qrisSales = (int) ($totals->qris_sales ?? 0);
            $transferSales = (int) ($totals->transfer_sales ?? 0);

            $shift->forceFill([
                'end_time' => $now->utc(),
                'total_sales_cash' => $cashSales,
                'total_sales_qris' => $qrisSales,
                'total_sales_transfer' => $transferSales,
                'ending_cash' => $endingCash ?? ((int) $shift->starting_cash + $cashSales),
                'status' => 'closed',
            ])->save();

            return $shift->refresh()->load(['cashier:id,employee_code,full_name,position', 'schedule']);
        }, 3);
    }

    public function terminalLogout(
        User $cashierUser,
        string $supervisorEmail,
        string $supervisorPassword,
        string $rateLimitKey,
        ?string $ipAddress,
    ): void {
        if (RateLimiter::tooManyAttempts($rateLimitKey, self::MAX_LOGOUT_ATTEMPTS)) {
            $retryAfter = RateLimiter::availableIn($rateLimitKey);

            Log::warning('cashier.terminal.logout', [
                'cashier_user_id' => $cashierUser->id,
                'verifier_user_id' => null,
                'device_name' => $cashierUser->currentAccessToken()?->name,
                'ip_address' => $ipAddress,
                'result' => 'rate_limited',
                'timestamp' => CarbonImmutable::now(config('business.timezone', 'Asia/Jakarta'))->toIso8601String(),
            ]);

            throw new HttpResponseException(response()->json([
                'success' => false,
                'code' => 'TOO_MANY_LOGOUT_ATTEMPTS',
                'message' => 'Terlalu banyak percobaan verifikasi. Silakan coba lagi nanti.',
                'retry_after' => $retryAfter,
            ], 429));
        }

        $normalizedEmail = mb_strtolower(trim($supervisorEmail));
        $verifier = User::query()
            ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
            ->first();

        if (
            !$verifier
            || !Hash::check($supervisorPassword, (string) $verifier->password)
            || !in_array($verifier->role, self::SUPERVISOR_ROLES, true)
        ) {
            RateLimiter::hit($rateLimitKey, self::LOGOUT_DECAY_SECONDS);

            Log::warning('cashier.terminal.logout', [
                'cashier_user_id' => $cashierUser->id,
                'verifier_user_id' => $verifier?->id,
                'device_name' => $cashierUser->currentAccessToken()?->name,
                'ip_address' => $ipAddress,
                'result' => 'invalid_credentials',
                'timestamp' => CarbonImmutable::now(config('business.timezone', 'Asia/Jakarta'))->toIso8601String(),
            ]);

            throw new HttpResponseException(response()->json([
                'success' => false,
                'code' => 'INVALID_SUPERVISOR_CREDENTIALS',
                'message' => 'Email atau password Owner/Admin tidak valid.',
            ], 422));
        }

        RateLimiter::clear($rateLimitKey);

        DB::transaction(function () use ($cashierUser, $verifier, $ipAddress): void {
            $hasActiveShift = CashierShift::query()
                ->where('status', 'open')
                ->lockForUpdate()
                ->exists();

            if ($hasActiveShift) {
                Log::warning('cashier.terminal.logout', [
                    'cashier_user_id' => $cashierUser->id,
                    'verifier_user_id' => $verifier->id,
                    'device_name' => $cashierUser->currentAccessToken()?->name,
                    'ip_address' => $ipAddress,
                    'result' => 'blocked_active_shift',
                    'timestamp' => CarbonImmutable::now(config('business.timezone', 'Asia/Jakarta'))->toIso8601String(),
                ]);

                throw new HttpResponseException(response()->json([
                    'success' => false,
                    'code' => 'ACTIVE_SHIFT_EXISTS',
                    'message' => 'Masih terdapat shift kasir yang aktif. Tutup shift terlebih dahulu sebelum logout terminal.',
                ], 409));
            }

            $token = $cashierUser->currentAccessToken();
            $deviceName = $token?->name;

            if ($token && !($token instanceof TransientToken)) {
                $token->delete();
            }

            Log::info('cashier.terminal.logout', [
                'cashier_user_id' => $cashierUser->id,
                'verifier_user_id' => $verifier->id,
                'verifier_role' => $verifier->role,
                'device_name' => $deviceName,
                'ip_address' => $ipAddress,
                'result' => 'success',
                'timestamp' => CarbonImmutable::now(config('business.timezone', 'Asia/Jakarta'))->toIso8601String(),
            ]);
        }, 3);
    }

    private function isEligibleCashier(Employee $employee): bool
    {
        return in_array(mb_strtolower(trim((string) $employee->position)), self::ELIGIBLE_POSITIONS, true);
    }

    /**
     * @param \Illuminate\Support\Collection<int, EmployeeSchedule> $schedules
     */
    private function resolveSchedule($schedules, ?int $scheduleId): EmployeeSchedule
    {
        if ($schedules->count() === 1) {
            $onlySchedule = $schedules->first();

            if ($scheduleId !== null && (int) $onlySchedule->id !== $scheduleId) {
                throw new HttpResponseException(response()->json([
                    'success' => false,
                    'code' => 'INVALID_SCHEDULE_SELECTION',
                    'message' => 'Jadwal yang dipilih tidak sesuai dengan jadwal karyawan hari ini.',
                ], 422));
            }

            return $onlySchedule;
        }

        if ($scheduleId !== null) {
            $matched = $schedules->firstWhere('id', $scheduleId);
            if (!$matched) {
                throw new HttpResponseException(response()->json([
                    'success' => false,
                    'code' => 'INVALID_SCHEDULE_SELECTION',
                    'message' => 'Jadwal yang dipilih tidak sesuai dengan jadwal karyawan hari ini.',
                ], 422));
            }

            return $matched;
        }

        throw new HttpResponseException(response()->json([
            'success' => false,
            'code' => 'AMBIGUOUS_SCHEDULE',
            'message' => 'Terdapat beberapa jadwal hari ini. Silakan pilih jadwal yang akan digunakan.',
            'data' => [
                'schedules' => $schedules->map(fn (EmployeeSchedule $schedule): array => [
                    'id' => $schedule->id,
                    'shift_name' => $schedule->shift_name,
                    'schedule_date' => $schedule->schedule_date->toDateString(),
                    'start_time' => $schedule->start_time,
                    'end_time' => $schedule->end_time,
                ])->values(),
            ],
        ], 409));
    }

    private function recordFailedPinAttempt(string $rateLimitKey): void
    {
        RateLimiter::hit($rateLimitKey, self::PIN_DECAY_SECONDS);
    }

    private function throwInvalidPinResponse(): never
    {
        throw new HttpResponseException(response()->json([
            'success' => false,
            'code' => 'INVALID_CASHIER_PIN',
            'message' => 'PIN kasir tidak valid atau operator tidak memenuhi syarat.',
        ], 422));
    }

    private function isUniqueConstraintViolation(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());

        return in_array($sqlState, ['23505', '23000'], true);
    }
}

