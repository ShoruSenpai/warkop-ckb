<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UserManagementApiTest extends TestCase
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
            $table->string('username', 20)->unique();
            $table->string('email', 50)->unique();
            $table->string('password', 255);
            $table->string('role', 20)->default('employee');
            $table->string('remember_token', 100)->nullable();
            $table->timestampsTz();
        });

        Schema::create('employees', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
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

    public function test_owner_can_list_and_inspect_accounts_without_secrets(): void
    {
        $owner = $this->createUser('owner');
        $user = $this->createLinkedAccount();
        $token = $owner->createToken('owner test')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/users')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.user.username', $user->username)
            ->assertJsonPath('data.0.employee.full_name', 'Employee One')
            ->assertJsonPath('data.0.employee.has_pin', true)
            ->assertJsonMissingPath('data.0.user.password')
            ->assertJsonMissingPath('data.0.user.remember_token')
            ->assertJsonMissingPath('data.0.employee.pin_code');

        $this->withToken($token)
            ->getJson("/api/users/{$user->id}")
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.employee.user_id', $user->id)
            ->assertJsonMissingPath('data.employee.pin_code');
    }

    public function test_users_api_requires_authentication(): void
    {
        $this->getJson('/api/users')->assertUnauthorized();
        $this->getJson('/api/employees/inactive')->assertUnauthorized();
        $this->postJson('/api/users', $this->accountPayload())->assertUnauthorized();
    }

    public function test_admin_can_read_but_cannot_mutate_accounts(): void
    {
        $admin = $this->createUser('admin');
        $user = $this->createLinkedAccount();
        $inactive = $this->createInactiveEmployee();
        $token = $admin->createToken('admin test')->plainTextToken;

        $this->withToken($token)->getJson('/api/users')->assertOk();
        $this->withToken($token)->getJson("/api/users/{$user->id}")->assertOk();
        $this->withToken($token)->getJson('/api/employees/inactive')->assertOk();
        $this->withToken($token)->postJson('/api/users', $this->accountPayload())->assertForbidden();
        $this->withToken($token)->postJson("/api/employees/{$inactive->id}/reactivate", $this->accountPayload())->assertForbidden();
        $this->withToken($token)->postJson("/api/users/{$user->id}/resign")->assertForbidden();
    }

    public function test_employee_role_cannot_read_user_management_data(): void
    {
        $employee = $this->createUser('employee');
        $token = $employee->createToken('employee test')->plainTextToken;

        $this->withToken($token)->getJson('/api/users')->assertForbidden();
        $this->withToken($token)->getJson('/api/employees/inactive')->assertForbidden();
    }

    public function test_owner_can_create_a_linked_user_and_employee_with_hashed_secrets(): void
    {
        $owner = $this->createUser('owner');
        $token = $owner->createToken('owner test')->plainTextToken;

        $response = $this->withToken($token)
            ->postJson('/api/users', $this->accountPayload());

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.username', 'new.staff')
            ->assertJsonPath('data.user.role', 'admin')
            ->assertJsonPath('data.employee.employee_code', 'EMP-101')
            ->assertJsonPath('data.employee.is_active', true)
            ->assertJsonPath('data.employee.has_pin', true)
            ->assertJsonMissingPath('data.user.password')
            ->assertJsonMissingPath('data.employee.pin_code');

        $user = User::where('username', 'new.staff')->firstOrFail();
        $employee = Employee::where('employee_code', 'EMP-101')->firstOrFail();

        $this->assertSame($user->id, $employee->user_id);
        $this->assertTrue(Hash::check('secret-password', $user->password));
        $this->assertSame('5729', $employee->pin_code);
        $this->assertSame('Lead Roaster', $employee->position);
        $this->assertSame('admin', $user->role);
    }

    public function test_create_validates_actual_column_limits_and_role_values(): void
    {
        $owner = $this->createUser('owner');
        $token = $owner->createToken('owner test')->plainTextToken;

        $this->withToken($token)->postJson('/api/users', [
            ...$this->accountPayload(),
            'username' => str_repeat('u', 21),
            'role' => 'manager',
            'employee' => [
                ...$this->accountPayload()['employee'],
                'employee_code' => str_repeat('E', 21),
                'full_name' => str_repeat('N', 101),
                'position' => str_repeat('P', 51),
                'phone_number' => str_repeat('1', 31),
                'pin_code' => str_repeat('1', 11),
            ],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors([
                'username',
                'role',
                'employee.employee_code',
                'employee.full_name',
                'employee.position',
                'employee.phone_number',
                'employee.pin_code',
            ]);
    }

    public function test_create_transaction_rolls_back_user_if_employee_insert_fails(): void
    {
        $owner = $this->createUser('owner');
        $token = $owner->createToken('owner test')->plainTextToken;
        Event::listen('eloquent.creating: '.Employee::class, function (): void {
            throw new \RuntimeException('Simulated employee write failure.');
        });

        $this->withToken($token)
            ->postJson('/api/users', $this->accountPayload())
            ->assertServerError();

        $this->assertDatabaseMissing('users', ['username' => 'new.staff']);
        $this->assertDatabaseMissing('employees', ['employee_code' => 'EMP-101']);
    }

    public function test_inactive_employee_list_contains_detached_records_only(): void
    {
        $owner = $this->createUser('owner');
        $this->createLinkedAccount();
        $inactive = $this->createInactiveEmployee();
        $token = $owner->createToken('owner test')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/employees/inactive')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $inactive->id)
            ->assertJsonPath('data.0.user_id', null)
            ->assertJsonPath('data.0.is_active', false)
            ->assertJsonPath('data.0.has_pin', true)
            ->assertJsonMissingPath('data.0.pin_code');
    }

    public function test_reactivation_links_a_new_user_to_the_existing_employee_record(): void
    {
        $owner = $this->createUser('owner');
        $employee = $this->createInactiveEmployee();
        $oldEmployeeId = $employee->id;
        $token = $owner->createToken('owner test')->plainTextToken;
        $payload = $this->accountPayload();
        $payload['username'] = 'returning.staff';
        $payload['email'] = 'returning@example.test';
        $payload['employee']['employee_code'] = $employee->employee_code;
        $payload['employee']['full_name'] = $employee->full_name;
        $payload['employee']['position'] = $employee->position;
        $payload['employee']['phone_number'] = $employee->phone_number;
        $payload['employee']['pin_code'] = '';

        $response = $this->withToken($token)
            ->postJson("/api/employees/{$employee->id}/reactivate", $payload);

        $response->assertOk()
            ->assertJsonPath('data.employee.id', $oldEmployeeId)
            ->assertJsonPath('data.employee.is_active', true)
            ->assertJsonPath('data.user.username', 'returning.staff')
            ->assertJsonMissingPath('data.employee.pin_code');

        $employee->refresh();
        $this->assertSame($oldEmployeeId, $employee->id);
        $this->assertNotNull($employee->user_id);
        $this->assertSame('8765', $employee->pin_code);
        $this->assertSame(2, User::count());
    }

    public function test_already_active_employee_cannot_be_reactivated(): void
    {
        $owner = $this->createUser('owner');
        $user = $this->createLinkedAccount();
        $employee = $user->employee;
        $token = $owner->createToken('owner test')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/employees/{$employee->id}/reactivate", $this->accountPayload())
            ->assertStatus(409);

        $this->assertSame(2, User::count());
        $this->assertSame($user->id, $employee->fresh()->user_id);
    }

    public function test_reactivation_rolls_back_new_user_if_existing_employee_update_fails(): void
    {
        $owner = $this->createUser('owner');
        $employee = $this->createInactiveEmployee();
        $token = $owner->createToken('owner test')->plainTextToken;
        Event::listen('eloquent.updating: '.Employee::class, function (): void {
            throw new \RuntimeException('Simulated employee update failure.');
        });

        $this->withToken($token)
            ->postJson("/api/employees/{$employee->id}/reactivate", $this->accountPayload())
            ->assertServerError();

        $this->assertSame(1, User::count());
        $this->assertDatabaseHas('employees', [
            'id' => $employee->id,
            'user_id' => null,
            'is_active' => false,
        ]);
    }

    public function test_resign_revokes_target_tokens_and_preserves_employee_history(): void
    {
        $owner = $this->createUser('owner');
        $user = $this->createLinkedAccount();
        $employee = $user->employee;
        $ownerToken = $owner->createToken('owner test')->plainTextToken;
        $user->createToken('old mobile session');

        $this->withToken($ownerToken)
            ->postJson("/api/users/{$user->id}/resign")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.employee.id', $employee->id)
            ->assertJsonPath('data.employee.user_id', null)
            ->assertJsonPath('data.employee.is_active', false)
            ->assertJsonMissingPath('data.employee.pin_code');

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseHas('employees', [
            'id' => $employee->id,
            'user_id' => null,
            'employee_code' => $employee->employee_code,
            'full_name' => $employee->full_name,
            'position' => $employee->position,
            'is_active' => false,
        ]);
        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_type' => User::class,
            'tokenable_id' => $user->id,
        ]);
        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_type' => User::class,
            'tokenable_id' => $owner->id,
        ]);
    }

    public function test_resign_rolls_back_if_user_cannot_be_deleted(): void
    {
        $owner = $this->createUser('owner');
        $user = $this->createLinkedAccount();
        $token = $owner->createToken('owner test')->plainTextToken;
        Event::listen('eloquent.deleting: '.User::class, function (User $deleting): void {
            if ($deleting->role === 'cashier') {
                throw new \RuntimeException('Simulated user delete failure.');
            }
        });

        $this->withToken($token)
            ->postJson("/api/users/{$user->id}/resign")
            ->assertServerError();

        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->assertDatabaseHas('employees', [
            'id' => $user->employee->id,
            'user_id' => $user->id,
            'is_active' => true,
        ]);
    }

    private function createUser(string $role): User
    {
        return User::create([
            'username' => $role.'-'.bin2hex(random_bytes(3)),
            'email' => $role.'-'.bin2hex(random_bytes(3)).'@example.test',
            'password' => 'owner-password',
            'role' => $role,
        ]);
    }

    private function createLinkedAccount(): User
    {
        $user = User::create([
            'username' => 'linked-'.bin2hex(random_bytes(3)),
            'email' => 'linked-'.bin2hex(random_bytes(3)).'@example.test',
            'password' => 'secret-password',
            'role' => 'cashier',
        ]);

        $employee = new Employee([
            'user_id' => $user->id,
            'employee_code' => 'EMP-'.bin2hex(random_bytes(4)),
            'full_name' => 'Employee One',
            'position' => 'Barista',
            'phone_number' => '08123456789',
            'is_active' => true,
        ]);
        $employee->setAttribute('pin_code', '1234');
        $employee->save();

        return $user->fresh('employee');
    }

    private function createInactiveEmployee(): Employee
    {
        $employee = new Employee([
            'user_id' => null,
            'employee_code' => 'OLD-'.bin2hex(random_bytes(4)),
            'full_name' => 'Former Employee',
            'position' => 'Barista',
            'phone_number' => '08123456780',
            'is_active' => false,
        ]);
        $employee->setAttribute('pin_code', '8765');
        $employee->save();

        return $employee;
    }

    private function accountPayload(): array
    {
        return [
            'username' => 'new.staff',
            'email' => 'new.staff@example.test',
            'password' => 'secret-password',
            'role' => 'admin',
            'employee' => [
                'employee_code' => 'EMP-101',
                'full_name' => 'New Staff',
                'position' => 'Lead Roaster',
                'phone_number' => '08123456789',
                'pin_code' => '5729',
            ],
        ];
    }
}
