<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use JsonException;
use RuntimeException;

class RawMaterialSeeder extends Seeder
{
    private const DATA_FILE = __DIR__ . "/data/raw_materials.json";

    /**
     * Seed raw materials and their purchase-unit conversions from JSON.
     * Existing current_stock is deliberately preserved on repeated seeding.
     */
    public function run(): void
    {
        $materials = $this->loadMaterials();
        $this->validateMaterials($materials);

        DB::transaction(function () use ($materials): void {
            foreach ($materials as $material) {
                $now = now();
                $existing = DB::table("raw_materials")
                    ->where("name", trim($material["name"]))
                    ->first();

                if ($existing) {
                    $materialId = (int) $existing->id;
                    DB::table("raw_materials")
                        ->where("id", $materialId)
                        ->update([
                            "unit_measurement" => trim(
                                $material["unit_measurement"],
                            ),
                            "minimum_stock" => $material["minimum_stock"],
                            "updated_at" => $now,
                        ]);
                } else {
                    $materialId = (int) DB::table("raw_materials")->insertGetId(
                        [
                            "name" => trim($material["name"]),
                            "unit_measurement" => trim(
                                $material["unit_measurement"],
                            ),
                            "current_stock" => 0,
                            "minimum_stock" => $material["minimum_stock"],
                            "created_at" => $now,
                            "updated_at" => $now,
                        ],
                    );
                }

                foreach ($material["packagings"] as $packaging) {
                    $purchaseUnit = trim($packaging["purchase_unit"]);
                    $normalizedUnit = mb_strtolower($purchaseUnit);

                    $existingPackaging = DB::table("raw_material_packagings")
                        ->where("raw_material_id", $materialId)
                        ->where("purchase_unit", $normalizedUnit)
                        ->first();

                    $packagingData = [
                        "raw_material_id" => $materialId,
                        "purchase_unit" => $purchaseUnit,
                        "conversion_factor" => $packaging["conversion_factor"],
                        "is_active" => $packaging["is_active"] ?? true,
                        "updated_at" => $now,
                    ];

                    if ($existingPackaging) {
                        DB::table("raw_material_packagings")
                            ->where("id", $existingPackaging->id)
                            ->update($packagingData);
                    } else {
                        DB::table("raw_material_packagings")->insert(
                            $packagingData + [
                                "created_at" => $now,
                            ],
                        );
                    }
                }
            }
        });
    }

    /** @return array<int, array<string, mixed>> */
    private function loadMaterials(): array
    {
        if (!is_file(self::DATA_FILE) || !is_readable(self::DATA_FILE)) {
            throw new RuntimeException(
                "Raw material JSON is missing or unreadable: " .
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
                "Raw material JSON is invalid: " . $exception->getMessage(),
                previous: $exception,
            );
        }

        $materials = $payload["materials"] ?? null;
        if (!is_array($materials) || !array_is_list($materials)) {
            throw new RuntimeException(
                "raw_materials.json must contain a materials array.",
            );
        }

        return $materials;
    }

    /** @param array<int, mixed> $materials */
    private function validateMaterials(array $materials): void
    {
        if ($materials === []) {
            throw new RuntimeException("Raw material list cannot be empty.");
        }

        $seenNames = [];
        foreach ($materials as $index => $material) {
            if (!is_array($material)) {
                throw new RuntimeException(
                    "Invalid raw material entry at index {$index}.",
                );
            }

            foreach (
                ["name", "unit_measurement", "minimum_stock", "packagings"]
                as $field
            ) {
                if (!array_key_exists($field, $material)) {
                    throw new RuntimeException(
                        "Missing '{$field}' at raw material index {$index}.",
                    );
                }
            }

            if (
                !is_string($material["name"]) ||
                trim($material["name"]) === ""
            ) {
                throw new RuntimeException(
                    "Invalid raw material name at index {$index}.",
                );
            }
            if (
                !is_string($material["unit_measurement"]) ||
                trim($material["unit_measurement"]) === ""
            ) {
                throw new RuntimeException(
                    "Invalid unit_measurement for {$material["name"]}.",
                );
            }
            if (
                !is_int($material["minimum_stock"]) ||
                $material["minimum_stock"] < 0
            ) {
                throw new RuntimeException(
                    "minimum_stock must be a non-negative integer for {$material["name"]}.",
                );
            }
            if (
                !is_array($material["packagings"]) ||
                !array_is_list($material["packagings"])
            ) {
                throw new RuntimeException(
                    "packagings must be an array for {$material["name"]}.",
                );
            }

            $nameKey = mb_strtolower(trim($material["name"]));
            if (isset($seenNames[$nameKey])) {
                throw new RuntimeException(
                    "Duplicate raw material in JSON: {$material["name"]}.",
                );
            }
            $seenNames[$nameKey] = true;

            $seenUnits = [];
            foreach ($material["packagings"] as $packagingIndex => $packaging) {
                if (
                    !is_array($packaging) ||
                    !isset(
                        $packaging["purchase_unit"],
                        $packaging["conversion_factor"],
                    ) ||
                    !is_string($packaging["purchase_unit"]) ||
                    trim($packaging["purchase_unit"]) === "" ||
                    !is_int($packaging["conversion_factor"]) ||
                    $packaging["conversion_factor"] < 1
                ) {
                    throw new RuntimeException(
                        "Invalid packaging at {$material["name"]} index {$packagingIndex}.",
                    );
                }

                $unitKey = mb_strtolower(trim($packaging["purchase_unit"]));
                if (isset($seenUnits[$unitKey])) {
                    throw new RuntimeException(
                        "Duplicate packaging unit '{$packaging["purchase_unit"]}' for {$material["name"]}.",
                    );
                }
                $seenUnits[$unitKey] = true;

                if (
                    isset($packaging["is_active"]) &&
                    !is_bool($packaging["is_active"])
                ) {
                    throw new RuntimeException(
                        "is_active must be boolean for {$material["name"]} packaging.",
                    );
                }
            }
        }
    }
}
