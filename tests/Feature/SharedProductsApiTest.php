<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SharedProductsApiTest extends TestCase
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
            $table->string('username')->unique();
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role');
            $table->rememberToken();
            $table->timestampsTz();
        });

        Schema::create('categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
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
            $table->text('description')->nullable();
            $table->bigInteger('base_price')->default(0);
            $table->bigInteger('stock')->default(0);
            $table->string('stock_type')->default('static');
            $table->string('image_url')->nullable();
            $table->string('image_path')->nullable();
            $table->boolean('is_recommended')->default(false);
            $table->string('status')->default('available');
            $table->timestampsTz();
        });

        Schema::create('product_recipes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id');
            $table->foreignId('raw_material_id');
            $table->integer('amount_needed');
        });

        Schema::create('product_packagings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id');
            $table->string('purchase_unit');
            $table->integer('conversion_factor');
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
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

        Schema::create('product_discounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id');
        });

        Schema::create('supplier_purchase_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id');
        });

        Schema::create('order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id');
        });

        $this->seedCatalogData();
    }

    public function test_owner_and_admin_can_read_full_products_and_categories(): void
    {
        foreach (['owner', 'admin'] as $role) {
            $this->authenticateAs($role);

            $this->getJson('/api/categories')
                ->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonCount(1, 'data');

            $response = $this->getJson('/api/products')
                ->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonCount(4, 'data');

            $products = collect($response->json('data'))->keyBy('name');

            $this->assertSame(12, $products['Es Kopi Susu']['stock']);
            $this->assertArrayHasKey('recipes', $products['Es Kopi Susu']);
            $this->assertArrayHasKey('packagings', $products['Roti Bakar']);
            $this->assertSame(5, $products['Roti Bakar']['stock']);
            $this->assertNull($products['Air Mineral']['stock']);
            $this->assertTrue($products->has('Menu Nonaktif'));
        }
    }

    public function test_cashier_can_read_catalog_without_internal_data_or_disabled_products(): void
    {
        $this->authenticateAs('cashier');

        $this->getJson('/api/categories')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data');

        $response = $this->getJson('/api/products')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(3, 'data');

        $products = collect($response->json('data'))->keyBy('name');

        $this->assertFalse($products->has('Menu Nonaktif'));
        $this->assertTrue($products->has('Es Kopi Susu'));
        $this->assertTrue($products->has('Roti Bakar'));
        $this->assertTrue($products->has('Air Mineral'));

        $kopi = $products['Es Kopi Susu'];
        $this->assertSame(12, $kopi['stock']);
        $this->assertTrue($kopi['is_orderable']);
        $this->assertArrayNotHasKey('recipes', $kopi);
        $this->assertArrayNotHasKey('packagings', $kopi);
        $this->assertArrayNotHasKey('raw_material', $kopi);
        $this->assertArrayNotHasKey('hpp', $kopi);
        $this->assertSame('Level Es', $kopi['option_groups'][0]['group_name']);
        $this->assertSame(3000, $kopi['option_groups'][0]['values'][1]['extra_price']);

        $air = $products['Air Mineral'];
        $this->assertNull($air['stock']);
        $this->assertSame('sold_out', $air['status']);
        $this->assertFalse($air['is_orderable']);
    }

    public function test_admin_product_crud_remains_functional_and_forbidden_for_cashier(): void
    {
        $this->authenticateAs('cashier');
        $this->postJson('/api/products', [
            'category_id' => 1,
            'name' => 'Produk Baru',
            'base_price' => 10000,
            'stock_type' => 'untracked',
        ])->assertForbidden();

        $this->authenticateAs('admin');
        $create = $this->postJson('/api/products', [
            'category_id' => 1,
            'name' => 'Teh Tarik',
            'base_price' => 12000,
            'stock_type' => 'untracked',
        ])->assertCreated();

        $productId = $create->json('data.id');

        $this->getJson("/api/products/{$productId}")
            ->assertOk()
            ->assertJsonPath('data.name', 'Teh Tarik');

        $this->putJson("/api/products/{$productId}", [
            'category_id' => 1,
            'name' => 'Teh Tarik Spesial',
            'base_price' => 15000,
            'stock_type' => 'untracked',
            'status' => 'available',
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Teh Tarik Spesial');

        $this->deleteJson("/api/products/{$productId}")
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    private function authenticateAs(string $role): User
    {
        $user = User::query()->create([
            'username' => $role.'_'.uniqid(),
            'email' => $role.'_'.uniqid().'@example.test',
            'password' => bcrypt('password'),
            'role' => $role,
        ]);

        Sanctum::actingAs($user);

        return $user;
    }

    private function seedCatalogData(): void
    {
        DB::table('categories')->insert([
            'id' => 1,
            'name' => 'Minuman & Makanan',
        ]);

        DB::table('raw_materials')->insert([
            'id' => 1,
            'name' => 'Biji Kopi',
            'unit_measurement' => 'gram',
            'current_stock' => 250,
            'minimum_stock' => 50,
        ]);

        DB::table('products')->insert([
            [
                'id' => 1,
                'category_id' => 1,
                'name' => 'Es Kopi Susu',
                'description' => 'Kopi susu gula aren',
                'base_price' => 18000,
                'stock' => 0,
                'stock_type' => 'recipe',
                'image_url' => 'https://example.test/kopi.jpg',
                'is_recommended' => true,
                'status' => 'available',
            ],
            [
                'id' => 2,
                'category_id' => 1,
                'name' => 'Roti Bakar',
                'description' => 'Roti bakar coklat',
                'base_price' => 15000,
                'stock' => 5,
                'stock_type' => 'static',
                'image_url' => null,
                'is_recommended' => false,
                'status' => 'available',
            ],
            [
                'id' => 3,
                'category_id' => 1,
                'name' => 'Air Mineral',
                'description' => null,
                'base_price' => 5000,
                'stock' => 0,
                'stock_type' => 'untracked',
                'image_url' => null,
                'is_recommended' => false,
                'status' => 'sold_out',
            ],
            [
                'id' => 4,
                'category_id' => 1,
                'name' => 'Menu Nonaktif',
                'description' => null,
                'base_price' => 10000,
                'stock' => 0,
                'stock_type' => 'untracked',
                'image_url' => null,
                'is_recommended' => false,
                'status' => 'disabled',
            ],
        ]);

        DB::table('product_recipes')->insert([
            'id' => 1,
            'product_id' => 1,
            'raw_material_id' => 1,
            'amount_needed' => 20,
        ]);

        DB::table('product_packagings')->insert([
            'id' => 1,
            'product_id' => 2,
            'purchase_unit' => 'dus',
            'conversion_factor' => 10,
            'is_active' => true,
        ]);

        DB::table('product_option_groups')->insert([
            'id' => 1,
            'product_id' => 1,
            'group_name' => 'Level Es',
            'is_required' => true,
            'max_choices' => 1,
        ]);

        DB::table('product_option_values')->insert([
            [
                'id' => 1,
                'option_group_id' => 1,
                'option_name' => 'Normal Ice',
                'extra_price' => 0,
            ],
            [
                'id' => 2,
                'option_group_id' => 1,
                'option_name' => 'Extra Shot',
                'extra_price' => 3000,
            ],
        ]);
    }
}

