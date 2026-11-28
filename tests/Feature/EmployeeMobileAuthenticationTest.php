<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class EmployeeMobileAuthenticationTest extends TestCase
{
    private int $userSequence = 0;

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

    protected function tearDown(): void
    {
        parent::tearDown();
    }

    public function test_employee_can_log_in_with_a_persistent_installation_id(): void
    {
        [$user] = $this->createEmployee();
        $deviceId = (string) Str::uuid();

        $response = $this->postJson('/api/login', $this->loginPayload(
            $user,
            ['device_id' => $deviceId],
        ));

        $response
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.role', 'employee')
            ->assertJsonPath('data.user.employee_info.employee_code', 'EMP-001');

        $plainToken = explode('|', $response->json('data.token'), 2)[1];
        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'name' => "mobile:{$deviceId}",
            'token' => hash('sha256', $plainToken),
        ]);
    }

    public function test_conflicting_device_login_does_not_revoke_the_active_session(): void
    {
        [$user] = $this->createEmployee();
        $firstDevice = (string) Str::uuid();
        $activeToken = $user->createToken("mobile:{$firstDevice}")->plainTextToken;

        $this->postJson('/api/login', $this->loginPayload($user, [
            'device_id' => (string) Str::uuid(),
        ]))
            ->assertStatus(409)
            ->assertJsonPath('code', 'ACTIVE_SESSION_EXISTS');

        $this->withToken($activeToken)
            ->postJson('/api/logout')
            ->assertOk();
    }

    public function test_replace_session_revokes_only_previous_mobile_tokens(): void
    {
        [$user] = $this->createEmployee();
        $firstDevice = (string) Str::uuid();
        $oldMobileToken = $user->createToken("mobile:{$firstDevice}")->plainTextToken;
        $webToken = $user->createToken('web')->accessToken;

        $response = $this->postJson('/api/login', $this->loginPayload($user, [
            'device_id' => (string) Str::uuid(),
            'replace_session' => true,
        ]));

        $response->assertOk();
        $this->withToken($oldMobileToken)
            ->postJson('/api/logout')
            ->assertUnauthorized();
        $this->assertTrue($webToken->fresh() !== null);
    }

    public function test_relogin_from_the_same_installation_rotates_its_token_without_conflict(): void
    {
        [$user] = $this->createEmployee();
        $deviceId = (string) Str::uuid();
        $oldToken = $user->createToken("mobile:{$deviceId}")->plainTextToken;

        $response = $this->postJson('/api/login', $this->loginPayload($user, [
            'device_id' => $deviceId,
        ]));

        $response->assertOk();
        $this->withToken($oldToken)
            ->postJson('/api/logout')
            ->assertUnauthorized();
    }

    public function test_legacy_mobile_token_requires_explicit_replacement(): void
    {
        [$user] = $this->createEmployee();
        $legacyToken = $user->createToken('mobile')->plainTextToken;

        $this->postJson('/api/login', $this->loginPayload($user, [
            'device_id' => (string) Str::uuid(),
        ]))->assertStatus(409);

        $this->withToken($legacyToken)->postJson('/api/logout')->assertOk();
    }

    public function test_expired_mobile_tokens_do_not_block_login(): void
    {
        [$user] = $this->createEmployee();
        $expiredToken = $user->createToken('mobile')->accessToken;
        $expiredToken->forceFill(['expires_at' => now()->subMinute()])->save();

        $this->postJson('/api/login', $this->loginPayload($user, [
            'device_id' => (string) Str::uuid(),
        ]))->assertOk();
    }

    public function test_tokens_older_than_the_global_sanctum_expiry_do_not_block_login(): void
    {
        [$user] = $this->createEmployee();
        $oldToken = $user->createToken('mobile')->accessToken;
        $oldToken->forceFill([
            'expires_at' => null,
            'created_at' => now()->subDays(2),
        ])->save();

        $this->postJson('/api/login', $this->loginPayload($user, [
            'device_id' => (string) Str::uuid(),
        ]))->assertOk();
    }

    public function test_employee_mobile_login_requires_a_valid_installation_uuid(): void
    {
        [$user] = $this->createEmployee();

        $this->postJson('/api/login', $this->loginPayload($user, [
            'device_id' => null,
        ]))->assertUnprocessable();
    }

    public function test_employee_cannot_request_a_web_api_token(): void
    {
        [$user] = $this->createEmployee();

        $this->postJson('/api/login', $this->loginPayload($user, [
            'device_name' => 'web',
        ]))->assertUnprocessable();

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_employee_without_profile_or_with_inactive_profile_cannot_log_in(): void
    {
        $withoutEmployee = $this->createUser();
        $this->postJson('/api/login', $this->loginPayload($withoutEmployee, [
            'device_id' => (string) Str::uuid(),
        ]))->assertForbidden();

        [$inactiveUser] = $this->createEmployee(isActive: false);
        $this->postJson('/api/login', $this->loginPayload($inactiveUser, [
            'device_id' => (string) Str::uuid(),
        ]))->assertForbidden();
    }

    public function test_non_employee_login_keeps_existing_behavior(): void
    {
        $owner = $this->createUser(role: 'owner');

        $this->postJson('/api/login', $this->loginPayload($owner))
            ->assertOk()
            ->assertJsonPath('data.user.role', 'owner');
    }

    public function test_inactive_employee_relation_does_not_block_owner_login(): void
    {
        $owner = $this->createUser(role: 'owner');
        DB::table('employees')->insert([
            'user_id' => $owner->id,
            'employee_code' => 'EMP-OWNER',
            'full_name' => 'Owner User',
            'position' => 'Owner',
            'is_active' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->postJson('/api/login', $this->loginPayload($owner, [
            'device_name' => 'web',
            'device_id' => null,
        ]))->assertOk()->assertJsonPath('data.user.role', 'owner');
    }

    public function test_login_response_maps_employee_identity_without_internal_fields(): void
    {
        [$user] = $this->createEmployee();

        $this->postJson('/api/login', $this->loginPayload($user))
            ->assertOk()
            ->assertJsonPath('data.user.employee_info.employee_code', 'EMP-001')
            ->assertJsonPath('data.user.employee_info.full_name', 'Employee One')
            ->assertJsonMissingPath('data.user.employee_info.pin_code')
            ->assertJsonMissingPath('data.user.employee_info.user_id')
            ->assertJsonMissingPath('data.user.employee_info.created_at');
    }

    public function test_invalid_credentials_are_rejected_and_login_is_rate_limited(): void
    {
        [$user] = $this->createEmployee();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/login', $this->loginPayload($user, [
                'password' => 'incorrect-password',
                'device_id' => (string) Str::uuid(),
            ]))->assertUnauthorized();
        }

        $this->postJson('/api/login', $this->loginPayload($user, [
            'password' => 'incorrect-password',
            'device_id' => (string) Str::uuid(),
        ]))->assertStatus(429);
    }

    public function test_logout_revokes_only_the_current_bearer_token(): void
    {
        [$user] = $this->createEmployee();
        $current = $user->createToken('mobile')->plainTextToken;
        $other = $user->createToken('web')->accessToken;

        $this->withToken($current)->postJson('/api/logout')->assertOk();

        $this->assertTrue($other->fresh() !== null);
        Auth::forgetGuards();
        $this->withToken($current)->postJson('/api/logout')->assertUnauthorized();
    }

    public function test_web_login_and_logout_remain_session_based_and_keep_mobile_tokens(): void
    {
        $owner = $this->createUser(role: 'owner');
        $mobileToken = $owner->createToken('mobile')->accessToken;

        $this->post('/login', [
            'email' => $owner->email,
            'password' => 'correct-password',
        ])->assertRedirect(route('dashboard.index'));

        $this->assertAuthenticatedAs($owner, 'web');

        $this->post('/logout')->assertRedirect(route('login'));

        $this->assertGuest('web');
        $this->assertNotNull($mobileToken->fresh());
    }

    public function test_employee_web_login_remains_denied(): void
    {
        [$employee] = $this->createEmployee();

        $this->post('/login', [
            'email' => $employee->email,
            'password' => 'correct-password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest('web');
    }

    private function createEmployee(bool $isActive = true): array
    {
        $user = $this->createUser();
        $employeeId = DB::table('employees')->insertGetId([
            'user_id' => $user->id,
            'employee_code' => 'EMP-001',
            'full_name' => 'Employee One',
            'position' => 'Barista',
            'phone_number' => '08123456789',
            'pin_code' => '4321',
            'is_active' => $isActive,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$user, $employeeId];
    }

    private function createUser(string $role = 'employee'): User
    {
        $this->userSequence++;

        return User::create([
            'username' => 'employee' . $this->userSequence,
            'email' => "employee{$this->userSequence}@example.test",
            'password' => 'correct-password',
            'role' => $role,
        ]);
    }

    private function loginPayload(User $user, array $overrides = []): array
    {
        return array_replace([
            'email' => $user->email,
            'password' => 'correct-password',
            'device_name' => 'mobile',
            'device_id' => (string) Str::uuid(),
        ], $overrides);
    }
}
