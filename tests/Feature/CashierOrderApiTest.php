<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CashierOrderApiTest extends TestCase
{
    private User $cashierDeviceUser;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');

        $this->createSchema();
        $this->seedData();

        $this->cashierDeviceUser = User::query()->create([
            'username' => 'pos_device',
            'email' => 'pos@example.test',
            'password' => bcrypt('password'),
            'role' => 'cashier',
        ]);
        Sanctum::actingAs($this->cashierDeviceUser);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_authentication_and_role_guards_for_order_endpoints(): void
    {
        $shiftId = $this->openActiveShift();
        $orderId = (int) DB::table('orders')->insertGetId([
            'invoice_code' => 'CKB-csh-001-03-12-26-AUTH01',
            'cashier_shift_id' => $shiftId,
            'cashier_id' => 1,
            'cashier_name_snapshot' => 'Cece Kasir',
            'store_name_snapshot' => 'Warkop Cak Kebo',
            'status' => 'completed',
            'order_type' => 'dinein',
            'gross_amount' => 5000,
            'discount_amount' => 0,
            'final_amount' => 5000,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
            'transaction_time' => '2026-12-03 03:00:00',
        ]);

        $this->app['auth']->forgetGuards();

        // Unauthenticated
        $this->postJson('/api/cashier/orders', [])->assertUnauthorized();
        $this->getJson('/api/cashier/orders')->assertUnauthorized();
        $this->getJson("/api/cashier/orders/{$orderId}")->assertUnauthorized();

        // Non-cashier role
        $admin = User::query()->create([
            'username' => 'admin_user',
            'email' => 'admin@example.test',
            'password' => bcrypt('password'),
            'role' => 'admin',
        ]);
        Sanctum::actingAs($admin);

        $this->postJson('/api/cashier/orders', [])->assertForbidden();
        $this->getJson('/api/cashier/orders')->assertForbidden();
        $this->getJson("/api/cashier/orders/{$orderId}")->assertForbidden();
        $this->getJson('/api/cashier/orders/999999')->assertForbidden();
    }

    public function test_order_creation_and_history_require_active_shift(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 10:00:00', 'Asia/Jakarta'));

        $this->postJson('/api/cashier/orders', [
            'invoice_code' => 'CKB-csh-001-03-12-26-ABC123',
            'order_type' => 'dinein',
            'payment_method' => 'cash',
            'items' => [
                ['product_id' => 3, 'quantity' => 1],
            ],
        ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'NO_ACTIVE_SHIFT');

        $this->getJson('/api/cashier/orders')
            ->assertStatus(409)
            ->assertJsonPath('code', 'NO_ACTIVE_SHIFT');
    }

    public function test_invoice_format_employee_code_and_date_validation(): void
    {
        $this->openActiveShift();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 10:00:00', 'Asia/Jakarta'));

        // Invalid format (lowercase random)
        $this->postJson('/api/cashier/orders', [
            'invoice_code' => 'CKB-csh-001-03-12-26-abc123',
            'order_type' => 'dinein',
            'payment_method' => 'cash',
            'items' => [['product_id' => 3, 'quantity' => 1]],
        ])->assertStatus(422);

        // Wrong employee code
        $this->postJson('/api/cashier/orders', [
            'invoice_code' => 'CKB-csh-999-03-12-26-ABC123',
            'order_type' => 'dinein',
            'payment_method' => 'cash',
            'items' => [['product_id' => 3, 'quantity' => 1]],
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'INVALID_INVOICE_EMPLOYEE_CODE');

        // Wrong date for new order
        $this->postJson('/api/cashier/orders', [
            'invoice_code' => 'CKB-csh-001-02-12-26-ABC123',
            'order_type' => 'dinein',
            'payment_method' => 'cash',
            'items' => [['product_id' => 3, 'quantity' => 1]],
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'INVALID_INVOICE_DATE');
    }

    public function test_valid_order_computes_server_price_ignores_client_totals_and_cash_change_and_deducts_stock(): void
    {
        $shiftId = $this->openActiveShift();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 11:15:00', 'Asia/Jakarta'));

        $response = $this->postJson('/api/cashier/orders', [
            'invoice_code' => 'CKB-csh-001-03-12-26-A1B2C3',
            'order_type' => 'dinein',
            'payment_method' => 'qris',
            // Client tampered / disallowed fields must be ignored:
            'cash_received' => 100000,
            'change_amount' => 28000,
            'gross_amount' => 1,
            'discount_amount' => 5000,
            'final_amount' => 1,
            'cashier_id' => 999,
            'cashier_shift_id' => 999,
            'store_name_snapshot' => 'Toko Palsu',
            'transaction_time' => '2020-01-01T00:00:00Z',
            'items' => [
                [
                    'product_id' => 1, // recipe: 18000 + option 3000 = 21000 * 2 = 42000
                    'quantity' => 2,
                    'unit_price' => 100,
                    'option_value_ids' => [2],
                ],
                [
                    'product_id' => 2, // static: 15000 * 1 = 15000
                    'quantity' => 1,
                ],
                [
                    'product_id' => 3, // untracked: 5000 * 3 = 15000
                    'quantity' => 3,
                ],
            ],
        ])
            ->assertCreated()
            ->assertJsonPath('replayed', false)
            ->assertJsonPath('data.invoice_code', 'CKB-csh-001-03-12-26-A1B2C3')
            ->assertJsonPath('data.cashier_shift_id', $shiftId)
            ->assertJsonPath('data.cashier_id', 1)
            ->assertJsonPath('data.cashier_name_snapshot', 'Cece Kasir')
            ->assertJsonPath('data.store_name_snapshot', 'Warkop Cak Kebo')
            ->assertJsonPath('data.gross_amount', 72000)
            ->assertJsonPath('data.discount_amount', 0)
            ->assertJsonPath('data.final_amount', 72000)
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.payment_status', 'paid')
            ->assertJsonPath('data.items.0.unit_price', 18000)
            ->assertJsonPath('data.items.0.option_price', 3000)
            ->assertJsonPath('data.items.0.subtotal', 42000)
            ->assertJsonPath('data.items.0.variant_summary_snapshot', 'Level Es: Extra Shot');

        $response->assertJsonMissingPath('data.cash_received');
        $response->assertJsonMissingPath('data.change_amount');

        $this->assertSame(210, (int) DB::table('raw_materials')->where('id', 1)->value('current_stock'));
        $this->assertSame(4, (int) DB::table('products')->where('id', 2)->value('stock'));
        $this->assertSame(0, (int) DB::table('products')->where('id', 3)->value('stock'));

        $order = Order::with('cashierShift')->findOrFail($response->json('data.id'));
        $this->assertSame($shiftId, $order->cashierShift->id);
        $this->assertSame(72000, (int) $order->cashierShift->total_sales_qris);
    }

    public function test_cash_is_accepted_and_transfer_is_rejected_for_new_pos_orders(): void
    {
        $this->openActiveShift();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 10:00:00', 'Asia/Jakarta'));

        $this->postJson('/api/cashier/orders', [
            'invoice_code' => 'CKB-csh-001-03-12-26-CASH01',
            'order_type' => 'takeaway',
            'payment_method' => 'cash',
            'items' => [['product_id' => 3, 'quantity' => 2]],
        ])
            ->assertCreated()
            ->assertJsonPath('data.payment_method', 'cash')
            ->assertJsonPath('data.final_amount', 10000);

        $this->postJson('/api/cashier/orders', [
            'invoice_code' => 'CKB-csh-001-03-12-26-TRNS01',
            'order_type' => 'dinein',
            'payment_method' => 'transfer',
            'items' => [['product_id' => 3, 'quantity' => 1]],
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['payment_method']);
    }

    public function test_insufficient_stock_rolls_back_entire_transaction(): void
    {
        $this->openActiveShift();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 10:00:00', 'Asia/Jakarta'));

        $this->postJson('/api/cashier/orders', [
            'invoice_code' => 'CKB-csh-001-03-12-26-FAIL01',
            'order_type' => 'dinein',
            'payment_method' => 'cash',
            'items' => [
                ['product_id' => 2, 'quantity' => 2],
                ['product_id' => 1, 'quantity' => 99, 'option_value_ids' => [1]],
            ],
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'INSUFFICIENT_STOCK');

        $this->assertSame(5, (int) DB::table('products')->where('id', 2)->value('stock'));
        $this->assertSame(250, (int) DB::table('raw_materials')->where('id', 1)->value('current_stock'));
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_unavailable_invalid_product_and_option_validations(): void
    {
        $this->openActiveShift();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 10:00:00', 'Asia/Jakarta'));

        // Non-existent product
        $this->postJson('/api/cashier/orders', [
            'invoice_code' => 'CKB-csh-001-03-12-26-ERR001',
            'order_type' => 'dinein',
            'payment_method' => 'cash',
            'items' => [['product_id' => 9999, 'quantity' => 1]],
        ])->assertStatus(422)->assertJsonPath('code', 'PRODUCT_UNAVAILABLE');

        // Disabled product
        $this->postJson('/api/cashier/orders', [
            'invoice_code' => 'CKB-csh-001-03-12-26-ERR002',
            'order_type' => 'dinein',
            'payment_method' => 'cash',
            'items' => [['product_id' => 4, 'quantity' => 1]],
        ])->assertStatus(422)->assertJsonPath('code', 'PRODUCT_UNAVAILABLE');

        // Sold out product
        $this->postJson('/api/cashier/orders', [
            'invoice_code' => 'CKB-csh-001-03-12-26-ERR003',
            'order_type' => 'dinein',
            'payment_method' => 'cash',
            'items' => [['product_id' => 5, 'quantity' => 1]],
        ])->assertStatus(422)->assertJsonPath('code', 'PRODUCT_UNAVAILABLE');

        // Missing required option
        $this->postJson('/api/cashier/orders', [
            'invoice_code' => 'CKB-csh-001-03-12-26-ERR004',
            'order_type' => 'dinein',
            'payment_method' => 'cash',
            'items' => [['product_id' => 1, 'quantity' => 1]],
        ])->assertStatus(422)->assertJsonPath('code', 'REQUIRED_OPTION_MISSING');

        // Option belonging to another product
        $this->postJson('/api/cashier/orders', [
            'invoice_code' => 'CKB-csh-001-03-12-26-ERR005',
            'order_type' => 'dinein',
            'payment_method' => 'cash',
            'items' => [[
                'product_id' => 1,
                'quantity' => 1,
                'option_value_ids' => [1, 3],
            ]],
        ])->assertStatus(422)->assertJsonPath('code', 'INVALID_PRODUCT_OPTION');

        // Exceeding max_choices
        $this->postJson('/api/cashier/orders', [
            'invoice_code' => 'CKB-csh-001-03-12-26-ERR006',
            'order_type' => 'dinein',
            'payment_method' => 'cash',
            'items' => [[
                'product_id' => 1,
                'quantity' => 1,
                'option_value_ids' => [1, 2],
            ]],
        ])->assertStatus(422)->assertJsonPath('code', 'OPTION_MAX_CHOICES_EXCEEDED');
    }

    public function test_invoice_idempotency_retry_even_next_day_and_reuse_detection(): void
    {
        $this->openActiveShift();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 23:59:00', 'Asia/Jakarta'));

        $payload = [
            'invoice_code' => 'CKB-csh-001-03-12-26-IDEM01',
            'order_type' => 'dinein',
            'payment_method' => 'cash',
            'items' => [
                ['product_id' => 2, 'quantity' => 2],
                ['product_id' => 1, 'quantity' => 1, 'option_value_ids' => [2]],
            ],
        ];

        $first = $this->postJson('/api/cashier/orders', $payload)
            ->assertCreated()
            ->assertJsonPath('replayed', false);

        // Retry on the next calendar day with re-ordered items must still replay cleanly (200)
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-04 00:02:00', 'Asia/Jakarta'));
        $retryPayload = [
            'invoice_code' => 'CKB-csh-001-03-12-26-IDEM01',
            'order_type' => 'dinein',
            'payment_method' => 'cash',
            'items' => [
                ['product_id' => 1, 'quantity' => 1, 'option_value_ids' => [2]],
                ['product_id' => 2, 'quantity' => 2],
            ],
        ];

        $retry = $this->postJson('/api/cashier/orders', $retryPayload)
            ->assertOk()
            ->assertJsonPath('replayed', true);

        $this->assertSame($first->json('data.id'), $retry->json('data.id'));
        $this->assertDatabaseCount('orders', 1);
        $this->assertSame(3, (int) DB::table('products')->where('id', 2)->value('stock'));
        $this->assertSame(230, (int) DB::table('raw_materials')->where('id', 1)->value('current_stock'));

        // Same invoice_code with different payload -> 409 INVOICE_CODE_REUSED
        $this->postJson('/api/cashier/orders', [
            'invoice_code' => 'CKB-csh-001-03-12-26-IDEM01',
            'order_type' => 'dinein',
            'payment_method' => 'cash',
            'items' => [
                ['product_id' => 2, 'quantity' => 1],
            ],
        ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'INVOICE_CODE_REUSED');
    }

    public function test_cross_shift_invoice_reuse_is_rejected_even_with_identical_payload(): void
    {
        // Closed previous shift with an existing order
        $closedShiftId = (int) DB::table('cashier_shifts')->insertGetId([
            'cashier_id' => 1,
            'start_time' => '2026-12-02 01:00:00',
            'end_time' => '2026-12-02 09:00:00',
            'status' => 'closed',
        ]);

        $orderId = (int) DB::table('orders')->insertGetId([
            'invoice_code' => 'CKB-csh-001-02-12-26-XSHIFT',
            'cashier_shift_id' => $closedShiftId,
            'cashier_id' => 1,
            'cashier_name_snapshot' => 'Cece Kasir',
            'store_name_snapshot' => 'Warkop Cak Kebo',
            'status' => 'completed',
            'order_type' => 'dinein',
            'gross_amount' => 5000,
            'discount_amount' => 0,
            'final_amount' => 5000,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
            'transaction_time' => '2026-12-02 04:00:00',
        ]);

        DB::table('order_items')->insert([
            'order_id' => $orderId,
            'product_id' => 3,
            'product_name_snapshot' => 'Air Mineral',
            'variant_summary_snapshot' => null,
            'quantity' => 1,
            'unit_price' => 5000,
            'option_price' => 0,
            'subtotal' => 5000,
            'discount_amount' => 0,
            'final_subtotal' => 5000,
        ]);

        // Open a new shift for the same cashier employee and attempt to replay the old shift's invoice
        $this->openActiveShift();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 10:00:00', 'Asia/Jakarta'));

        $this->postJson('/api/cashier/orders', [
            'invoice_code' => 'CKB-csh-001-02-12-26-XSHIFT',
            'order_type' => 'dinein',
            'payment_method' => 'cash',
            'items' => [
                ['product_id' => 3, 'quantity' => 1],
            ],
        ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'INVOICE_CODE_REUSED');
    }

    public function test_cashier_order_history_returns_only_active_shift_orders_and_protects_other_shifts(): void
    {
        // Closed previous shift with historical transfer order
        $closedShiftId = (int) DB::table('cashier_shifts')->insertGetId([
            'cashier_id' => 1,
            'start_time' => '2026-12-02 01:00:00',
            'end_time' => '2026-12-02 09:00:00',
            'status' => 'closed',
        ]);

        $otherShiftOrderId = (int) DB::table('orders')->insertGetId([
            'invoice_code' => 'CKB-csh-001-02-12-26-OLD001',
            'cashier_shift_id' => $closedShiftId,
            'cashier_id' => 1,
            'cashier_name_snapshot' => 'Cece Kasir',
            'store_name_snapshot' => 'Warkop Cak Kebo',
            'status' => 'completed',
            'order_type' => 'dinein',
            'gross_amount' => 15000,
            'discount_amount' => 0,
            'final_amount' => 15000,
            'payment_method' => 'transfer',
            'payment_status' => 'paid',
            'transaction_time' => '2026-12-02 04:00:00',
        ]);

        $activeShiftId = $this->openActiveShift();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 10:00:00', 'Asia/Jakarta'));

        $created = $this->postJson('/api/cashier/orders', [
            'invoice_code' => 'CKB-csh-001-03-12-26-HST001',
            'order_type' => 'dinein',
            'payment_method' => 'cash',
            'items' => [
                ['product_id' => 1, 'quantity' => 1, 'option_value_ids' => [2]],
            ],
        ])->assertCreated();

        $activeOrderId = $created->json('data.id');

        // List includes only active shift order
        $this->getJson('/api/cashier/orders')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $activeOrderId)
            ->assertJsonPath('data.0.cashier_shift_id', $activeShiftId)
            ->assertJsonPath('meta.total', 1);

        // Detail for active shift order includes snapshots
        $this->getJson("/api/cashier/orders/{$activeOrderId}")
            ->assertOk()
            ->assertJsonPath('data.invoice_code', 'CKB-csh-001-03-12-26-HST001')
            ->assertJsonPath('data.items.0.product_name_snapshot', 'Es Kopi Susu')
            ->assertJsonPath('data.items.0.variant_summary_snapshot', 'Level Es: Extra Shot');

        // Detail for another shift order is inaccessible (404)
        $this->getJson("/api/cashier/orders/{$otherShiftOrderId}")
            ->assertNotFound()
            ->assertJsonPath('code', 'ORDER_NOT_FOUND');
    }

    private function openActiveShift(): int
    {
        return (int) DB::table('cashier_shifts')->insertGetId([
            'cashier_id' => 1,
            'start_time' => '2026-12-03 01:00:00',
            'starting_cash' => 100000,
            'total_sales_cash' => 0,
            'total_sales_qris' => 0,
            'total_sales_transfer' => 0,
            'status' => 'open',
        ]);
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

        Schema::create('employees', function (Blueprint $table): void {
            $table->id();
            $table->string('employee_code')->unique();
            $table->string('full_name');
            $table->string('position');
            $table->boolean('is_active')->default(true);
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

        Schema::create('raw_materials', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('unit_measurement');
            $table->bigInteger('current_stock')->default(0);
            $table->bigInteger('minimum_stock')->default(0);
            $table->timestampsTz();
        });

        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('category_id');
            $table->string('name');
            $table->bigInteger('base_price')->default(0);
            $table->bigInteger('stock')->default(0);
            $table->string('stock_type')->default('static');
            $table->string('status')->default('available');
            $table->timestampsTz();
        });

        Schema::create('product_recipes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id');
            $table->foreignId('raw_material_id');
            $table->integer('amount_needed');
        });

        Schema::create('product_option_groups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id');
            $table->string('group_name');
            $table->boolean('is_required')->default(false);
            $table->integer('max_choices')->default(1);
        });

        Schema::create('product_option_values', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('option_group_id');
            $table->string('option_name');
            $table->bigInteger('extra_price')->default(0);
        });

        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->string('invoice_code')->unique();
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

        Schema::create('order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id');
            $table->foreignId('product_id')->nullable();
            $table->string('product_name_snapshot');
            $table->text('variant_summary_snapshot')->nullable();
            $table->integer('quantity');
            $table->bigInteger('unit_price');
            $table->bigInteger('option_price')->default(0);
            $table->bigInteger('subtotal');
            $table->bigInteger('discount_amount')->default(0);
            $table->bigInteger('final_subtotal');
        });

        Schema::create('order_item_options', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_item_id');
            $table->foreignId('option_value_id')->nullable();
            $table->string('option_group_name_snapshot');
            $table->string('option_name_snapshot');
            $table->bigInteger('extra_price_snapshot')->default(0);
        });
    }

    private function seedData(): void
    {
        DB::table('employees')->insert([
            'id' => 1,
            'employee_code' => 'csh-001',
            'full_name' => 'Cece Kasir',
            'position' => 'Cashier',
            'is_active' => true,
        ]);

        DB::table('raw_materials')->insert([
            'id' => 1,
            'name' => 'Biji Kopi',
            'unit_measurement' => 'gram',
            'current_stock' => 250,
            'minimum_stock' => 50,
        ]);

        DB::table('products')->insert([
            ['id' => 1, 'category_id' => 1, 'name' => 'Es Kopi Susu', 'base_price' => 18000, 'stock' => 0, 'stock_type' => 'recipe', 'status' => 'available'],
            ['id' => 2, 'category_id' => 1, 'name' => 'Roti Bakar', 'base_price' => 15000, 'stock' => 5, 'stock_type' => 'static', 'status' => 'available'],
            ['id' => 3, 'category_id' => 1, 'name' => 'Air Mineral', 'base_price' => 5000, 'stock' => 0, 'stock_type' => 'untracked', 'status' => 'available'],
            ['id' => 4, 'category_id' => 1, 'name' => 'Menu Disabled', 'base_price' => 10000, 'stock' => 0, 'stock_type' => 'untracked', 'status' => 'disabled'],
            ['id' => 5, 'category_id' => 1, 'name' => 'Menu Sold Out', 'base_price' => 10000, 'stock' => 0, 'stock_type' => 'untracked', 'status' => 'sold_out'],
        ]);

        DB::table('product_recipes')->insert([
            'id' => 1,
            'product_id' => 1,
            'raw_material_id' => 1,
            'amount_needed' => 20,
        ]);

        DB::table('product_option_groups')->insert([
            ['id' => 1, 'product_id' => 1, 'group_name' => 'Level Es', 'is_required' => true, 'max_choices' => 1],
            ['id' => 2, 'product_id' => 2, 'group_name' => 'Topping', 'is_required' => false, 'max_choices' => 1],
        ]);

        DB::table('product_option_values')->insert([
            ['id' => 1, 'option_group_id' => 1, 'option_name' => 'Normal Ice', 'extra_price' => 0],
            ['id' => 2, 'option_group_id' => 1, 'option_name' => 'Extra Shot', 'extra_price' => 3000],
            ['id' => 3, 'option_group_id' => 2, 'option_name' => 'Keju', 'extra_price' => 4000],
        ]);
    }
}
