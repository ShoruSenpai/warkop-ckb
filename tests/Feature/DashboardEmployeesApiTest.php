<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DashboardEmployeesApiTest extends TestCase
{
    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set("database.default", "sqlite");
        config()->set("database.connections.sqlite.database", ":memory:");
        DB::purge("sqlite");
        DB::setDefaultConnection("sqlite");
        CarbonImmutable::setTestNow(CarbonImmutable::parse("2026-11-29 00:15:00", "Asia/Jakarta"));

        Schema::create("users", function (Blueprint $table): void {
            $table->id();
            $table->string("username", 20)->unique();
            $table->string("email", 50)->unique();
            $table->string("password");
            $table->string("role", 20)->default("employee");
            $table->string("remember_token", 100)->nullable();
            $table->timestampsTz();
        });

        Schema::create("employees", function (Blueprint $table): void {
            $table->id();
            $table->foreignId("user_id")->nullable()->unique();
            $table->string("employee_code", 20)->unique();
            $table->string("full_name", 100);
            $table->string("position", 50);
            $table->string("phone_number", 30)->nullable();
            $table->string("pin_code", 10)->nullable();
            $table->boolean("is_active")->default(true);
            $table->timestampsTz();
        });

        Schema::create("employee_schedules", function (Blueprint $table): void {
            $table->id();
            $table->foreignId("employee_id");
            $table->string("shift_name", 50);
            $table->date("schedule_date");
            $table->time("start_time");
            $table->time("end_time");
            $table->timestampsTz();
        });

        Schema::create("attendances", function (Blueprint $table): void {
            $table->id();
            $table->foreignId("employee_id");
            $table->foreignId("replacement_for_id")->nullable();
            $table->string("attendance_type", 20)->default("regular");
            $table->date("attendance_date");
            $table->timestampTz("clock_in");
            $table->timestampTz("clock_out")->nullable();
            $table->decimal("latitude", 12, 8)->nullable();
            $table->decimal("longitude", 12, 8)->nullable();
            $table->string("selfie_image_url", 2048)->nullable();
            $table->string("status", 20)->default("present");
            $table->boolean("is_verified_by_admin")->default(false);
            $table->text("notes")->nullable();
            $table->timestampsTz();
        });
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_dashboard_lists_only_active_employees_scheduled_today_with_presence_states(): void
    {
        $complete = $this->createEmployee("Selesai");
        $open = $this->createEmployee("Belum Pulang");
        $notCheckedIn = $this->createEmployee("Belum Hadir");
        $inactive = $this->createEmployee("Tidak Aktif", false);
        $unscheduled = $this->createEmployee("Tanpa Jadwal");

        $this->createSchedule($complete, "Pagi", "08:00:00", "12:00:00");
        $this->createSchedule($complete, "Sore", "16:00:00", "20:00:00");
        $this->createSchedule($open, "Pagi", "08:00:00", "16:00:00");
        $this->createSchedule($notCheckedIn, "Malam", "18:00:00", "22:00:00");
        $this->createSchedule($inactive, "Pagi", "08:00:00", "16:00:00");
        $this->createSchedule($unscheduled, "Pagi", "08:00:00", "16:00:00", "2026-11-30");

        $this->createAttendance($complete, "2026-11-29 08:00:00+07:00", "2026-11-29 12:00:00+07:00");
        $this->createAttendance($complete, "2026-11-29 16:00:00+07:00", "2026-11-29 20:00:00+07:00");
        $this->createAttendance($open, "2026-11-29 08:05:00+07:00", null);

        $response = $this->actingAs($this->user("owner"), "sanctum")
            ->getJson("/api/dashboard/employees/today")
            ->assertOk()
            ->assertJsonPath("success", true);

        $employees = collect($response->json("data"))->keyBy("full_name");

        $this->assertCount(3, $employees);
        $this->assertSame("completed", $employees["Selesai"]["attendance_status"]);
        $this->assertCount(2, $employees["Selesai"]["schedules"]);
        $this->assertSame("not_checked_out", $employees["Belum Pulang"]["attendance_status"]);
        $this->assertSame("not_checked_in", $employees["Belum Hadir"]["attendance_status"]);
    }

    public function test_dashboard_does_not_credit_a_replacement_attendance_to_the_scheduled_employee(): void
    {
        $scheduledEmployee = $this->createEmployee("Terjadwal");
        $replacementEmployee = $this->createEmployee("Pengganti");
        $this->createSchedule($scheduledEmployee, "Pagi", "08:00:00", "16:00:00");
        $this->createAttendance(
            $replacementEmployee,
            "2026-11-29 08:00:00+07:00",
            "2026-11-29 16:00:00+07:00",
            $scheduledEmployee,
            "replacement",
        );

        $response = $this->actingAs($this->user("admin"), "sanctum")
            ->getJson("/api/dashboard/employees/today")
            ->assertOk();

        $this->assertCount(1, $response->json("data"));
        $this->assertSame("Terjadwal", $response->json("data.0.full_name"));
        $this->assertSame("not_checked_in", $response->json("data.0.attendance_status"));
    }

    public function test_dashboard_employees_endpoint_requires_owner_or_admin_authentication(): void
    {
        $this->getJson("/api/dashboard/employees/today")->assertUnauthorized();

        foreach (["employee", "cashier"] as $role) {
            $this->actingAs($this->user($role), "sanctum")
                ->getJson("/api/dashboard/employees/today")
                ->assertForbidden();
        }
    }

    public function test_dashboard_employees_endpoint_returns_an_empty_list_when_no_active_schedule_exists(): void
    {
        $employeeId = $this->createEmployee("Besok");
        $this->createSchedule($employeeId, "Pagi", "08:00:00", "16:00:00", "2026-11-30");

        $this->actingAs($this->user("owner"), "sanctum")
            ->getJson("/api/dashboard/employees/today")
            ->assertOk()
            ->assertJsonPath("data", []);
    }

    private function createEmployee(string $name, bool $active = true): int
    {
        $this->sequence++;

        return (int) DB::table("employees")->insertGetId([
            "employee_code" => "EMP-{$this->sequence}",
            "full_name" => $name,
            "position" => "Barista",
            "is_active" => $active,
            "created_at" => now(),
            "updated_at" => now(),
        ]);
    }

    private function createSchedule(
        int $employeeId,
        string $shift,
        string $start,
        string $end,
        string $date = "2026-11-29",
    ): void {
        DB::table("employee_schedules")->insert([
            "employee_id" => $employeeId,
            "shift_name" => $shift,
            "schedule_date" => $date,
            "start_time" => $start,
            "end_time" => $end,
            "created_at" => now(),
            "updated_at" => now(),
        ]);
    }

    private function createAttendance(
        int $employeeId,
        string $clockIn,
        ?string $clockOut,
        ?int $replacementForId = null,
        string $type = "regular",
    ): void {
        DB::table("attendances")->insert([
            "employee_id" => $employeeId,
            "replacement_for_id" => $replacementForId,
            "attendance_type" => $type,
            "attendance_date" => "2026-11-29",
            "clock_in" => $clockIn,
            "clock_out" => $clockOut,
            "status" => "present",
            "is_verified_by_admin" => false,
            "created_at" => now(),
            "updated_at" => now(),
        ]);
    }

    private function user(string $role): User
    {
        return (new User())->forceFill([
            "id" => 1,
            "role" => $role,
        ]);
    }
}
