<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use JsonException;
use RuntimeException;

class StoreOperationSettingsSeeder extends Seeder
{
    private const DATA_FILE = __DIR__ . '/data/store_operation_settings.json';

    /**
     * Insert the initial singleton settings from JSON.
     * Existing operational settings are never overwritten by this seeder.
     */
    public function run(): void
    {
        $settings = $this->loadSettings();
        $this->validateSettings($settings);

        if (DB::table('store_operation_settings')->where('id', 1)->exists()) {
            return;
        }

        $now = now();
        DB::table('store_operation_settings')->insert($settings + [
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /** @return array<string, mixed> */
    private function loadSettings(): array
    {
        if (!is_file(self::DATA_FILE) || !is_readable(self::DATA_FILE)) {
            throw new RuntimeException('Store settings JSON is missing or unreadable: ' . self::DATA_FILE);
        }

        try {
            $payload = json_decode(
                file_get_contents(self::DATA_FILE),
                true,
                512,
                JSON_THROW_ON_ERROR,
            );
        } catch (JsonException $exception) {
            throw new RuntimeException(
                'Store settings JSON is invalid: ' . $exception->getMessage(),
                previous: $exception,
            );
        }

        $settings = $payload['settings'] ?? null;
        if (!is_array($settings)) {
            throw new RuntimeException('store_operation_settings.json must contain a settings object.');
        }

        return $settings;
    }

    /** @param array<string, mixed> $settings */
    private function validateSettings(array $settings): void
    {
        if (($settings['id'] ?? null) !== 1) {
            throw new RuntimeException('Store operation settings id must be 1.');
        }

        if (!in_array($settings['operation_mode'] ?? null, ['automatic', 'manual'], true)) {
            throw new RuntimeException('operation_mode must be automatic or manual.');
        }

        if (!is_bool($settings['manual_is_open'] ?? null)) {
            throw new RuntimeException('manual_is_open must be boolean.');
        }

        foreach (['open_time', 'close_time'] as $field) {
            $value = $settings[$field] ?? null;
            if (!is_string($value) || !preg_match('/^\d{2}:\d{2}:\d{2}$/', $value)) {
                throw new RuntimeException("{$field} must use HH:MM:SS format.");
            }
        }

        foreach (['force_closed_until', 'force_close_reason', 'force_closed_by_user_id', 'updated_by_user_id'] as $field) {
            if (!array_key_exists($field, $settings)) {
                throw new RuntimeException("Missing '{$field}' in store settings JSON.");
            }
        }

        unset($settings['created_at'], $settings['updated_at']);
    }
}
