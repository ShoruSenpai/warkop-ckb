<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EmployeeProfileApiTest extends TestCase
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

    public function test_employee_can_read_only_their_explicit_profile_fields(): void
    {
        [$user] = $this->createEmployee();

        $this->withToken($user->createToken('mobile')->plainTextToken)
            ->getJson('/api/employee/profile')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.employee.employee_code', 'EMP-001')
            ->assertJsonPath('data.employee.full_name', 'Employee One')
            ->assertJsonPath('data.employee.position', 'Barista')
            ->assertJsonPath('data.employee.phone_number', '08123456789')
            ->assertJsonPath('data.employee.is_active', true)
            ->assertJsonPath('data.account.username', $user->username)
            ->assertJsonPath('data.account.email', $user->email)
            ->assertJsonPath('data.account.role', 'employee')
            ->assertJsonMissingPath('data.employee.pin_code')
            ->assertJsonMissingPath('data.employee.user_id')
            ->assertJsonMissingPath('data.account.password');
    }

    public function test_other_roles_cannot_read_employee_profile(): void
    {
        $admin = $this->createUser('admin');

        $this->withToken($admin->createToken('web')->plainTextToken)
            ->getJson('/api/employee/profile')
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN');
    }

    public function test_employee_profile_route_requires_authentication(): void
    {
        $this->getJson('/api/employee/profile')
            ->assertUnauthorized()
            ->assertJsonPath('error', 'UNAUTHENTICATED');
    }

    public function test_employee_profile_has_no_write_endpoint(): void
    {
        [$user] = $this->createEmployee();

        $this->withToken($user->createToken('mobile')->plainTextToken)
            ->patchJson('/api/employee/profile', ['position' => 'Manager'])
            ->assertStatus(405);
    }

    public function test_user_without_linked_employee_profile_cannot_read_profile(): void
    {
        $user = $this->createUser();

        $this->withToken($user->createToken('mobile')->plainTextToken)
            ->getJson('/api/employee/profile')
            ->assertNotFound();
    }

    private function createEmployee(): array
    {
        $user = $this->createUser();
        $employeeId = DB::table('employees')->insertGetId([
            'user_id' => $user->id,
            'employee_code' => 'EMP-001',
            'full_name' => 'Employee One',
            'position' => 'Barista',
            'phone_number' => '08123456789',
            'pin_code' => '9321',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$user, $employeeId];
    }

    private function createUser(string $role = 'employee'): User
    {
        $this->sequence++;
        $suffix = $this->sequence;

        return User::create([
            'username' => "user{$suffix}",
            'email' => "employee{$suffix}@example.test",
            'password' => 'secret-password',
            'role' => $role,
        ]);
    }
}
