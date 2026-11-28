<?php

namespace Tests\Unit;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\EmployeeSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EmployeeRelationshipsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('username');
            $table->string('email');
            $table->string('password');
            $table->string('role');
            $table->timestampsTz();
        });

        Schema::create('employees', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable();
            $table->string('employee_code');
            $table->string('full_name');
            $table->string('position');
            $table->string('phone_number')->nullable();
            $table->string('pin_code')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        Schema::create('employee_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id');
            $table->string('shift_name');
            $table->date('schedule_date');
            $table->time('start_time');
            $table->time('end_time');
            $table->timestampsTz();
        });

        Schema::create('attendances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id');
            $table->foreignId('replacement_for_id')->nullable();
            $table->string('attendance_type')->default('regular');
            $table->date('attendance_date');
            $table->timestampTz('clock_in');
            $table->timestampTz('clock_out')->nullable();
            $table->decimal('latitude', 12, 8);
            $table->decimal('longitude', 12, 8);
            $table->string('selfie_image_url', 2048);
            $table->string('status')->default('present');
            $table->boolean('is_verified_by_admin')->default(false);
            $table->text('notes')->nullable();
            $table->timestampsTz();
        });
    }

    public function test_employee_schedule_relationship_and_period_scope_work(): void
    {
        $employeeId = $this->createEmployee('EMP-001');
        $schedule = EmployeeSchedule::create([
            'employee_id' => $employeeId,
            'shift_name' => 'Pagi',
            'schedule_date' => '2026-11-25',
            'start_time' => '08:00:00',
            'end_time' => '16:00:00',
        ]);

        $this->assertSame($employeeId, $schedule->employee->id);
        $this->assertInstanceOf(CarbonImmutable::class, $schedule->schedule_date);
        $this->assertSame('08:00:00', $schedule->start_time);
        $this->assertCount(
            1,
            EmployeeSchedule::forPeriod('2026-11-25', '2026-11-25')->get(),
        );
    }

    public function test_attendance_relationships_and_schema_casts_work(): void
    {
        $employeeId = $this->createEmployee('EMP-001');
        $replacementId = $this->createEmployee('EMP-002');
        $attendance = Attendance::create([
            'employee_id' => $employeeId,
            'replacement_for_id' => $replacementId,
            'attendance_type' => 'replacement',
            'attendance_date' => '2026-11-25',
            'clock_in' => '2026-11-25 08:00:00+07:00',
            'clock_out' => null,
            'latitude' => ' -6.20000000 ',
            'longitude' => '106.81666667',
            'selfie_image_url' => 'attendances/example.webp',
            'status' => 'present',
            'is_verified_by_admin' => false,
        ]);

        $this->assertSame($employeeId, $attendance->employee->id);
        $this->assertSame($replacementId, $attendance->replacementFor->id);
        $this->assertInstanceOf(CarbonImmutable::class, $attendance->attendance_date);
        $this->assertInstanceOf(CarbonImmutable::class, $attendance->clock_in);
        $this->assertNull($attendance->clock_out);
        $this->assertFalse($attendance->is_verified_by_admin);
        $this->assertSame('106.81666667', $attendance->longitude);
    }

    private function createEmployee(string $code): int
    {
        return (int) DB::table('employees')->insertGetId([
            'employee_code' => $code,
            'full_name' => $code,
            'position' => 'Barista',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
