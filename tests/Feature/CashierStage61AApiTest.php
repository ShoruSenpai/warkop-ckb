<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class CashierStage61AApiTest extends TestCase
{
    private User $cashierUser;
    private User $ownerUser;
    private User $adminUser;
    private User $employeeUser;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');

        $this->createSchema();
        $this->seedUsersAndStore();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_terminal_logout_requires_credentials_and_rejects_invalid_or_non_supervisor_accounts(): void
    {
        $token = $this->cashierUser->createToken('cashier:' . Str::uuid(), ['pos:submit', 'pos:read'])->plainTextToken;

        // Missing credentials
        $this->withToken($token)
            ->postJson('/api/cashier/terminal/logout', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'password']);

        // Wrong password
        $this->withToken($token)
            ->postJson('/api/cashier/terminal/logout', [
                'email' => $this->ownerUser->email,
                'password' => 'wrong-password',
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'INVALID_SUPERVISOR_CREDENTIALS');

        // Employee account rejected
        $this->withToken($token)
            ->postJson('/api/cashier/terminal/logout', [
                'email' => $this->employeeUser->email,
                'password' => 'secret123',
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'INVALID_SUPERVISOR_CREDENTIALS');

        // Cashier account rejected
        $this->withToken($token)
            ->postJson('/api/cashier/terminal/logout', [
                'email' => $this->cashierUser->email,
                'password' => 'secret123',
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'INVALID_SUPERVISOR_CREDENTIALS');

        // Token must still be valid
        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->getJson('/api/cashier/store-status')
            ->assertOk();
    }

    public function test_terminal_logout_is_blocked_when_active_shift_exists_without_revoking_token(): void
    {
        $token = $this->cashierUser->createToken('cashier:' . Str::uuid(), ['pos:submit', 'pos:read'])->plainTextToken;

        DB::table('cashier_shifts')->insert([
            'cashier_id' => 1,
            'start_time' => '2026-12-03 01:00:00',
            'status' => 'open',
        ]);

        $this->withToken($token)
            ->postJson('/api/cashier/terminal/logout', [
                'email' => $this->adminUser->email,
                'password' => 'secret123',
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'ACTIVE_SHIFT_EXISTS');

        $this->assertDatabaseCount('personal_access_tokens', 1);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->getJson('/api/cashier/shifts/current')
            ->assertOk();
    }

    public function test_terminal_logout_with_valid_owner_or_admin_revokes_only_current_device_token(): void
    {
        $device1Token = $this->cashierUser->createToken('cashier:' . Str::uuid(), ['pos:submit', 'pos:read'])->plainTextToken;
        $device2Token = $this->cashierUser->createToken('cashier:' . Str::uuid(), ['pos:submit', 'pos:read'])->plainTextToken;

        // Owner verifies logout for device 1
        $this->withToken($device1Token)
            ->postJson('/api/cashier/terminal/logout', [
                'email' => $this->ownerUser->email,
                'password' => 'secret123',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        // No token created for owner/admin
        $this->assertSame(0, $this->ownerUser->tokens()->count());
        $this->assertSame(0, $this->adminUser->tokens()->count());

        // Device 1 token is revoked
        $this->app['auth']->forgetGuards();
        $this->withToken($device1Token)
            ->getJson('/api/cashier/store-status')
            ->assertUnauthorized();

        // Device 2 token is still active and can logout with Admin credentials
        $this->app['auth']->forgetGuards();
        $this->withToken($device2Token)
            ->getJson('/api/cashier/store-status')
            ->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withToken($device2Token)
            ->postJson('/api/cashier/terminal/logout', [
                'email' => $this->adminUser->email,
                'password' => 'secret123',
            ])
            ->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withToken($device2Token)
            ->getJson('/api/cashier/store-status')
            ->assertUnauthorized();
    }

    public function test_terminal_logout_rate_limiting(): void
    {
        $token = $this->cashierUser->createToken('cashier:' . Str::uuid(), ['pos:submit', 'pos:read'])->plainTextToken;
        RateLimiter::clear("cashier-terminal-logout:{$this->cashierUser->id}|127.0.0.1");

        for ($i = 0; $i < 5; $i++) {
            $this->withToken($token)
                ->postJson('/api/cashier/terminal/logout', [
                    'email' => $this->ownerUser->email,
                    'password' => 'wrong',
                ])
                ->assertStatus(422);
        }

        $this->withToken($token)
            ->postJson('/api/cashier/terminal/logout', [
                'email' => $this->ownerUser->email,
                'password' => 'secret123',
            ])
            ->assertStatus(429)
            ->assertJsonPath('code', 'TOO_MANY_LOGOUT_ATTEMPTS');
    }

    public function test_sanctum_expiration_policy_by_role_and_cashier_device_isolation(): void
    {
        $start = CarbonImmutable::parse('2026-12-01 08:00:00', 'Asia/Jakarta');
        CarbonImmutable::setTestNow($start);

        $employeeToken = $this->employeeUser->createToken('mobile:' . Str::uuid(), ['attendance:read'])->plainTextToken;
        $adminToken = $this->adminUser->createToken('web', ['manage:products'])->plainTextToken;
        $ownerToken = $this->ownerUser->createToken('web', ['*'])->plainTextToken;

        // Login two cashier devices via /api/login
        $deviceAId = (string) Str::uuid();
        $deviceBId = (string) Str::uuid();

        $cashierTokenA = $this->postJson('/api/login', [
            'email' => $this->cashierUser->email,
            'password' => 'secret123',
            'device_name' => 'mobile',
            'device_id' => $deviceAId,
        ])->assertOk()->json('data.token');

        $cashierTokenB = $this->postJson('/api/login', [
            'email' => $this->cashierUser->email,
            'password' => 'secret123',
            'device_name' => 'mobile',
            'device_id' => $deviceBId,
        ])->assertOk()->json('data.token');

        // Advance past 1,440 minutes (e.g., 10 days later)
        CarbonImmutable::setTestNow($start->addDays(10));

        // Employee, Admin, Owner tokens must be expired
        $this->app['auth']->forgetGuards();
        $this->withToken($employeeToken)->getJson('/api/categories')->assertUnauthorized();

        $this->app['auth']->forgetGuards();
        $this->withToken($adminToken)->getJson('/api/categories')->assertUnauthorized();

        $this->app['auth']->forgetGuards();
        $this->withToken($ownerToken)->getJson('/api/categories')->assertUnauthorized();

        // Both Cashier tokens remain valid past 1,440 minutes
        $this->app['auth']->forgetGuards();
        $this->withToken($cashierTokenA)->getJson('/api/cashier/store-status')->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withToken($cashierTokenB)->getJson('/api/cashier/store-status')->assertOk();

        // Re-logging in Device A replaces only Device A's token, not Device B's token
        $newCashierTokenA = $this->postJson('/api/login', [
            'email' => $this->cashierUser->email,
            'password' => 'secret123',
            'device_name' => 'mobile',
            'device_id' => $deviceAId,
        ])->assertOk()->json('data.token');

        $this->app['auth']->forgetGuards();
        $this->withToken($cashierTokenA)->getJson('/api/cashier/store-status')->assertUnauthorized();

        $this->app['auth']->forgetGuards();
        $this->withToken($newCashierTokenA)->getJson('/api/cashier/store-status')->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withToken($cashierTokenB)->getJson('/api/cashier/store-status')->assertOk();
    }

    public function test_store_status_endpoint_returns_open_closed_and_force_closed_states(): void
    {
        $cashierToken = $this->cashierUser->createToken('cashier:' . Str::uuid(), ['pos:read'])->plainTextToken;
        $adminToken = $this->adminUser->createToken('web', ['*'])->plainTextToken;

        // Non-cashier role forbidden
        $this->withToken($adminToken)
            ->getJson('/api/cashier/store-status')
            ->assertForbidden();

        // Automatic open (10:00 WIB)
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 10:00:00', 'Asia/Jakarta'));
        $this->app['auth']->forgetGuards();
        $this->withToken($cashierToken)
            ->getJson('/api/cashier/store-status')
            ->assertOk()
            ->assertJsonPath('data.is_open', true)
            ->assertJsonPath('data.operational_status', 'open')
            ->assertJsonPath('data.operation_mode', 'automatic')
            ->assertJsonPath('data.reason', null);

        // Automatic closed (23:00 WIB)
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 23:00:00', 'Asia/Jakarta'));
        $this->app['auth']->forgetGuards();
        $this->withToken($cashierToken)
            ->getJson('/api/cashier/store-status')
            ->assertOk()
            ->assertJsonPath('data.is_open', false)
            ->assertJsonPath('data.operational_status', 'closed');

        // Force closed
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 10:00:00', 'Asia/Jakarta'));
        DB::table('store_operation_settings')->where('id', 1)->update([
            'force_closed_until' => CarbonImmutable::parse('2026-12-03 12:00:00', 'Asia/Jakarta')->format('Y-m-d H:i:s'),
            'force_close_reason' => 'Pemeliharaan listrik',
        ]);

        $this->app['auth']->forgetGuards();
        $this->withToken($cashierToken)
            ->getJson('/api/cashier/store-status')
            ->assertOk()
            ->assertJsonPath('data.is_open', false)
            ->assertJsonPath('data.operational_status', 'force_closed')
            ->assertJsonPath('data.reason', 'Pemeliharaan listrik');
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('username')->unique();
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role');
            $table->rememberToken();
            $table->timestampsTz();
        });

        Schema::create('personal_access_tokens', function (Blueprint $table): void {
            $table->id();
            $table->morphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('employees', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable();
            $table->string('employee_code')->unique();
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

        Schema::create('cashier_shifts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cashier_id');
            $table->foreignId('employee_schedule_id')->nullable();
            $table->string('schedule_name_snapshot')->nullable();
            $table->date('schedule_date')->nullable();
            $table->time('scheduled_start_time')->nullable();
            $table->time('scheduled_end_time')->nullable();
            $table->timestampTz('start_time');
            $table->timestampTz('end_time')->nullable();
            $table->bigInteger('starting_cash')->default(0);
            $table->bigInteger('ending_cash')->nullable();
            $table->bigInteger('total_sales_cash')->default(0);
            $table->bigInteger('total_sales_qris')->default(0);
            $table->bigInteger('total_sales_transfer')->default(0);
            $table->string('status')->default('open');
            $table->timestampsTz();
        });

        Schema::create('store_operation_settings', function (Blueprint $table): void {
            $table->smallInteger('id')->primary();
            $table->string('operation_mode')->default('automatic');
            $table->boolean('manual_is_open')->default(true);
            $table->time('open_time')->default('08:00:00');
            $table->time('close_time')->default('22:00:00');
            $table->timestampTz('force_closed_until')->nullable();
            $table->string('force_close_reason')->nullable();
            $table->foreignId('force_closed_by_user_id')->nullable();
            $table->foreignId('updated_by_user_id')->nullable();
            $table->timestampsTz();
        });

        Schema::create('categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->timestampsTz();
        });
    }

    private function seedUsersAndStore(): void
    {
        $this->ownerUser = User::query()->create([
            'username' => 'owner_user',
            'email' => 'owner@example.test',
            'password' => bcrypt('secret123'),
            'role' => 'owner',
        ]);

        $this->adminUser = User::query()->create([
            'username' => 'admin_user',
            'email' => 'admin@example.test',
            'password' => bcrypt('secret123'),
            'role' => 'admin',
        ]);

        $this->employeeUser = User::query()->create([
            'username' => 'employee_user',
            'email' => 'employee@example.test',
            'password' => bcrypt('secret123'),
            'role' => 'employee',
        ]);

        $this->cashierUser = User::query()->create([
            'username' => 'cashier_pos',
            'email' => 'cashier@example.test',
            'password' => bcrypt('secret123'),
            'role' => 'cashier',
        ]);

        DB::table('store_operation_settings')->insert([
            'id' => 1,
            'operation_mode' => 'automatic',
            'manual_is_open' => true,
            'open_time' => '08:00:00',
            'close_time' => '22:00:00',
        ]);
    }
}

