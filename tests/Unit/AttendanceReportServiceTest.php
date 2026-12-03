<?php

namespace Tests\Unit;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\EmployeeSchedule;
use App\Services\Attendance\AttendanceReportService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AttendanceReportServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-30 17:00:00', 'Asia/Jakarta'));

        Schema::create('employees', function (Blueprint $table): void {
            $table->id();
            $table->string('employee_code');
            $table->string('full_name');
            $table->string('position');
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
            $table->decimal('latitude', 12, 8)->default(0);
            $table->decimal('longitude', 12, 8)->default(0);
            $table->string('selfie_image_url');
            $table->string('status')->default('present');
            $table->boolean('is_verified_by_admin')->default(false);
            $table->text('notes')->nullable();
            $table->timestampsTz();
        });

        Schema::create('store_status_logs', function (Blueprint $table): void {
            $table->id();
            $table->boolean('previous_is_open')->nullable();
            $table->boolean('new_is_open');
            $table->string('event_type');
            $table->string('reason')->nullable();
            $table->timestampTz('effective_until')->nullable();
            $table->timestampTz('changed_at');
            $table->timestampTz('created_at')->useCurrent();
        });
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_late_status_starts_after_the_fixed_fifteen_minute_grace_period(): void
    {
        foreach ([
            '07:55:00' => 'on_time',
            '08:00:00' => 'on_time',
            '08:10:00' => 'on_time',
            '08:15:00' => 'on_time',
            '08:16:00' => 'late',
            '08:30:00' => 'late',
        ] as $time => $expectedStatus) {
            $employee = $this->employee();
            $this->schedule($employee, '2026-11-30', '08:00:00', '16:00:00');
            $this->attendance($employee, "2026-11-30 {$time}");

            $report = $this->overview();

            $this->assertSame(1, $report['metrics']['total_attendance']);
            $this->assertSame($expectedStatus === 'late' ? 1 : 0, $report['metrics']['late'], $time);
            $this->assertSame($expectedStatus === 'on_time' ? 1 : 0, $report['metrics']['on_time'], $time);

            DB::table('attendances')->delete();
            DB::table('employee_schedules')->delete();
            DB::table('employees')->delete();
        }
    }

    public function test_a_shift_without_a_check_in_is_pending_until_its_end(): void
    {
        $employee = $this->employee();
        $this->schedule($employee, '2026-11-30', '18:00:00', '22:00:00');
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-30 21:59:59', 'Asia/Jakarta'));

        $report = $this->overview();

        $this->assertSame(0, $report['metrics']['absent']);
    }

    public function test_a_shift_without_a_check_in_is_absent_after_its_end(): void
    {
        $employee = $this->employee();
        $this->schedule($employee, '2026-11-30', '08:00:00', '16:00:00');

        $report = $this->overview();

        $this->assertSame(1, $report['metrics']['absent']);
    }

    public function test_an_employee_without_a_schedule_is_not_counted_absent(): void
    {
        $this->employee();

        $report = $this->overview();

        $this->assertSame(0, $report['metrics']['absent']);
    }

    public function test_one_check_in_fulfills_only_its_nearest_of_multiple_shifts(): void
    {
        $employee = $this->employee();
        $this->schedule($employee, '2026-11-30', '08:00:00', '12:00:00');
        $this->schedule($employee, '2026-11-30', '13:00:00', '17:00:00');
        $this->attendance($employee, '2026-11-30 13:05:00');

        $report = $this->overview();

        $this->assertSame(1, $report['metrics']['total_attendance']);
        $this->assertSame(1, $report['metrics']['absent']);
    }

    public function test_attendance_does_not_match_a_shift_from_another_date(): void
    {
        $employee = $this->employee();
        $this->schedule($employee, '2026-11-01', '08:00:00', '16:00:00');
        $this->attendance($employee, '2026-11-30 08:16:00');

        $report = $this->overview([
            'period' => 'custom',
            'from' => '2026-11-01',
            'to' => '2026-11-30',
        ]);

        $this->assertSame(1, $report['metrics']['total_attendance']);
        $this->assertSame(0, $report['metrics']['late']);
        $this->assertSame(1, $report['metrics']['absent']);
        $this->assertNull($report['latest'][0]['schedule_id']);
    }

    public function test_equal_distance_schedule_match_is_not_guessed_or_counted_absent(): void
    {
        $employee = $this->employee();
        $this->schedule($employee, '2026-11-30', '08:00:00', '10:00:00');
        $this->schedule($employee, '2026-11-30', '12:00:00', '14:00:00');
        $this->attendance($employee, '2026-11-30 10:00:00');

        $report = $this->overview();

        $this->assertSame(1, $report['metrics']['total_attendance']);
        $this->assertSame(1, $report['metrics']['on_time']);
        $this->assertSame(0, $report['metrics']['absent']);
    }

    public function test_check_in_after_midnight_satisfies_the_previous_date_overnight_shift(): void
    {
        $employee = $this->employee();
        $this->schedule($employee, '2026-11-29', '22:00:00', '06:00:00');
        $this->attendance($employee, '2026-11-30 00:10:00');

        $report = $this->overview([
            'period' => 'custom',
            'from' => '2026-11-29',
            'to' => '2026-11-29',
        ]);

        $this->assertSame(1, $report['metrics']['total_attendance']);
        $this->assertSame(1, $report['metrics']['late']);
        $this->assertSame(0, $report['metrics']['absent']);
    }

    public function test_store_closure_overlap_prevents_an_absence_result(): void
    {
        $employee = $this->employee();
        $this->schedule($employee, '2026-11-30', '08:00:00', '16:00:00');
        DB::table('store_status_logs')->insert([
            [
                'previous_is_open' => true,
                'new_is_open' => false,
                'event_type' => 'manual_close',
                'changed_at' => '2026-11-30 01:00:00+00:00',
            ],
            [
                'previous_is_open' => false,
                'new_is_open' => true,
                'event_type' => 'manual_open',
                'changed_at' => '2026-11-30 03:00:00+00:00',
            ],
        ]);

        $report = $this->overview();

        $this->assertSame(0, $report['metrics']['absent']);
    }

    private function overview(array $filters = []): array
    {
        return app(AttendanceReportService::class)->overview([
            'period' => 'custom',
            'from' => '2026-11-30',
            'to' => '2026-11-30',
            ...$filters,
        ]);
    }

    private function employee(): Employee
    {
        static $sequence = 0;
        $sequence++;

        return Employee::query()->create([
            'employee_code' => sprintf('EMP-%03d', $sequence),
            'full_name' => 'Karyawan '.$sequence,
            'position' => 'Barista',
            'is_active' => true,
        ]);
    }

    private function schedule(Employee $employee, string $date, string $start, string $end): EmployeeSchedule
    {
        return EmployeeSchedule::query()->create([
            'employee_id' => $employee->id,
            'shift_name' => 'Shift',
            'schedule_date' => $date,
            'start_time' => $start,
            'end_time' => $end,
        ]);
    }

    private function attendance(Employee $employee, string $clockIn): Attendance
    {
        $clock = CarbonImmutable::parse($clockIn, 'Asia/Jakarta');

        return Attendance::query()->create([
            'employee_id' => $employee->id,
            'attendance_type' => 'regular',
            'attendance_date' => $clock->toDateString(),
            'clock_in' => $clock,
            'latitude' => 0,
            'longitude' => 0,
            'selfie_image_url' => 'attendances/test.webp',
            'status' => 'present',
        ]);
    }
}
