<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class UserManagementService
{
    public function create(array $account): User
    {
        return DB::transaction(function () use ($account): User {
            $user = User::create([
                'username' => $account['username'],
                'email' => $account['email'],
                'password' => $account['password'],
                'role' => $account['role'],
            ]);

            $employeeData = $account['employee'];
            $employee = new Employee();
            $employee->forceFill([
                'employee_code' => $employeeData['employee_code'],
                'full_name' => $employeeData['full_name'],
                'position' => $employeeData['position'],
                'phone_number' => $employeeData['phone_number'] ?? null,
                'is_active' => true,
            ]);
            $employee->setAttribute('pin_code', filled($employeeData['pin_code'] ?? null)
                ? $employeeData['pin_code']
                : null);
            $user->employee()->save($employee);

            return $user->load('employee');
        }, 3);
    }

    public function reactivate(int $employeeId, array $account): User
    {
        return DB::transaction(function () use ($employeeId, $account): User {
            $employee = Employee::query()
                ->lockForUpdate()
                ->findOrFail($employeeId);

            if ($employee->is_active || $employee->user_id !== null) {
                abort(409, 'Karyawan ini sudah aktif atau masih terhubung ke akun.');
            }

            $user = User::create([
                'username' => $account['username'],
                'email' => $account['email'],
                'password' => $account['password'],
                'role' => $account['role'],
            ]);

            $employeeData = $account['employee'];
            $employee->forceFill([
                'employee_code' => $employeeData['employee_code'],
                'full_name' => $employeeData['full_name'],
                'position' => $employeeData['position'],
                'phone_number' => $employeeData['phone_number'] ?? null,
                'user_id' => $user->id,
                'is_active' => true,
            ]);

            if (filled($employeeData['pin_code'] ?? null)) {
                $employee->setAttribute('pin_code', $employeeData['pin_code']);
            }

            $employee->save();

            return $user->load('employee');
        }, 3);
    }

    public function resign(int $userId): Employee
    {
        return DB::transaction(function () use ($userId): Employee {
            $user = User::query()->lockForUpdate()->findOrFail($userId);
            $employee = Employee::query()
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if (!$employee) {
                abort(409, 'Akun ini tidak memiliki data karyawan yang terhubung.');
            }

            $user->tokens()->delete();

            $employee->forceFill([
                'user_id' => null,
                'is_active' => false,
            ])->save();

            $user->delete();

            return $employee->refresh();
        }, 3);
    }
}
