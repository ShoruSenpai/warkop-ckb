<?php

namespace App\Services;

use App\Models\StoreOperationSetting;
use Carbon\CarbonImmutable;

class StoreOperationService
{
    private const TIMEZONE = 'Asia/Jakarta';

    /**
     * Evaluate whether the store is currently open for cashier operations.
     *
     * @return array{
     *   is_open: bool,
     *   operational_status: string,
     *   operation_mode: string|null,
     *   reason: string|null,
     *   force_closed_until: string|null,
     *   open_time: string|null,
     *   close_time: string|null,
     *   evaluated_at: string
     * }
     */
    public function evaluate(?CarbonImmutable $now = null): array
    {
        $timezone = config('business.timezone', self::TIMEZONE);
        $now = ($now ?? CarbonImmutable::now($timezone))->setTimezone($timezone);

        $setting = StoreOperationSetting::query()->find(1);

        if (!$setting) {
            return [
                'is_open' => false,
                'operational_status' => 'unconfigured',
                'operation_mode' => null,
                'reason' => 'Pengaturan operasional toko belum dikonfigurasi.',
                'force_closed_until' => null,
                'open_time' => null,
                'close_time' => null,
                'evaluated_at' => $now->toIso8601String(),
            ];
        }

        $openTime = substr((string) $setting->open_time, 0, 8);
        $closeTime = substr((string) $setting->close_time, 0, 8);

        if ($setting->force_closed_until !== null && $now->lessThan($setting->force_closed_until)) {
            return [
                'is_open' => false,
                'operational_status' => 'force_closed',
                'operation_mode' => $setting->operation_mode,
                'reason' => $setting->force_close_reason ?: 'Toko sedang ditutup sementara.',
                'force_closed_until' => $setting->force_closed_until->setTimezone($timezone)->toIso8601String(),
                'open_time' => $openTime,
                'close_time' => $closeTime,
                'evaluated_at' => $now->toIso8601String(),
            ];
        }

        if ($setting->operation_mode === 'manual') {
            $isOpen = (bool) $setting->manual_is_open;

            return [
                'is_open' => $isOpen,
                'operational_status' => $isOpen ? 'open' : 'closed',
                'operation_mode' => 'manual',
                'reason' => $isOpen ? null : 'Toko sedang tutup secara manual.',
                'force_closed_until' => null,
                'open_time' => $openTime,
                'close_time' => $closeTime,
                'evaluated_at' => $now->toIso8601String(),
            ];
        }

        $currentTime = $now->format('H:i:s');
        $isWithinHours = $openTime <= $closeTime
            ? ($currentTime >= $openTime && $currentTime <= $closeTime)
            : ($currentTime >= $openTime || $currentTime <= $closeTime);

        return [
            'is_open' => $isWithinHours,
            'operational_status' => $isWithinHours ? 'open' : 'closed',
            'operation_mode' => 'automatic',
            'reason' => $isWithinHours ? null : 'Toko sedang di luar jam operasional.',
            'force_closed_until' => null,
            'open_time' => $openTime,
            'close_time' => $closeTime,
            'evaluated_at' => $now->toIso8601String(),
        ];
    }
}
