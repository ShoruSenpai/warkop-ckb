<?php

namespace App\Services;

use App\Models\Product;
use App\Models\RawMaterial;
use Illuminate\Support\Collection;

class ProductStockService
{
    /**
     * Calculate effective sellable stock for a product.
     */
    public function calculateStock(Product $product): ?int
    {
        if ($product->stock_type === 'untracked') {
            return null;
        }

        if ($product->stock_type === 'static') {
            return (int) $product->stock;
        }

        $recipes = $product->recipes;

        if ($recipes->isEmpty()) {
            return 0;
        }

        $possibleStock = $recipes->map(function ($recipe): int {
            $rawMaterial = $recipe->rawMaterial;

            if (!$rawMaterial) {
                return 0;
            }

            $currentStock = (float) $rawMaterial->current_stock;
            $amountNeeded = (float) $recipe->amount_needed;

            if ($amountNeeded <= 0) {
                return 0;
            }

            return (int) floor($currentStock / $amountNeeded);
        });

        return $possibleStock->min() ?? 0;
    }

    /**
     * Determine whether a product can currently be ordered at POS.
     */
    public function isOrderable(Product $product, ?int $calculatedStock = null): bool
    {
        if ($product->status !== 'available') {
            return false;
        }

        if ($product->stock_type === 'untracked') {
            return true;
        }

        $effectiveStock = $calculatedStock ?? $this->calculateStock($product);

        return $effectiveStock !== null && $effectiveStock > 0;
    }

    /**
     * Lock and deduct stock for a validated order item inside an active DB transaction.
     *
     * @throws \RuntimeException when stock is insufficient or recipe is missing
     */
    public function deductForOrderItem(Product $lockedProduct, int $quantity): void
    {
        if ($quantity < 1) {
            throw new \InvalidArgumentException('Quantity must be at least 1.');
        }

        if ($lockedProduct->stock_type === 'untracked') {
            return;
        }

        if ($lockedProduct->stock_type === 'static') {
            if ((int) $lockedProduct->stock < $quantity) {
                throw new \RuntimeException(
                    "Stok produk {$lockedProduct->name} tidak mencukupi.",
                );
            }

            $lockedProduct->decrement('stock', $quantity);

            return;
        }

        if ($lockedProduct->stock_type === 'recipe') {
            $recipes = $lockedProduct->recipes()
                ->orderBy('raw_material_id')
                ->get();

            if ($recipes->isEmpty()) {
                throw new \RuntimeException(
                    "Resep produk {$lockedProduct->name} belum dikonfigurasi.",
                );
            }

            $rawMaterialIds = $recipes->pluck('raw_material_id')->unique()->sort()->values()->all();

            /** @var Collection<int, RawMaterial> $rawMaterials */
            $rawMaterials = RawMaterial::query()
                ->whereIn('id', $rawMaterialIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($recipes as $recipe) {
                $rawMaterial = $rawMaterials->get($recipe->raw_material_id);
                $needed = (int) $recipe->amount_needed * $quantity;

                if (!$rawMaterial || $needed <= 0 || (int) $rawMaterial->current_stock < $needed) {
                    throw new \RuntimeException(
                        "Stok bahan baku untuk produk {$lockedProduct->name} tidak mencukupi.",
                    );
                }
            }

            foreach ($recipes as $recipe) {
                $rawMaterial = $rawMaterials->get($recipe->raw_material_id);
                $needed = (int) $recipe->amount_needed * $quantity;
                $rawMaterial->decrement('current_stock', $needed);
            }
        }
    }
}

