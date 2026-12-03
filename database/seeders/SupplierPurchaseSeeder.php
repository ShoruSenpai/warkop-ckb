<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use JsonException;
use RuntimeException;

class SupplierPurchaseSeeder extends Seeder
{
    private const DATA_FILE = __DIR__ . "/data/supplier_purchases.json";

    /**
     * Seed the configured opening-stock invoice once.
     * Purchase lines and stock updates are committed atomically.
     */
    public function run(): void
    {
        $purchase = $this->loadPurchase();
        $this->validatePurchase($purchase);

        $invoiceNumber = trim($purchase["invoice_number"]);
        if (
            DB::table("supplier_purchases")
                ->where("invoice_number", $invoiceNumber)
                ->exists()
        ) {
            return;
        }

        DB::transaction(function () use ($purchase, $invoiceNumber): void {
            $now = now();
            $timezone = config("business.timezone", "Asia/Jakarta");
            $purchaseDate =
                ($purchase["purchase_date"] ?? "today") === "today"
                    ? now($timezone)->toDateString()
                    : $purchase["purchase_date"];

            $totalCost = array_sum(
                array_map(
                    static fn(array $line): int => $line["quantity"] *
                        $line["unit_price"],
                    $purchase["lines"],
                ),
            );

            $purchaseId = (int) DB::table("supplier_purchases")->insertGetId([
                "invoice_number" => $invoiceNumber,
                "supplier_name" => trim($purchase["supplier_name"]),
                "total_cost" => $totalCost,
                "purchase_date" => $purchaseDate,
                "status" => $purchase["status"],
                "created_at" => $now,
                "updated_at" => $now,
            ]);

            foreach ($purchase["lines"] as $line) {
                $material = DB::table("raw_materials")
                    ->where("name", trim($line["name"]))
                    ->first();

                if (!$material) {
                    throw new RuntimeException(
                        "Raw material {$line["name"]} was not seeded. Run RawMaterialSeeder first.",
                    );
                }

                $normalizedUnit = mb_strtolower(trim($line["unit"]));
                $packaging = DB::table("raw_material_packagings")
                    ->where("raw_material_id", $material->id)
                    ->where("purchase_unit", $normalizedUnit)
                    ->first();

                if (!$packaging) {
                    throw new RuntimeException(
                        "Packaging {$line["unit"]} for {$line["name"]} was not seeded.",
                    );
                }

                $subtotal = $line["quantity"] * $line["unit_price"];

                DB::table("supplier_purchase_items")->insert([
                    "purchase_id" => $purchaseId,
                    "item_type" => "raw_material",
                    "raw_material_id" => $material->id,
                    "raw_material_packaging_id" => $packaging->id,
                    "product_id" => null,
                    "product_packaging_id" => null,
                    "item_name_snapshot" => trim($line["name"]),
                    "packaging_name_snapshot" => trim(
                        $line["packaging_snapshot"],
                    ),
                    "purchase_unit" => trim($line["unit"]),
                    "quantity" => $line["quantity"],
                    "conversion_factor" => $line["factor"],
                    "unit_price" => $line["unit_price"],
                    "subtotal" => $subtotal,
                ]);

                // Raw-material stock is stored in the material's base unit.
                $stockIncrease = $line["quantity"] * $line["factor"];
                DB::table("raw_materials")
                    ->where("id", $material->id)
                    ->increment("current_stock", $stockIncrease, [
                        "updated_at" => $now,
                    ]);
            }
        });
    }

    /** @return array<string, mixed> */
    private function loadPurchase(): array
    {
        if (!is_file(self::DATA_FILE) || !is_readable(self::DATA_FILE)) {
            throw new RuntimeException(
                "Supplier purchase JSON is missing or unreadable: " .
                    self::DATA_FILE,
            );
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
                "Supplier purchase JSON is invalid: " .
                    $exception->getMessage(),
                previous: $exception,
            );
        }

        $purchase = $payload["purchase"] ?? null;
        if (!is_array($purchase)) {
            throw new RuntimeException(
                "supplier_purchases.json must contain a purchase object.",
            );
        }

        return $purchase;
    }

    /** @param array<string, mixed> $purchase */
    private function validatePurchase(array $purchase): void
    {
        foreach (
            [
                "invoice_number",
                "supplier_name",
                "purchase_date",
                "status",
                "lines",
            ]
            as $field
        ) {
            if (!array_key_exists($field, $purchase)) {
                throw new RuntimeException(
                    "Missing '{$field}' in supplier purchase JSON.",
                );
            }
        }

        foreach (["invoice_number", "supplier_name", "status"] as $field) {
            if (
                !is_string($purchase[$field]) ||
                trim($purchase[$field]) === ""
            ) {
                throw new RuntimeException(
                    "{$field} must be a non-empty string.",
                );
            }
        }

        if ($purchase["purchase_date"] !== "today") {
            $date = is_string($purchase["purchase_date"])
                ? $purchase["purchase_date"]
                : "";
            $parsed = \DateTimeImmutable::createFromFormat("!Y-m-d", $date);
            if (!$parsed || $parsed->format("Y-m-d") !== $date) {
                throw new RuntimeException(
                    "purchase_date must be today or YYYY-MM-DD.",
                );
            }
        }

        if (
            !is_array($purchase["lines"]) ||
            !array_is_list($purchase["lines"]) ||
            $purchase["lines"] === []
        ) {
            throw new RuntimeException(
                "Purchase lines must be a non-empty array.",
            );
        }

        foreach ($purchase["lines"] as $index => $line) {
            if (!is_array($line)) {
                throw new RuntimeException(
                    "Invalid purchase line at index {$index}.",
                );
            }

            foreach (["name", "unit", "packaging_snapshot"] as $field) {
                if (
                    !isset($line[$field]) ||
                    !is_string($line[$field]) ||
                    trim($line[$field]) === ""
                ) {
                    throw new RuntimeException(
                        "Invalid {$field} in purchase line {$index}.",
                    );
                }
            }

            foreach (["quantity", "factor", "unit_price"] as $field) {
                if (
                    !isset($line[$field]) ||
                    !is_int($line[$field]) ||
                    $line[$field] < 1
                ) {
                    throw new RuntimeException(
                        "{$field} must be a positive integer in purchase line {$index}.",
                    );
                }
            }

            if (
                $line["quantity"] > 999 ||
                $line["unit_price"] > 999999999 ||
                $line["factor"] > 9999999999
            ) {
                throw new RuntimeException(
                    "Purchase line {$index} exceeds database constraints.",
                );
            }
        }
    }
}
