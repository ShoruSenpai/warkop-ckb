<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\R2ImageService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EmployeeAttendanceApiTest extends TestCase
{
    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-25 08:30:00', 'Asia/Jakarta'));
        Storage::fake('r2');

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

    public function test_check_in_stores_server_time_and_a_scoped_attendance_record(): void
    {
        [$user, $employeeId] = $this->createEmployee();

        $response = $this->withToken($user->createToken('mobile')->plainTextToken)
            ->post('/api/employee/attendances/check-in', [
                'selfie_image' => UploadedFile::fake()->image('selfie.png', 640, 640),
                'latitude' => '-6.20000000',
                'longitude' => '106.81666667',
                'client_timestamp' => '2001-01-01T00:00:00Z',
                'employee_id' => 999,
                'status' => 'approved',
                'is_verified_by_admin' => true,
                'notes' => 'client supplied administrative data',
            ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.employee.employee_code', 'EMP-001')
            ->assertJsonPath('data.attendance_date', '2026-11-25')
            ->assertJsonPath('data.clock_in', '2026-11-25T08:30:00+07:00');

        $path = DB::table('attendances')->value('selfie_image_url');
        $this->assertStringStartsWith('attendances/', $path);
        $this->assertStringEndsWith('.webp', $path);
        $this->assertSame($employeeId, (int) DB::table('attendances')->value('employee_id'));
        $this->assertSame('present', DB::table('attendances')->value('status'));
        $this->assertFalse((bool) DB::table('attendances')->value('is_verified_by_admin'));
        $this->assertNull(DB::table('attendances')->value('notes'));
        Storage::disk('r2')->assertExists($path);
        $response->assertJsonPath('data.selfie_image_url', Storage::disk('r2')->url($path));
    }

    public function test_check_in_rejects_invalid_gps_and_image_before_upload(): void
    {
        [$user] = $this->createEmployee();
        $existingFiles = Storage::disk('r2')->allFiles();
        $token = $user->createToken('mobile')->plainTextToken;

        $this->withToken($token)
            ->post('/api/employee/attendances/check-in', [
                'selfie_image' => UploadedFile::fake()->image('selfie.png', 640, 640),
                'latitude' => 91,
                'longitude' => 106,
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable();

        $this->withToken($token)
            ->post('/api/employee/attendances/check-in', [
                'selfie_image' => UploadedFile::fake()->create('selfie.txt', 20, 'text/plain'),
                'latitude' => -6.2,
                'longitude' => 106.8,
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable();

        $this->assertSame(0, DB::table('attendances')->count());
        $this->assertSame($existingFiles, Storage::disk('r2')->allFiles());
    }

    public function test_check_in_rejects_images_above_the_memory_safe_dimension_limit(): void
    {
        [$user] = $this->createEmployee();
        $existingFiles = Storage::disk('r2')->allFiles();

        $this->withToken($user->createToken('mobile')->plainTextToken)
            ->post('/api/employee/attendances/check-in', [
                'selfie_image' => UploadedFile::fake()->image('too-wide.png', 4001, 480),
                'latitude' => -6.2,
                'longitude' => 106.8,
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable();

        $this->assertSame(0, DB::table('attendances')->count());
        $this->assertSame($existingFiles, Storage::disk('r2')->allFiles());
    }

    public function test_check_in_requires_an_active_employee(): void
    {
        [$user] = $this->createEmployee(isActive: false);
        $existingFiles = Storage::disk('r2')->allFiles();

        $this->withToken($user->createToken('mobile')->plainTextToken)
            ->post('/api/employee/attendances/check-in', [
                'selfie_image' => UploadedFile::fake()->image('selfie.png', 640, 640),
                'latitude' => -6.2,
                'longitude' => 106.8,
            ], ['Accept' => 'application/json'])
            ->assertForbidden();

        $this->assertSame($existingFiles, Storage::disk('r2')->allFiles());
    }

    public function test_r2_upload_failure_does_not_create_an_attendance(): void
    {
        [$user] = $this->createEmployee();
        $existingFiles = Storage::disk('r2')->allFiles();
        $this->mock(R2ImageService::class, function ($mock): void {
            $mock->shouldReceive('uploadAttendanceImage')
                ->once()
                ->andThrow(new \RuntimeException('R2 unavailable'));
        });

        $this->withToken($user->createToken('mobile')->plainTextToken)
            ->post('/api/employee/attendances/check-in', [
                'selfie_image' => UploadedFile::fake()->image('selfie.png', 640, 640),
                'latitude' => -6.2,
                'longitude' => 106.8,
            ], ['Accept' => 'application/json'])
            ->assertStatus(503)
            ->assertJsonPath('code', 'SELFIE_UPLOAD_FAILED');

        $this->assertSame(0, DB::table('attendances')->count());
        $this->assertSame($existingFiles, Storage::disk('r2')->allFiles());
    }

    public function test_open_attendance_prevents_a_second_check_in_without_removing_the_first_image(): void
    {
        [$user, $employeeId] = $this->createEmployee();
        $token = $user->createToken('mobile')->plainTextToken;

        $this->withToken($token)
            ->post('/api/employee/attendances/check-in', [
                'selfie_image' => UploadedFile::fake()->image('first.png', 640, 640),
                'latitude' => -6.2,
                'longitude' => 106.8,
            ], ['Accept' => 'application/json'])
            ->assertCreated();

        $firstPath = DB::table('attendances')->value('selfie_image_url');

        $this->withToken($token)
            ->post('/api/employee/attendances/check-in', [
                'selfie_image' => UploadedFile::fake()->image('second.png', 640, 640),
                'latitude' => -6.2,
                'longitude' => 106.8,
            ], ['Accept' => 'application/json'])
            ->assertStatus(409);

        $this->assertSame(1, DB::table('attendances')->where('employee_id', $employeeId)->count());
        Storage::disk('r2')->assertExists($firstPath);
        $this->assertCount(1, Storage::disk('r2')->allFiles());
    }

    public function test_check_in_race_loser_cleans_up_only_its_uploaded_image(): void
    {
        [$user, $employeeId] = $this->createEmployee();
        $newPath = 'attendances/race-loser.webp';
        $existingPath = 'attendances/race-winner.webp';

        $this->mock(R2ImageService::class, function ($mock) use ($employeeId, $newPath, $existingPath): void {
            $mock->shouldReceive('uploadAttendanceImage')
                ->once()
                ->andReturnUsing(function () use ($employeeId, $newPath, $existingPath): string {
                    Storage::disk('r2')->put($newPath, 'losing request object');
                    $this->createAttendance($employeeId, $existingPath);

                    return $newPath;
                });
        });

        $this->withToken($user->createToken('mobile')->plainTextToken)
            ->post('/api/employee/attendances/check-in', [
                'selfie_image' => UploadedFile::fake()->image('selfie.png', 640, 640),
                'latitude' => -6.2,
                'longitude' => 106.8,
            ], ['Accept' => 'application/json'])
            ->assertStatus(409);

        $this->assertSame(1, DB::table('attendances')->where('employee_id', $employeeId)->count());
        Storage::disk('r2')->assertMissing($newPath);
        Storage::disk('r2')->assertExists($existingPath);
    }

    public function test_database_failure_rolls_back_the_new_r2_object_only(): void
    {
        [$user] = $this->createEmployee();
        $existingPath = 'attendances/existing.webp';
        Storage::disk('r2')->put($existingPath, 'existing attendance photo');
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER reject_attendance_insert
            BEFORE INSERT ON attendances
            BEGIN
                SELECT RAISE(ABORT, 'forced attendance persistence failure');
            END;
        SQL);

        $this->withToken($user->createToken('mobile')->plainTextToken)
            ->post('/api/employee/attendances/check-in', [
                'selfie_image' => UploadedFile::fake()->image('new.png', 640, 640),
                'latitude' => -6.2,
                'longitude' => 106.8,
            ], ['Accept' => 'application/json'])
            ->assertServerError();

        $this->assertSame(0, DB::table('attendances')->count());
        Storage::disk('r2')->assertExists($existingPath);
        $this->assertCount(1, Storage::disk('r2')->allFiles());
    }

    public function test_check_out_uses_server_time_and_needs_no_photo_or_gps(): void
    {
        [$user, $employeeId] = $this->createEmployee();
        $attendanceId = $this->createAttendance($employeeId, 'attendances/check-out.webp');

        $this->withToken($user->createToken('mobile')->plainTextToken)
            ->postJson('/api/employee/attendances/check-out')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.clock_out', '2026-11-25T08:30:00+07:00');

        $this->assertNotNull(DB::table('attendances')->where('id', $attendanceId)->value('clock_out'));
    }

    public function test_repeated_check_out_cannot_overwrite_the_first_time(): void
    {
        [$user, $employeeId] = $this->createEmployee();
        $attendanceId = $this->createAttendance($employeeId, 'attendances/repeated.webp');
        $token = $user->createToken('mobile')->plainTextToken;

        $this->withToken($token)->postJson('/api/employee/attendances/check-out')->assertOk();
        $firstClockOut = DB::table('attendances')->where('id', $attendanceId)->value('clock_out');

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-25 09:00:00', 'Asia/Jakarta'));

        $this->withToken($token)
            ->postJson('/api/employee/attendances/check-out')
            ->assertStatus(409);

        $this->assertSame($firstClockOut, DB::table('attendances')->where('id', $attendanceId)->value('clock_out'));
    }

    public function test_check_out_without_an_open_attendance_returns_conflict(): void
    {
        [$user] = $this->createEmployee();

        $this->withToken($user->createToken('mobile')->plainTextToken)
            ->postJson('/api/employee/attendances/check-out')
            ->assertStatus(409);
    }

    public function test_attendance_history_and_detail_are_scoped_to_the_authenticated_employee(): void
    {
        [$user, $employeeId] = $this->createEmployee();
        [, $otherEmployeeId] = $this->createEmployee();
        $ownAttendance = $this->createAttendance($employeeId, 'attendances/own.webp');
        DB::table('attendances')->where('id', $ownAttendance)->update(['notes' => 'Admin-only review note']);
        $this->createAttendance($otherEmployeeId, 'attendances/other.webp');
        $token = $user->createToken('mobile')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/employee/attendances')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ownAttendance)
            ->assertJsonMissingPath('data.0.employee.pin_code')
            ->assertJsonMissingPath('data.0.employee_id')
            ->assertJsonMissingPath('data.0.notes');

        $this->withToken($token)
            ->getJson("/api/employee/attendances/{$ownAttendance}")
            ->assertOk()
            ->assertJsonPath('data.id', $ownAttendance);

        $this->withToken($token)
            ->getJson('/api/employee/attendances/2')
            ->assertNotFound();
    }

    public function test_today_attendance_uses_the_jakarta_business_date(): void
    {
        [$user, $employeeId] = $this->createEmployee();
        $todayId = $this->createAttendance($employeeId, 'attendances/today.webp', '2026-11-25');
        $this->createAttendance($employeeId, 'attendances/yesterday.webp', '2026-11-24');

        $this->withToken($user->createToken('mobile')->plainTextToken)
            ->getJson('/api/employee/attendances/today')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $todayId);
    }

    private function createEmployee(bool $isActive = true): array
    {
        $user = $this->createUser();
        $employeeId = DB::table('employees')->insertGetId([
            'user_id' => $user->id,
            'employee_code' => sprintf('EMP-%03d', $this->sequence),
            'full_name' => "Employee {$this->sequence}",
            'position' => 'Barista',
            'phone_number' => '08123456789',
            'is_active' => $isActive,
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

    private function createAttendance(int $employeeId, string $path, string $date = '2026-11-25'): int
    {
        Storage::disk('r2')->put($path, "photo-{$employeeId}");

        return (int) DB::table('attendances')->insertGetId([
            'employee_id' => $employeeId,
            'attendance_type' => 'regular',
            'attendance_date' => $date,
            'clock_in' => "{$date} 08:00:00+07:00",
            'latitude' => -6.2,
            'longitude' => 106.8,
            'selfie_image_url' => $path,
            'status' => 'present',
            'is_verified_by_admin' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
