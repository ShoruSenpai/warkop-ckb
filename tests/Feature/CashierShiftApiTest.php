<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CashierShiftApiTest extends TestCase
{
    private User $cashierDeviceUser;
    private string $plainToken;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');

        $this->createSchema();
        $this->seedBaseData();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_current_shift_returns_standby_when_no_active_shift(): void
    {
        $this->withToken($this->plainToken)
            ->getJson('/api/cashier/shifts/current')
            ->assertOk()
            ->assertJsonPath('data.status', 'standby')
            ->assertJsonPath('data.shift', null);
    }

    public function test_cashier_can_open_shift_with_valid_pin_even_when_late_and_current_restores_active(): void
    {
        // 09:30 WIB is after scheduled start_time 08:00:00, must still succeed without late label.
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 09:30:00', 'Asia/Jakarta'));

        $response = $this->withToken($this->plainToken)
            ->postJson('/api/cashier/shifts/open', [
                'pin_code' => '123456',
                'starting_cash' => 100000,
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.shift.cashier.full_name', 'Cece Kasir')
            ->assertJsonPath('data.shift.schedule.shift_name', 'Pagi')
            ->assertJsonPath('data.shift.starting_cash', 100000);

        $response->assertJsonMissingPath('data.shift.cashier.pin_code');
        $response->assertJsonMissingPath('data.shift.is_late');
        $response->assertJsonMissingPath('data.shift.lateness_status');

        $this->withToken($this->plainToken)
            ->getJson('/api/cashier/shifts/current')
            ->assertOk()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.shift.id', $response->json('data.shift.id'));
    }

    public function test_invalid_pin_and_rate_limiting_do_not_leak_sensitive_info(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 08:30:00', 'Asia/Jakarta'));
        RateLimiter::clear("cashier-pin:{$this->cashierDeviceUser->id}|127.0.0.1");

        for ($i = 0; $i < 5; $i++) {
            $this->withToken($this->plainToken)
                ->postJson('/api/cashier/shifts/open', ['pin_code' => '999999'])
                ->assertStatus(422)
                ->assertJsonPath('code', 'INVALID_CASHIER_PIN');
        }

        $this->withToken($this->plainToken)
            ->postJson('/api/cashier/shifts/open', ['pin_code' => '123456'])
            ->assertStatus(429)
            ->assertJsonPath('code', 'TOO_MANY_PIN_ATTEMPTS');
    }

    public function test_inactive_or_non_cashier_employee_cannot_open_shift(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 08:30:00', 'Asia/Jakarta'));

        $this->withToken($this->plainToken)
            ->postJson('/api/cashier/shifts/open', ['pin_code' => '222222'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'INVALID_CASHIER_PIN');

        $this->withToken($this->plainToken)
            ->postJson('/api/cashier/shifts/open', ['pin_code' => '333333'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'INVALID_CASHIER_PIN');
    }

    public function test_employee_without_schedule_today_cannot_open_shift(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 08:30:00', 'Asia/Jakarta'));

        $this->withToken($this->plainToken)
            ->postJson('/api/cashier/shifts/open', ['pin_code' => '444444'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'NO_SCHEDULE_TODAY');
    }

    public function test_ambiguous_schedules_are_reported_and_can_be_resolved_with_schedule_id(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 10:00:00', 'Asia/Jakarta'));

        DB::table('employee_schedules')->insert([
            'id' => 2,
            'employee_id' => 1,
            'shift_name' => 'Sore',
            'schedule_date' => '2026-12-03',
            'start_time' => '15:00:00',
            'end_time' => '22:00:00',
        ]);

        $this->withToken($this->plainToken)
            ->postJson('/api/cashier/shifts/open', ['pin_code' => '123456'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'AMBIGUOUS_SCHEDULE')
            ->assertJsonCount(2, 'data.schedules');

        $this->withToken($this->plainToken)
            ->postJson('/api/cashier/shifts/open', [
                'pin_code' => '123456',
                'schedule_id' => 2,
            ])
            ->assertCreated()
            ->assertJsonPath('data.shift.schedule.id', 2)
            ->assertJsonPath('data.shift.schedule.shift_name', 'Sore');
    }

    public function test_active_shift_cannot_be_duplicated(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 08:30:00', 'Asia/Jakarta'));

        $this->withToken($this->plainToken)
            ->postJson('/api/cashier/shifts/open', ['pin_code' => '123456'])
            ->assertCreated();

        $this->withToken($this->plainToken)
            ->postJson('/api/cashier/shifts/open', ['pin_code' => '123456'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'ACTIVE_SHIFT_EXISTS');
    }

    public function test_cannot_open_shift_when_store_is_closed(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 23:30:00', 'Asia/Jakarta'));

        $this->withToken($this->plainToken)
            ->postJson('/api/cashier/shifts/open', ['pin_code' => '123456'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'STORE_CLOSED');

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 10:00:00', 'Asia/Jakarta'));
        DB::table('store_operation_settings')->where('id', 1)->update([
            'operation_mode' => 'manual',
            'manual_is_open' => false,
        ]);

        $this->withToken($this->plainToken)
            ->postJson('/api/cashier/shifts/open', ['pin_code' => '123456'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'STORE_CLOSED');
    }

    public function test_close_shift_records_server_time_cannot_close_twice_and_preserves_device_token(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 08:30:00', 'Asia/Jakarta'));

        $open = $this->withToken($this->plainToken)
            ->postJson('/api/cashier/shifts/open', [
                'pin_code' => '123456',
                'starting_cash' => 100000,
            ])
            ->assertCreated();

        $shiftId = $open->json('data.shift.id');

        DB::table('orders')->insert([
            'invoice_code' => 'INV-TEST-1',
            'cashier_shift_id' => $shiftId,
            'cashier_id' => 1,
            'cashier_name_snapshot' => 'Cece Kasir',
            'store_name_snapshot' => 'Warkop Cak Kebo',
            'status' => 'completed',
            'order_type' => 'dinein',
            'gross_amount' => 25000,
            'discount_amount' => 0,
            'final_amount' => 25000,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
            'transaction_time' => '2026-12-03 02:00:00',
        ]);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 15:00:00', 'Asia/Jakarta'));

        $this->withToken($this->plainToken)
            ->postJson('/api/cashier/shifts/close')
            ->assertOk()
            ->assertJsonPath('data.status', 'standby')
            ->assertJsonPath('data.shift.status', 'closed')
            ->assertJsonPath('data.shift.total_sales_cash', 25000)
            ->assertJsonPath('data.shift.ending_cash', 125000);

        $this->assertDatabaseCount('personal_access_tokens', 1);

        $this->withToken($this->plainToken)
            ->getJson('/api/cashier/shifts/current')
            ->assertOk()
            ->assertJsonPath('data.status', 'standby');

        $this->withToken($this->plainToken)
            ->postJson('/api/cashier/shifts/close')
            ->assertStatus(409)
            ->assertJsonPath('code', 'NO_ACTIVE_SHIFT');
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

        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->string('invoice_code');
            $table->uuid('client_order_id')->nullable()->unique();
            $table->string('client_payload_hash')->nullable();
            $table->foreignId('cashier_shift_id');
            $table->foreignId('cashier_id')->nullable();
            $table->string('cashier_name_snapshot');
            $table->string('store_name_snapshot');
            $table->string('status');
            $table->string('order_type');
            $table->bigInteger('gross_amount');
            $table->bigInteger('discount_amount')->default(0);
            $table->bigInteger('final_amount');
            $table->string('payment_method');
            $table->string('payment_status')->default('paid');
            $table->timestampTz('transaction_time');
            $table->timestampTz('paid_at')->nullable();
            $table->timestampTz('receipt_issued_at')->nullable();
            $table->timestampsTz();
        });
    }

    private function seedBaseData(): void
    {
        $this->cashierDeviceUser = User::query()->create([
            'username' => 'pos_device_1',
            'email' => 'pos1@example.test',
            'password' => bcrypt('password'),
            'role' => 'cashier',
        ]);
        $this->plainToken = $this->cashierDeviceUser->createToken('pos-tablet', ['pos:submit', 'pos:read'])->plainTextToken;

        DB::table('store_operation_settings')->insert([
            'id' => 1,
            'operation_mode' => 'automatic',
            'manual_is_open' => true,
            'open_time' => '08:00:00',
            'close_time' => '22:00:00',
        ]);

        DB::table('employees')->insert([
            [
                'id' => 1,
                'employee_code' => 'csh-001',
                'full_name' => 'Cece Kasir',
                'position' => 'Cashier',
                'pin_code' => '123456',
                'is_active' => true,
            ],
            [
                'id' => 2,
                'employee_code' => 'csh-002',
                'full_name' => 'Kasir Nonaktif',
                'position' => 'Cashier',
                'pin_code' => '222222',
                'is_active' => false,
            ],
            [
                'id' => 3,
                'employee_code' => 'brs-001',
                'full_name' => 'Barista Satu',
                'position' => 'Barista',
                'pin_code' => '333333',
                'is_active' => true,
            ],
            [
                'id' => 4,
                'employee_code' => 'csh-003',
                'full_name' => 'Kasir Tanpa Jadwal',
                'position' => 'Kasir',
                'pin_code' => '444444',
                'is_active' => true,
            ],
        ]);

        DB::table('employee_schedules')->insert([
            'id' => 1,
            'employee_id' => 1,
            'shift_name' => 'Pagi',
            'schedule_date' => '2026-12-03',
            'start_time' => '08:00:00',
            'end_time' => '15:00:00',
        ]);
    }
}

