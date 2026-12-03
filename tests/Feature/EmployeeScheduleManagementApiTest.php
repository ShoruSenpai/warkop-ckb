<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EmployeeScheduleManagementApiTest extends TestCase
{
    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-30 10:00:00', 'Asia/Jakarta'));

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

        Schema::create('attendances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id');
            $table->foreignId('replacement_for_id')->nullable();
            $table->string('attendance_type', 20)->default('regular');
            $table->date('attendance_date');
            $table->timestampTz('clock_in');
            $table->timestampTz('clock_out')->nullable();
            $table->decimal('latitude', 12, 8);
            $table->decimal('longitude', 12, 8);
            $table->string('selfie_image_url', 2048);
            $table->string('status', 20)->default('present');
            $table->boolean('is_verified_by_admin')->default(false);
            $table->text('notes')->nullable();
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

    public function test_owner_and_admin_can_list_filter_and_view_schedules_with_employee_data(): void
    {
        [, $baristaId] = $this->createEmployee(position: 'Barista');
        $barista = DB::table('employees')->find($baristaId);
        [, $cashierId] = $this->createEmployee(position: 'Kasir');
        $scheduleId = $this->createSchedule($baristaId, '2026-12-01', 'Malam', '22:00', '01:00');
        $this->createSchedule($cashierId, '2026-12-02', 'Pagi');

        foreach (['owner', 'admin'] as $role) {
            $this->withToken($this->createUser($role)->createToken('web')->plainTextToken)
                ->getJson('/api/employee-schedules?from=2026-12-01&to=2026-12-01&position=Barista&q=EMP-001')
                ->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.employee_id', $baristaId)
                ->assertJsonPath('data.0.employee.employee_code', $barista->employee_code)
                ->assertJsonPath('data.0.employee.full_name', $barista->full_name)
                ->assertJsonPath('data.0.end_date', '2026-12-02')
                ->assertJsonPath('data.0.ends_next_day', true);
        }

        $this->withToken($this->createUser('admin')->createToken('web')->plainTextToken)
            ->getJson("/api/employee-schedules/{$scheduleId}")
            ->assertOk()
            ->assertJsonPath('data.id', $scheduleId)
            ->assertJsonPath('data.employee.position', 'Barista');
    }

    public function test_owner_can_create_update_and_delete_schedule_for_employee_without_user_account(): void
    {
        $owner = $this->createUser('owner');
        $employeeId = $this->createEmployeeWithoutUser();
        $token = $owner->createToken('web')->plainTextToken;

        $created = $this->withToken($token)
            ->postJson('/api/employee-schedules', $this->payload($employeeId))
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.employee_id', $employeeId)
            ->assertJsonPath('data.end_date', '2026-12-02')
            ->assertJsonPath('data.ends_next_day', true);
        $scheduleId = $created->json('data.id');

        $this->withToken($token)
            ->putJson("/api/employee-schedules/{$scheduleId}", $this->payload($employeeId, 'Sore', '15:00', '22:00'))
            ->assertOk()
            ->assertJsonPath('data.shift_name', 'Sore')
            ->assertJsonPath('data.ends_next_day', false);

        $this->withToken($token)
            ->deleteJson("/api/employee-schedules/{$scheduleId}")
            ->assertOk()
            ->assertJsonPath('success', true);

        self::assertDatabaseMissing('employee_schedules', ['id' => $scheduleId]);
    }

    public function test_overnight_resource_derives_next_day_from_business_date_for_late_evening_shift(): void
    {
        [$owner, $employeeId] = $this->createEmployee(role: 'owner');

        $this->withToken($owner->createToken('web')->plainTextToken)
            ->postJson('/api/employee-schedules', $this->payload(
                $employeeId,
                'Malam panjang',
                '16:00',
                '01:00',
                '2026-12-01',
            ))
            ->assertCreated()
            ->assertJsonPath('data.schedule_date', '2026-12-01')
            ->assertJsonPath('data.end_date', '2026-12-02')
            ->assertJsonPath('data.ends_next_day', true);
    }

    public function test_management_api_rejects_roles_outside_owner_and_admin_reads_and_owner_writes(): void
    {
        [$employee, $employeeId] = $this->createEmployee();
        $scheduleId = $this->createSchedule($employeeId, '2026-12-01');

        foreach (['employee', 'cashier'] as $role) {
            $token = $this->createUser($role)->createToken('mobile')->plainTextToken;
            $this->withToken($token)->getJson('/api/employee-schedules')->assertForbidden();
            $this->withToken($token)->postJson('/api/employee-schedules', $this->payload($employeeId))->assertForbidden();
        }

        $adminToken = $this->createUser('admin')->createToken('web')->plainTextToken;
        $this->withToken($adminToken)->postJson('/api/employee-schedules', $this->payload($employeeId))->assertForbidden();
        $this->withToken($adminToken)->putJson("/api/employee-schedules/{$scheduleId}", $this->payload($employeeId))->assertForbidden();
        $this->withToken($adminToken)->deleteJson("/api/employee-schedules/{$scheduleId}")->assertForbidden();
    }

    public function test_guest_cannot_access_management_schedule_api(): void
    {
        $this->getJson('/api/employee-schedules')->assertUnauthorized();
    }

    public function test_employee_picker_returns_active_employees_and_only_requested_inactive_existing_employee(): void
    {
        [, $activeId] = $this->createEmployee();
        $active = DB::table('employees')->find($activeId);
        [, $inactiveId] = $this->createEmployee(isActive: false);
        $scheduleId = $this->createSchedule($inactiveId, '2026-12-01');
        $token = $this->createUser('owner')->createToken('web')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/employees?is_active=1&include_id='.$inactiveId)
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['id' => $activeId, 'employee_code' => $active->employee_code, 'is_active' => true])
            ->assertJsonFragment(['id' => $inactiveId, 'is_active' => false]);

        $this->withToken($token)
            ->getJson('/api/employees?is_active=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonMissing(['id' => $inactiveId]);

        self::assertNotNull($scheduleId);
    }

    public function test_employee_schedule_list_validates_date_range_and_returns_empty_data(): void
    {
        $token = $this->createUser('admin')->createToken('web')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/employee-schedules?from=2026-12-02&to=2026-12-01')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['to']);

        $this->withToken($token)
            ->getJson('/api/employee-schedules?from=not-a-date')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['from']);

        $this->withToken($token)
            ->getJson('/api/employee-schedules?from=2026-12-01&to=2026-12-07')
            ->assertOk()
            ->assertJsonPath('data', []);
    }

    public function test_schedule_list_includes_only_previous_date_overnight_carryover_for_first_day(): void
    {
        [, $carryoverEmployeeId] = $this->createEmployee();
        [, $midnightEmployeeId] = $this->createEmployee();
        [, $sameDayEmployeeId] = $this->createEmployee();
        $carryoverId = $this->createSchedule(
            $carryoverEmployeeId,
            '2026-11-29',
            'Malam',
            '22:00',
            '01:00',
        );
        $this->createSchedule($midnightEmployeeId, '2026-11-29', 'Malam', '22:00', '00:00');
        $this->createSchedule($sameDayEmployeeId, '2026-11-29', 'Pagi', '08:00', '16:00');
        $token = $this->createUser('admin')->createToken('web')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/employee-schedules?from=2026-11-30&to=2026-12-06')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $carryoverId)
            ->assertJsonPath('data.0.schedule_date', '2026-11-29')
            ->assertJsonPath('data.0.end_date', '2026-11-30');
    }

    public function test_employee_search_matches_name_or_code_without_returning_other_employees_schedules(): void
    {
        [$owner, $matchingEmployeeId] = $this->createEmployee(role: 'owner');
        [, $otherEmployeeId] = $this->createEmployee();
        $matchingScheduleId = $this->createSchedule($matchingEmployeeId, '2026-12-01');
        $otherScheduleId = $this->createSchedule($otherEmployeeId, '2026-12-01');

        $this->withToken($owner->createToken('web')->plainTextToken)
            ->getJson('/api/employee-schedules?from=2026-12-01&to=2026-12-01&q=EMP-001')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $matchingScheduleId);

        self::assertDatabaseHas('employee_schedules', ['id' => $otherScheduleId]);
    }

    public function test_same_employee_overlapping_shift_is_rejected_but_adjacent_and_other_employee_shifts_are_allowed(): void
    {
        [$owner, $employeeId] = $this->createEmployee(role: 'owner');
        [, $otherEmployeeId] = $this->createEmployee();
        $this->createSchedule($employeeId, '2026-12-01', 'Pagi', '07:00', '11:00');
        $token = $owner->createToken('web')->plainTextToken;

        $this->withToken($token)->postJson('/api/employee-schedules', $this->payload($employeeId, 'Overlap', '10:00', '14:00'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['start_time']);

        $this->withToken($token)->postJson('/api/employee-schedules', $this->payload($employeeId, 'Sambung', '11:00', '15:00'))
            ->assertCreated();

        $this->withToken($token)->postJson('/api/employee-schedules', $this->payload($otherEmployeeId, 'Bersamaan', '07:00', '15:00'))
            ->assertCreated();
    }

    public function test_overnight_overlap_is_checked_against_previous_and_following_schedule_dates(): void
    {
        [$owner, $employeeId] = $this->createEmployee(role: 'owner');
        $this->createSchedule($employeeId, '2026-12-01', 'Malam', '22:00', '01:00');
        $token = $owner->createToken('web')->plainTextToken;

        $this->withToken($token)->postJson('/api/employee-schedules', $this->payload($employeeId, 'Dini hari', '00:30', '02:00', '2026-12-02'))
            ->assertUnprocessable();

        $this->withToken($token)->postJson('/api/employee-schedules', $this->payload($employeeId, 'Berlanjut', '01:00', '03:00', '2026-12-02'))
            ->assertCreated();

        $this->withToken($token)->postJson('/api/employee-schedules', $this->payload($employeeId, 'Pagi sebelum malam', '21:00', '23:00', '2026-12-01'))
            ->assertUnprocessable();
    }

    public function test_equal_start_and_end_times_are_rejected(): void
    {
        [$owner, $employeeId] = $this->createEmployee(role: 'owner');

        $this->withToken($owner->createToken('web')->plainTextToken)
            ->postJson('/api/employee-schedules', $this->payload($employeeId, 'Durasi tak tentu', '08:00', '08:00'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['end_time']);
    }

    public function test_nonexistent_employee_id_is_rejected(): void
    {
        $owner = $this->createUser('owner');

        $this->withToken($owner->createToken('web')->plainTextToken)
            ->postJson('/api/employee-schedules', $this->payload(999))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['employee_id']);
    }

    public function test_update_excludes_itself_checks_overlap_and_revalidates_employee_changes(): void
    {
        [$owner, $employeeId] = $this->createEmployee(role: 'owner');
        [, $otherEmployeeId] = $this->createEmployee();
        $scheduleId = $this->createSchedule($employeeId, '2026-12-01', 'Pagi', '07:00', '11:00');
        $conflictId = $this->createSchedule($otherEmployeeId, '2026-12-01', 'Pagi', '07:00', '11:00');
        $this->createSchedule($otherEmployeeId, '2026-12-01', 'Sore', '12:00', '16:00');
        $token = $owner->createToken('web')->plainTextToken;

        $this->withToken($token)->putJson("/api/employee-schedules/{$scheduleId}", $this->payload($employeeId, 'Diubah', '07:30', '11:00'))
            ->assertOk();

        $this->withToken($token)->putJson("/api/employee-schedules/{$scheduleId}", $this->payload($otherEmployeeId, 'Bentrok saat pindah', '10:00', '13:00'))
            ->assertUnprocessable();

        $this->withToken($token)->putJson("/api/employee-schedules/{$scheduleId}", $this->payload($otherEmployeeId, 'Pindah tanpa bentrok', '16:00', '20:00'))
            ->assertOk()
            ->assertJsonPath('data.employee_id', $otherEmployeeId);

        self::assertDatabaseHas('employee_schedules', ['id' => $conflictId]);
    }

    public function test_inactive_employee_cannot_be_assigned_but_can_be_retained_on_its_existing_schedule(): void
    {
        [$owner, $activeId] = $this->createEmployee(role: 'owner');
        [, $inactiveId] = $this->createEmployee(isActive: false);
        $scheduleId = $this->createSchedule($inactiveId, '2026-12-01');
        $token = $owner->createToken('web')->plainTextToken;

        $this->withToken($token)->postJson('/api/employee-schedules', $this->payload($inactiveId))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['employee_id']);

        $this->withToken($token)->putJson("/api/employee-schedules/{$scheduleId}", $this->payload($inactiveId, 'Nama diperbarui'))
            ->assertOk()
            ->assertJsonPath('data.employee_id', $inactiveId);

        $this->withToken($token)->putJson("/api/employee-schedules/{$scheduleId}", $this->payload($activeId, 'Pindah aktif'))
            ->assertOk()
            ->assertJsonPath('data.employee_id', $activeId);
    }

    public function test_past_schedule_can_be_read_but_cannot_be_updated_or_deleted(): void
    {
        [$owner, $employeeId] = $this->createEmployee(role: 'owner');
        $scheduleId = $this->createSchedule($employeeId, '2026-11-29');
        $token = $owner->createToken('web')->plainTextToken;

        $this->withToken($token)->getJson("/api/employee-schedules/{$scheduleId}")->assertOk();
        $this->withToken($token)->putJson("/api/employee-schedules/{$scheduleId}", $this->payload($employeeId, 'Edit lampau'))->assertStatus(409);
        $this->withToken($token)->deleteJson("/api/employee-schedules/{$scheduleId}")->assertStatus(409);
        self::assertDatabaseHas('employee_schedules', ['id' => $scheduleId]);
    }

    public function test_schedule_with_related_attendance_cannot_be_deleted_or_change_attendance(): void
    {
        [$owner, $employeeId] = $this->createEmployee(role: 'owner');
        [, $replacementId] = $this->createEmployee();
        $scheduleId = $this->createSchedule($employeeId, '2026-12-01');
        $attendanceId = DB::table('attendances')->insertGetId([
            'employee_id' => $replacementId,
            'replacement_for_id' => $employeeId,
            'attendance_type' => 'replacement',
            'attendance_date' => '2026-12-01',
            'clock_in' => '2026-12-01 08:00:00+07:00',
            'latitude' => -8,
            'longitude' => 113,
            'selfie_image_url' => 'attendances/example.webp',
            'status' => 'present',
            'is_verified_by_admin' => false,
            'notes' => 'tetap',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withToken($owner->createToken('web')->plainTextToken)
            ->deleteJson("/api/employee-schedules/{$scheduleId}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'SCHEDULE_ATTENDANCE_EXISTS');

        self::assertDatabaseHas('employee_schedules', ['id' => $scheduleId]);
        self::assertDatabaseHas('attendances', ['id' => $attendanceId, 'notes' => 'tetap', 'replacement_for_id' => $employeeId]);
    }

    private function createEmployee(
        string $position = 'Barista',
        bool $isActive = true,
        string $role = 'employee',
    ): array {
        $user = $this->createUser($role);
        $employee = DB::table('employees')->insertGetId([
            'user_id' => $user->id,
            'employee_code' => sprintf('EMP-%03d', $this->sequence),
            'full_name' => "Employee {$this->sequence}",
            'position' => $position,
            'is_active' => $isActive,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$user, (int) $employee];
    }

    private function createEmployeeWithoutUser(): int
    {
        $this->sequence++;

        return (int) DB::table('employees')->insertGetId([
            'user_id' => null,
            'employee_code' => sprintf('EMP-%03d', $this->sequence),
            'full_name' => "Employee {$this->sequence}",
            'position' => 'Barista',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createUser(string $role): User
    {
        $this->sequence++;

        return User::create([
            'username' => "user{$this->sequence}",
            'email' => "user{$this->sequence}@example.test",
            'password' => 'secret-password',
            'role' => $role,
        ]);
    }

    private function createSchedule(
        int $employeeId,
        string $date,
        string $shift = 'Pagi',
        string $start = '08:00',
        string $end = '16:00',
    ): int {
        return (int) DB::table('employee_schedules')->insertGetId([
            'employee_id' => $employeeId,
            'shift_name' => $shift,
            'schedule_date' => $date,
            'start_time' => "{$start}:00",
            'end_time' => "{$end}:00",
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function payload(
        int $employeeId,
        string $shift = 'Malam',
        string $start = '22:00',
        string $end = '01:00',
        string $date = '2026-12-01',
    ): array {
        return [
            'employee_id' => $employeeId,
            'shift_name' => $shift,
            'schedule_date' => $date,
            'start_time' => $start,
            'end_time' => $end,
        ];
    }
}
