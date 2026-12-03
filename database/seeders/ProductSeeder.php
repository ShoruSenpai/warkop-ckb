<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use JsonException;
use RuntimeException;

class ProductSeeder extends Seeder
{
    private const DATA_FILE = __DIR__ . '/data/products.json';

    /**
     * Seed the current product catalog from JSON.
     *
     * Products are always untracked. This seeder does not create, modify, or
     * delete recipes, variants, packagings, discounts, or transaction history.
     * Existing stock and image fields are preserved when a product is updated.
     */
    public function run(): void
    {
        $products = $this->loadProducts();
        $this->validateProducts($products);

        DB::transaction(function () use ($products): void {
            $requiredCategories = [];
            foreach ($products as $product) {
                $key = mb_strtolower(trim($product['category']));
                $requiredCategories[$key] = true;
            }

            $categoryRows = DB::table('categories')->get(['id', 'name']);
            $categoryMap = [];

            foreach ($categoryRows as $category) {
                $key = mb_strtolower(trim($category->name));
                if (!isset($requiredCategories[$key])) {
                    continue;
                }

                if (isset($categoryMap[$key])) {
                    throw new RuntimeException(
                        "Duplicate category name detected: '{$category->name}'. Resolve it before seeding.",
                    );
                }

                $categoryMap[$key] = (int) $category->id;
            }

            foreach ($products as $definition) {
                $categoryKey = mb_strtolower(trim($definition['category']));
                $categoryId = $categoryMap[$categoryKey] ?? null;

                if (!$categoryId) {
                    throw new RuntimeException(
                        "Category '{$definition['category']}' is missing. Run CategorySeeder first.",
                    );
                }

                $this->upsertProduct($categoryId, $definition);
            }
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function loadProducts(): array
    {
        if (!is_file(self::DATA_FILE) || !is_readable(self::DATA_FILE)) {
            throw new RuntimeException('Product JSON is missing or unreadable: ' . self::DATA_FILE);
        }

        try {
            $payload = json_decode(
                file_get_contents(self::DATA_FILE),
                true,
                512,
                JSON_THROW_ON_ERROR,
            );
        } catch (JsonException $exception) {
            throw new RuntimeException(
                'Product JSON is invalid: ' . $exception->getMessage(),
                previous: $exception,
            );
        }

        $products = $payload['products'] ?? null;
        if (!is_array($products) || !array_is_list($products)) {
            throw new RuntimeException('products.json must contain a products array.');
        }

        return $products;
    }

    /**
     * Validate the whole catalog before writing any product rows.
     *
     * @param array<int, mixed> $products
     */
    private function validateProducts(array $products): void
    {
        if ($products === []) {
            throw new RuntimeException('Product catalog cannot be empty.');
        }

        $seen = [];
        $requiredFields = [
            'category',
            'name',
            'description',
            'base_price',
            'is_recommended',
        ];

        foreach ($products as $index => $product) {
            if (!is_array($product)) {
                throw new RuntimeException("Invalid product entry at index {$index}.");
            }

            foreach ($requiredFields as $field) {
                if (!array_key_exists($field, $product)) {
                    throw new RuntimeException("Missing '{$field}' at product index {$index}.");
                }
            }

            if (!is_string($product['category']) || trim($product['category']) === '') {
                throw new RuntimeException("Invalid category at product index {$index}.");
            }

            if (!is_string($product['name']) || trim($product['name']) === '') {
                throw new RuntimeException("Invalid product name at index {$index}.");
            }

            if (!is_int($product['base_price']) || $product['base_price'] < 0) {
                throw new RuntimeException("base_price must be a non-negative integer at index {$index}.");
            }

            if ($product['description'] !== null && !is_string($product['description'])) {
                throw new RuntimeException("Invalid description at product index {$index}.");
            }

            if (!is_bool($product['is_recommended'])) {
                throw new RuntimeException("is_recommended must be boolean at index {$index}.");
            }

            $status = $product['status'] ?? 'available';
            if (!in_array($status, ['available', 'sold_out', 'disabled'], true)) {
                throw new RuntimeException("Invalid product status at index {$index}.");
            }

            $identity = mb_strtolower(trim($product['category'])) . '|' . mb_strtolower(trim($product['name']));
            if (isset($seen[$identity])) {
                throw new RuntimeException(
                    "Duplicate product in JSON: '{$product['category']} / {$product['name']}'.",
                );
            }
            $seen[$identity] = true;
        }
    }

    /**
     * Insert a product or update the matching category/name pair.
     *
     * Existing stock, image_url, image_path, and created_at are preserved.
     * New products start with stock=0 and no image.
     *
     * @param array<string, mixed> $definition
     */
    private function upsertProduct(int $categoryId, array $definition): void
    {
        $normalizedName = mb_strtolower(trim($definition['name']));
        $matches = DB::table('products')
            ->where('category_id', $categoryId)
            ->whereRaw('LOWER(TRIM(name)) = ?', [$normalizedName])
            ->get(['id']);

        if ($matches->count() > 1) {
            throw new RuntimeException(
                "Duplicate products already exist for '{$definition['category']} / {$definition['name']}'.",
            );
        }

        $now = now();
        $data = [
            'category_id' => $categoryId,
            'name' => trim($definition['name']),
            'description' => $definition['description'],
            'base_price' => $definition['base_price'],
            'stock_type' => 'untracked',
            'is_recommended' => $definition['is_recommended'],
            'status' => $definition['status'] ?? 'available',
            'updated_at' => $now,
        ];

        $existing = $matches->first();
        if ($existing) {
            DB::table('products')->where('id', $existing->id)->update($data);
            return;
        }

        $data['stock'] = 0;
        $data['image_url'] = null;
        $data['image_path'] = null;
        $data['created_at'] = $now;

        DB::table('products')->insert($data);
    }
}
