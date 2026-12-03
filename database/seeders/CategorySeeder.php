<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use JsonException;
use RuntimeException;

class CategorySeeder extends Seeder
{
    private const DATA_FILE = __DIR__ . '/data/categories.json';

    /**
     * Seed the ordered category catalog from JSON.
     *
     * Existing category IDs are preserved. Legacy categories are not deleted,
     * because products or historical records may still reference them.
     */
    public function run(): void
    {
        $categories = $this->loadCategories();
        $this->validateCategories($categories);

        DB::transaction(function () use ($categories): void {
            $existingRows = DB::table('categories')->get(['id', 'name']);
            $categoryMap = [];

            foreach ($existingRows as $row) {
                $key = mb_strtolower(trim($row->name));
                $categoryMap[$key][] = $row;
            }

            foreach ($categories as $name) {
                $key = mb_strtolower(trim($name));
                $matches = $categoryMap[$key] ?? [];

                if (count($matches) > 1) {
                    throw new RuntimeException(
                        "Duplicate category rows found for '{$name}'. Resolve them before seeding.",
                    );
                }

                $now = now();
                if ($matches !== []) {
                    DB::table('categories')
                        ->where('id', $matches[0]->id)
                        ->update([
                            'name' => $name,
                            'updated_at' => $now,
                        ]);

                    continue;
                }

                DB::table('categories')->insert([
                    'name' => $name,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });
    }

    /**
     * @return array<int, string>
     */
    private function loadCategories(): array
    {
        if (!is_file(self::DATA_FILE) || !is_readable(self::DATA_FILE)) {
            throw new RuntimeException('Category JSON is missing or unreadable: ' . self::DATA_FILE);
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
                'Category JSON is invalid: ' . $exception->getMessage(),
                previous: $exception,
            );
        }

        $categories = $payload['categories'] ?? null;
        if (!is_array($categories) || !array_is_list($categories)) {
            throw new RuntimeException('categories.json must contain a categories array.');
        }

        return $categories;
    }

    /**
     * @param array<int, mixed> $categories
     */
    private function validateCategories(array $categories): void
    {
        if ($categories === []) {
            throw new RuntimeException('Category list cannot be empty.');
        }

        $seen = [];
        foreach ($categories as $index => $name) {
            if (!is_string($name) || trim($name) === '') {
                throw new RuntimeException("Invalid category name at index {$index}.");
            }

            $key = mb_strtolower(trim($name));
            if (isset($seen[$key])) {
                throw new RuntimeException("Duplicate category in JSON: '{$name}'.");
            }

            $seen[$key] = true;
        }
    }
}
