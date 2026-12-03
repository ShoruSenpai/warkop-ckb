<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AttendanceReportApiTest extends TestCase
{
    private int $employeeSequence = 0;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-30 17:00:00', 'Asia/Jakarta'));
        Storage::fake('r2');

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
            $table->string('selfie_image_url')->nullable();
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

    public function test_owner_and_admin_can_read_the_report_but_other_roles_cannot(): void
    {
        foreach (['owner', 'admin'] as $role) {
            $this->actingAs($this->user($role), 'sanctum')
                ->getJson('/api/reports/attendance/overview')
                ->assertOk()
                ->assertJsonPath('success', true);
        }

        foreach (['cashier', 'employee'] as $role) {
            $this->actingAs($this->user($role), 'sanctum')
                ->getJson('/api/reports/attendance/overview')
                ->assertForbidden();
        }

        auth()->forgetGuards();
        $this->getJson('/api/reports/attendance/overview')->assertUnauthorized();
    }

    public function test_overview_accepts_each_reporting_period_and_a_custom_range(): void
    {
        $this->actingAs($this->user('owner'), 'sanctum');

        foreach (['today', 'week', 'month', 'year'] as $period) {
            $this->getJson("/api/reports/attendance/overview?period={$period}")
                ->assertOk()
                ->assertJsonPath('data.period', $period);
        }

        $this->getJson('/api/reports/attendance/overview?period=custom&from=2026-11-01&to=2026-11-15')
            ->assertOk()
            ->assertJsonPath('data.from', '2026-11-01')
            ->assertJsonPath('data.to', '2026-11-15');
    }

    public function test_report_rejects_invalid_periods_and_reversed_custom_dates(): void
    {
        $this->actingAs($this->user('owner'), 'sanctum');

        $this->getJson('/api/reports/attendance/overview?period=decade')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['period']);

        $this->getJson('/api/reports/attendance?period=custom&from=2026-11-20&to=2026-11-19')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['to']);
    }

    public function test_overview_returns_exclusive_category_totals_and_five_latest_rows(): void
    {
        for ($index = 1; $index <= 7; $index++) {
            $employee = $this->employee("Karyawan {$index}", $index === 7 ? 'Kasir' : 'Barista');
            $this->schedule($employee, '2026-11-30');
            if ($index !== 6) {
                $time = $index === 1 ? '08:16:00' : sprintf('08:%02d:00', $index);
                $this->attendance($employee, "2026-11-30 {$time}");
            }
        }

        $response = $this->actingAs($this->user('admin'), 'sanctum')
            ->getJson('/api/reports/attendance/overview?period=custom&from=2026-11-30&to=2026-11-30')
            ->assertOk()
            ->assertJsonPath('data.metrics.total_attendance', 6)
            ->assertJsonPath('data.metrics.late', 1)
            ->assertJsonPath('data.metrics.on_time', 5)
            ->assertJsonPath('data.metrics.absent', 1)
            ->assertJsonPath('data.chart.categories.0.label', 'Tepat Waktu')
            ->assertJsonPath('data.chart.categories.1.label', 'Terlambat')
            ->assertJsonPath('data.chart.categories.2.label', 'Tidak Hadir');

        $this->assertCount(3, $response->json('data.chart.categories'));
        $this->assertSame(['on_time', 'late', 'absent'], array_keys($response->json('data.chart.series')));
        $this->assertSame([5], $response->json('data.chart.series.on_time'));
        $this->assertSame([1], $response->json('data.chart.series.late'));
        $this->assertSame([1], $response->json('data.chart.series.absent'));
        $this->assertCount(5, $response->json('data.latest'));
        $this->assertSame(6, array_sum(array_slice($response->json('data.chart.values'), 0, 2)));
    }

    public function test_history_search_position_status_and_pagination_are_applied_server_side(): void
    {
        $barista = $this->employee('Rara Putri', 'Barista');
        $cashier = $this->employee('Dimas Pratama', 'Kasir');
        $this->schedule($barista, '2026-11-30');
        $this->schedule($cashier, '2026-11-30');
        $this->attendance($barista, '2026-11-30 08:00:00');
        $this->attendance($cashier, '2026-11-30 08:20:00');

        $response = $this->actingAs($this->user('owner'), 'sanctum')
            ->getJson('/api/reports/attendance?period=custom&from=2026-11-30&to=2026-11-30&search=Rara&position=Barista&status=on_time&per_page=1&page=1')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonPath('data.0.employee_name', 'Rara Putri')
            ->assertJsonPath('data.0.status', 'on_time');

        $this->assertContains('Barista', $response->json('meta.position_options'));

        $this->getJson('/api/reports/attendance?period=custom&from=2026-11-30&to=2026-11-30&status=late')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.employee_name', 'Dimas Pratama');
    }

    public function test_attendance_detail_requires_report_role_and_returns_existing_metadata(): void
    {
        $employee = $this->employee('Nita Sari', 'Barista');
        $this->schedule($employee, '2026-11-30');
        $attendanceId = $this->attendance($employee, '2026-11-30 08:16:00', 'attendances/report-test.webp');

        $this->actingAs($this->user('owner'), 'sanctum')
            ->getJson("/api/reports/attendance/{$attendanceId}")
            ->assertOk()
            ->assertJsonPath('data.employee_name', 'Nita Sari')
            ->assertJsonPath('data.employee_code', 'EMP-001')
            ->assertJsonPath('data.schedule_date', '2026-11-30')
            ->assertJsonPath('data.status', 'late')
            ->assertJsonPath('data.late_duration_minutes', 16)
            ->assertJsonPath('data.gps.latitude', '0.00000000')
            ->assertJsonPath('data.is_verified_by_admin', false);

        $this->actingAs($this->user('cashier'), 'sanctum')
            ->getJson("/api/reports/attendance/{$attendanceId}")
            ->assertForbidden();
    }

    public function test_attendance_report_api_registers_get_routes_only(): void
    {
        $this->actingAs($this->user('owner'), 'sanctum')
            ->postJson('/api/reports/attendance/overview')
            ->assertStatus(405);
    }

    private function user(string $role): User
    {
        $user = new User();
        $user->forceFill(['id' => match ($role) {
            'owner' => 1,
            'admin' => 2,
            'cashier' => 3,
            default => 4,
        }, 'role' => $role]);

        return $user;
    }

    private function employee(string $name, string $position): int
    {
        $this->employeeSequence++;

        return (int) DB::table('employees')->insertGetId([
            'employee_code' => sprintf('EMP-%03d', $this->employeeSequence),
            'full_name' => $name,
            'position' => $position,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function schedule(int $employeeId, string $date, string $start = '08:00:00', string $end = '16:00:00'): void
    {
        DB::table('employee_schedules')->insert([
            'employee_id' => $employeeId,
            'shift_name' => 'Pagi',
            'schedule_date' => $date,
            'start_time' => $start,
            'end_time' => $end,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function attendance(int $employeeId, string $clockIn, ?string $selfie = null): int
    {
        $clock = CarbonImmutable::parse($clockIn, 'Asia/Jakarta');

        return (int) DB::table('attendances')->insertGetId([
            'employee_id' => $employeeId,
            'attendance_type' => 'regular',
            'attendance_date' => $clock->toDateString(),
            'clock_in' => $clock,
            'latitude' => 0,
            'longitude' => 0,
            'selfie_image_url' => $selfie,
            'status' => 'present',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
