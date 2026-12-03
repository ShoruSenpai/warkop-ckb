<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use JsonException;
use RuntimeException;

class UserRoleSeeder extends Seeder
{
    private const DATA_PATH = 'database/seeders/data';

    private const VALID_ROLES = [
        'owner',
        'admin',
        'employee',
        'cashier',
    ];

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException(
                'UserRoleSeeder is for development/testing only.'
            );
        }

        $users = $this->loadJson('users.json', 'users');
        $employees = $this->loadJson('employees.json', 'employees');

        $this->validateDefinitions($users, $employees);

        DB::transaction(function () use ($users, $employees): void {
            $userIds = [];

            // Seed authentication accounts first.
            foreach ($users as $definition) {
                $userIds[$definition['key']] = $this->upsertUser(
                    $definition
                );
            }

            // Seed employee profiles using the resolved user IDs.
            foreach ($employees as $definition) {
                $this->upsertEmployee($definition, $userIds);
            }
        });
    }

    private function loadJson(string $file, string $rootKey): array
    {
        $path = database_path(
            'seeders/data/' . $file
        );

        if (!is_file($path)) {
            throw new RuntimeException(
                "Seeder data file not found: {$path}"
            );
        }

        try {
            $content = file_get_contents($path);

            if ($content === false) {
                throw new RuntimeException(
                    "Unable to read seeder data file: {$file}"
                );
            }

            $data = json_decode(
                $content,
                true,
                512,
                JSON_THROW_ON_ERROR
            );
        } catch (JsonException $e) {
            throw new RuntimeException(
                "Invalid JSON in {$file}: {$e->getMessage()}",
                previous: $e
            );
        }

        if (
            !is_array($data) ||
            !isset($data[$rootKey]) ||
            !is_array($data[$rootKey])
        ) {
            throw new RuntimeException(
                "Invalid JSON structure in {$file}."
            );
        }

        return $data[$rootKey];
    }

    private function validateDefinitions(
        array $users,
        array $employees
    ): void {
        $this->assertUnique($users, 'key', 'User key');
        $this->assertUnique($users, 'email', 'User email');
        $this->assertUnique($users, 'username', 'Username');

        $this->assertUnique(
            $employees,
            'employee_code',
            'Employee code'
        );

        $linkedUserKeys = [];

        foreach ($users as $user) {
            foreach (['key', 'username', 'email', 'role'] as $field) {
                if (
                    !isset($user[$field]) ||
                    !is_string($user[$field]) ||
                    trim($user[$field]) === ''
                ) {
                    throw new RuntimeException(
                        "Invalid user definition: missing {$field}."
                    );
                }
            }

            if (!in_array($user['role'], self::VALID_ROLES, true)) {
                throw new RuntimeException(
                    "Unsupported role: {$user['role']}."
                );
            }
        }

        foreach ($employees as $employee) {
            foreach (
                ['employee_code', 'full_name', 'position']
                as $field
            ) {
                if (
                    !isset($employee[$field]) ||
                    !is_string($employee[$field]) ||
                    trim($employee[$field]) === ''
                ) {
                    throw new RuntimeException(
                        "Invalid employee definition: missing {$field}."
                    );
                }
            }

            if (!array_key_exists('user_key', $employee)) {
                throw new RuntimeException(
                    "Employee {$employee['employee_code']} must define user_key."
                );
            }

            $userKey = $employee['user_key'];

            if ($userKey !== null) {
                if (!is_string($userKey) || trim($userKey) === '') {
                    throw new RuntimeException(
                        'Employee user_key must be a non-empty string or null.'
                    );
                }

                if (in_array($userKey, $linkedUserKeys, true)) {
                    throw new RuntimeException(
                        "User key {$userKey} is linked to multiple employees."
                    );
                }

                $linkedUserKeys[] = $userKey;
            }

            if (!isset($employee['is_active']) ||
                !is_bool($employee['is_active'])) {
                throw new RuntimeException(
                    "Invalid is_active for {$employee['employee_code']}."
                );
            }
        }

        $userKeys = array_column($users, 'key');

        foreach ($linkedUserKeys as $userKey) {
            if (!in_array($userKey, $userKeys, true)) {
                throw new RuntimeException(
                    "Employee references unknown user key: {$userKey}."
                );
            }
        }
    }

    private function assertUnique(
        array $rows,
        string $field,
        string $label
    ): void {
        $seen = [];

        foreach ($rows as $row) {
            $value = $row[$field] ?? null;

            if (!is_string($value) || trim($value) === '') {
                throw new RuntimeException(
                    "{$label} cannot be empty."
                );
            }

            $normalized = mb_strtolower(trim($value));

            if (isset($seen[$normalized])) {
                throw new RuntimeException(
                    "Duplicate {$label}: {$value}."
                );
            }

            $seen[$normalized] = true;
        }
    }

    private function upsertUser(array $definition): int
    {
        $now = now();

        $username = trim($definition['username']);
        $email = trim($definition['email']);

        $byEmail = DB::table('users')
            ->where('email', $email)
            ->first();

        $byUsername = DB::table('users')
            ->where('username', $username)
            ->first();

        // Do not accidentally merge two different accounts.
        if (
            $byEmail &&
            $byUsername &&
            (int) $byEmail->id !== (int) $byUsername->id
        ) {
            throw new RuntimeException(
                "Email or username belongs to another account: {$email}."
            );
        }

        $existing = $byEmail ?? $byUsername;

        $data = [
            'username' => $username,
            'email' => $email,
            'role' => $definition['role'],
            'updated_at' => $now,
        ];

        if ($existing) {
            DB::table('users')
                ->where('id', $existing->id)
                ->update($data);

            // Preserve existing passwords on repeated seeding.
            return (int) $existing->id;
        }

        $key = $definition['key'];

        $password =
            config("seeding.accounts.{$key}") ?:
                config('seeding.default_password');

        if (!is_string($password) || $password === '') {
            throw new RuntimeException(
                "Set a seed password for account {$key}."
            );
        }

        return (int) DB::table('users')->insertGetId([
            ...$data,
            'password' => Hash::make($password),
            'created_at' => $now,
        ]);
    }

    private function upsertEmployee(
        array $definition,
        array $userIds
    ): void {
        $now = now();

        $userKey = $definition['user_key'];

        $userId = $userKey === null
            ? null
            : ($userIds[$userKey] ?? null);

        if ($userKey !== null && $userId === null) {
            throw new RuntimeException(
                "Unable to resolve user key: {$userKey}."
            );
        }

        $employeeCode = trim($definition['employee_code']);

        $byCode = DB::table('employees')
            ->where('employee_code', $employeeCode)
            ->first();

        $byUser = $userId === null
            ? null
            : DB::table('employees')
                ->where('user_id', $userId)
                ->first();

        if (
            $byCode &&
            $byUser &&
            (int) $byCode->id !== (int) $byUser->id
        ) {
            throw new RuntimeException(
                "Employee code {$employeeCode} and user key {$userKey} " .
                'belong to different employee records.'
            );
        }

        // Never silently reassign an employee to another account.
        if (
            $byCode &&
            $byCode->user_id !== null &&
            $userId !== null &&
            (int) $byCode->user_id !== $userId
        ) {
            throw new RuntimeException(
                "Employee code {$employeeCode} is already assigned to another user."
            );
        }

        $existing = $byUser ?? $byCode;

        $data = [
            'user_id' => $userId,
            'employee_code' => $employeeCode,
            'full_name' => trim($definition['full_name']),
            'position' => trim($definition['position']),
            'phone_number' => $definition['phone_number'] ?? null,
            'is_active' => $definition['is_active'],
            'updated_at' => $now,
        ];

        if ($existing) {
            DB::table('employees')
                ->where('id', $existing->id)
                ->update($data);

            return;
        }

        DB::table('employees')->insert([
            ...$data,
            'created_at' => $now,
        ]);
    }
}
