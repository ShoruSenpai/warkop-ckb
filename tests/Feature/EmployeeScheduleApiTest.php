<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EmployeeScheduleApiTest extends TestCase
{
    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('username', 20)->unique();
            $table->string('email', 50)->unique();
            $table->string('password');
            $table->string('role', 20)->default('employee');
            $table->string('remember_token', 100)->nullable();
            $table->timestampsTz();
        });

        Schema::create('employees', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique();
            $table->string('employee_code', 20)->unique();
            $table->string('full_name', 100);
            $table->string('position', 50);
            $table->string('phone_number', 30)->nullable();
            $table->string('pin_code', 10)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        Schema::create('employee_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id');
            $table->string('shift_name', 50);
            $table->date('schedule_date');
            $table->time('start_time');
            $table->time('end_time');
            $table->timestampsTz();
        });

        Schema::create('personal_access_tokens', function (Blueprint $table): void {
            $table->id();
            $table->morphs('tokenable');
            $table->text('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_empty_schedule_lists_return_successful_empty_data(): void
    {
        [$user] = $this->createEmployee();
        $token = $user->createToken('mobile')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/employee/schedules')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(0, 'data');

        $this->withToken($token)
            ->getJson('/api/employee/schedules/today')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(0, 'data');
    }

    public function test_employee_sees_only_own_schedules_and_can_filter_dates(): void
    {
        [$user, $employeeId] = $this->createEmployee();
        [, $otherEmployeeId] = $this->createEmployee();
        $ownSchedule = $this->createSchedule($employeeId, '2026-11-25');
        $this->createSchedule($employeeId, '2026-11-26');
        $this->createSchedule($otherEmployeeId, '2026-11-25');

        $this->withToken($user->createToken('mobile')->plainTextToken)
            ->getJson('/api/employee/schedules?from=2026-11-25&to=2026-11-25')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ownSchedule)
            ->assertJsonPath('data.0.start_time', '08:00:00')
            ->assertJsonPath('data.0.end_time', '16:00:00');
    }

    public function test_today_schedule_uses_the_jakarta_business_date(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-25 00:15:00', 'Asia/Jakarta'));
        [$user, $employeeId] = $this->createEmployee();
        $todaySchedule = $this->createSchedule($employeeId, '2026-11-25');
        $this->createSchedule($employeeId, '2026-11-24');

        $this->withToken($user->createToken('mobile')->plainTextToken)
            ->getJson('/api/employee/schedules/today')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $todaySchedule);
    }

    public function test_employee_can_read_own_schedule_but_not_another_employees_schedule(): void
    {
        [$user, $employeeId] = $this->createEmployee();
        [, $otherEmployeeId] = $this->createEmployee();
        $ownSchedule = $this->createSchedule($employeeId, '2026-11-25');
        $otherSchedule = $this->createSchedule($otherEmployeeId, '2026-11-25');
        $token = $user->createToken('mobile')->plainTextToken;

        $this->withToken($token)
            ->getJson("/api/employee/schedules/{$ownSchedule}")
            ->assertOk()
            ->assertJsonPath('data.id', $ownSchedule);

        $this->withToken($token)
            ->getJson("/api/employee/schedules/{$otherSchedule}")
            ->assertNotFound();
    }

    public function test_other_roles_cannot_read_schedules_and_writes_are_not_registered(): void
    {
        $admin = $this->createUser('admin');
        $token = $admin->createToken('web')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/employee/schedules')
            ->assertForbidden();

        [$employee] = $this->createEmployee();
        $this->withToken($employee->createToken('mobile')->plainTextToken)
            ->postJson('/api/employee/schedules', [])
            ->assertStatus(405);
    }

    public function test_invalid_period_is_rejected(): void
    {
        [$user] = $this->createEmployee();

        $this->withToken($user->createToken('mobile')->plainTextToken)
            ->getJson('/api/employee/schedules?from=not-a-date')
            ->assertUnprocessable();
    }

    public function test_schedule_history_is_paginated_with_a_bounded_page_size(): void
    {
        [$user, $employeeId] = $this->createEmployee();
        for ($day = 1; $day <= 20; $day++) {
            $this->createSchedule($employeeId, sprintf('2026-11-%02d', $day));
        }

        $this->withToken($user->createToken('mobile')->plainTextToken)
            ->getJson('/api/employee/schedules?per_page=7')
            ->assertOk()
            ->assertJsonCount(7, 'data')
            ->assertJsonPath('meta.per_page', 7)
            ->assertJsonPath('meta.total', 20);

        $this->withToken($user->createToken('mobile')->plainTextToken)
            ->getJson('/api/employee/schedules?per_page=101')
            ->assertUnprocessable();
    }

    private function createEmployee(string $role = 'employee'): array
    {
        $user = $this->createUser($role);
        $employeeId = DB::table('employees')->insertGetId([
            'user_id' => $user->id,
            'employee_code' => "EMP-{$this->sequence}",
            'full_name' => "Employee {$this->sequence}",
            'position' => 'Barista',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$user, $employeeId];
    }

    private function createUser(string $role = 'employee'): User
    {
        $this->sequence++;

        return User::create([
            'username' => "user{$this->sequence}",
            'email' => "user{$this->sequence}@example.test",
            'password' => 'secret-password',
            'role' => $role,
        ]);
    }

    private function createSchedule(int $employeeId, string $date): int
    {
        return (int) DB::table('employee_schedules')->insertGetId([
            'employee_id' => $employeeId,
            'shift_name' => 'Pagi',
            'schedule_date' => $date,
            'start_time' => '08:00:00',
            'end_time' => '16:00:00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
