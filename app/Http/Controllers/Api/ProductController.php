<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

// models
use App\Models\Product;
use App\Models\ProductPackaging;
use App\Models\ProductRecipe;
use App\Models\SupplierPurchaseItem;

// services
use App\Services\ProductStockService;
use App\Services\R2ImageService;

class ProductController extends Controller
{
    public function __construct(
        private readonly ProductStockService $stockService,
    ) {
    }

    /*
    |--------------------------------------------------------------------------
    | PRODUCT
    |--------------------------------------------------------------------------
    */

    public function index(Request $request)
    {
        $isCashier = $request->user()?->role === "cashier";

        $relations = [
            "category:id,name",
            "recipes.rawMaterial:id,name,unit_measurement,current_stock",
        ];

        if ($isCashier) {
            $relations["optionGroups"] = fn ($query) => $query->orderBy("id");
            $relations["optionGroups.values"] = fn ($query) => $query->orderBy("id");
        } else {
            $relations[] = "packagings:id,product_id,purchase_unit,conversion_factor,is_active";
        }

        $products = Product::with($relations)
            ->when($isCashier, fn ($query) => $query->where("status", "!=", "disabled"))
            ->orderBy("name")
            ->get()
            ->map(function (Product $product) use ($isCashier): array {
                return $isCashier
                    ? $this->formatCashierProduct($product)
                    : $this->formatProduct($product);
            })
            ->values();

        return response()->json([
            "success" => true,
            "message" => "Get Products",
            "data" => $products,
        ]);
    }

    public function store(Request $request, R2ImageService $imageService)
    {
        $validated = $request->validate([
            "category_id" => "required|integer|exists:categories,id",
            "name" => "required|string|max:50",
            "description" => "nullable|string",
            "base_price" => "required|integer|min:0",
            "stock_type" => "required|in:static,recipe,untracked",
            "image" => ["nullable", "image", "max:5120"],
            "is_recommended" => "nullable|boolean",
            "status" => "nullable|in:available,sold_out,disabled",
            "recipes" => "required_if:stock_type,recipe|array|min:1",
            "recipes.*.raw_material_id" =>
                "required|integer|exists:raw_materials,id|distinct",
            "recipes.*.amount_needed" => "required|integer|min:1",
            "packagings" => [
                "nullable",
                "array",
                "prohibited_unless:stock_type,static",
            ],
            "packagings.*.purchase_unit" => "required|string|max:20",
            "packagings.*.conversion_factor" => "required|integer|between:1,9999999",
            "packagings.*.is_active" => "nullable|boolean",
        ]);

        $uploadedImage = null;

        try {
            if ($request->hasfile("image")) {
                $uploadedImage = $imageService->uploadproductImage(
                    $request->file("image"),
                );
            }

            $responseData = DB::transaction(function () use (
                $validated,
                $uploadedImage,
            ) {
                $product = Product::create([
                    "category_id" => $validated["category_id"],
                    "name" => $validated["name"],
                    "description" => $validated["description"] ?? null,
                    "base_price" => $validated["base_price"],

                    /*
                     * Untuk:
                     * static   -> stok aktual disimpan di sini
                     * recipe   -> akan dihitung dinamis
                     * untracked -> tidak dipakai
                     */
                    "stock" => 0,

                    "stock_type" => $validated["stock_type"],

                    "image_url" => $uploadedImage["url"] ?? null,
                    "image_path" => $uploadedImage["path"] ?? null,

                    "is_recommended" => $validated["is_recommended"] ?? false,

                    "status" => $validated["status"] ?? "available",
                ]);

                if (
                    $validated["stock_type"] === "recipe" &&
                    !empty($validated["recipes"])
                ) {
                    foreach ($validated["recipes"] as $recipe) {
                        ProductRecipe::create([
                            "product_id" => $product->id,
                            "raw_material_id" => $recipe["raw_material_id"],
                            "amount_needed" => $recipe["amount_needed"],
                        ]);
                    }
                }

                if (
                    $validated["stock_type"] === "static" &&
                    !empty($validated["packagings"])
                ) {
                    $packagingUnits = [];

                    foreach ($validated["packagings"] as $packaging) {
                        $normalizedUnit = mb_strtolower(
                            trim($packaging["purchase_unit"]),
                        );

                        if (in_array($normalizedUnit, $packagingUnits, true)) {
                            throw new \Exception(
                                "Satuan pembelian duplikat: " .
                                    $packaging["purchase_unit"],
                            );
                        }

                        $packagingUnits[] = $normalizedUnit;

                        ProductPackaging::create([
                            "product_id" => $product->id,
                            "purchase_unit" => trim(
                                $packaging["purchase_unit"],
                            ),
                            "conversion_factor" =>
                                $packaging["conversion_factor"],
                            "is_active" => $packaging["is_active"] ?? true,
                        ]);
                    }
                }

                $product->load([
                    "category:id,name",
                    "recipes.rawMaterial:id,name,unit_measurement,current_stock",
                    "packagings:id,product_id,purchase_unit,conversion_factor,is_active",
                ]);

                /*
                 * Format response sebelum commit.
                 * Kalau casting / perhitungan error, transaction rollback.
                 */
                return $this->formatProduct($product);
            });

            return response()->json(
                [
                    "success" => true,
                    "message" => "Product created successfully.",
                    "data" => $responseData,
                ],
                201,
            );
        } catch (Throwable $e) {
            if ($uploadedImage) {
                try {
                    $imageService->delete($uploadedImage["path"]);
                } catch (Throwable $cleanupException) {
                    report($cleanupException);
                }
            }

            report($e);

            return response()->json(
                [
                    "success" => false,
                    "message" =>
                        "Gagal membuat produk. Silakan periksa data yang dimasukkan.",
                ],
                500,
            );
        }
    }

    public function show(Product $product)
    {
        $product->load([
            "category:id,name",
            "recipes.rawMaterial:id,name,unit_measurement,current_stock",
            "packagings:id,product_id,purchase_unit,conversion_factor,is_active",
        ]);

        return response()->json([
            "success" => true,
            "message" => "Get Product",
            "data" => $this->formatProduct($product),
        ]);
    }

    public function update(Request $request, Product $product)
    {
        $validated = $request->validate([
            "category_id" => "required|integer|exists:categories,id",

            "name" => "required|string|max:50",

            "description" => "nullable|string",

            "base_price" => "required|integer|min:0",

            "stock_type" => "required|in:static,recipe,untracked",

            "image_url" => "nullable|string|max:500",

            "is_recommended" => "nullable|boolean",

            "status" => "nullable|in:available,sold_out,disabled",

            "recipes" => "required_if:stock_type,recipe|array|min:1",

            "recipes.*.raw_material_id" =>
                "required|integer|exists:raw_materials,id|distinct",

            "recipes.*.amount_needed" => "required|integer|min:1",
        ]);

        if (
            $product->stock_type === "static" &&
            $validated["stock_type"] !== "static" &&
            $product->packagings()->exists()
        ) {
            return response()->json([
                "success" => false,
                "message" => "Jenis stok tidak dapat diubah selama produk masih memiliki kemasan pembelian. Hapus atau tangani kemasan terlebih dahulu.",
            ], 422);
        }

        try {
            $responseData = DB::transaction(function () use (
                $validated,
                $product,
            ) {
                $product->update([
                    "category_id" => $validated["category_id"],
                    "name" => $validated["name"],
                    "description" => $validated["description"] ?? null,
                    "base_price" => $validated["base_price"],
                    "stock_type" => $validated["stock_type"],
                    "image_url" => $validated["image_url"] ?? $product->image_url,

                    "is_recommended" => $validated["is_recommended"] ?? false,

                    "status" => $validated["status"] ?? $product->status,
                ]);

                /*
                 * Recipe selalu disinkronkan dengan isi form.
                 *
                 * Kalau bukan recipe, semua recipe lama dihapus.
                 */
                $product->recipes()->delete();

                if (
                    $validated["stock_type"] === "recipe" &&
                    !empty($validated["recipes"])
                ) {
                    foreach ($validated["recipes"] as $recipe) {
                        ProductRecipe::create([
                            "product_id" => $product->id,
                            "raw_material_id" => $recipe["raw_material_id"],
                            "amount_needed" => $recipe["amount_needed"],
                        ]);
                    }
                }

                $product->load([
                    "category:id,name",
                    "recipes.rawMaterial:id,name,unit_measurement,current_stock",
                    "packagings:id,product_id,purchase_unit,conversion_factor,is_active",
                ]);

                return $this->formatProduct($product);
            });

            return response()->json([
                "success" => true,
                "message" => "Product updated successfully.",
                "data" => $responseData,
            ]);
        } catch (Throwable $e) {
            report($e);

            return response()->json(
                [
                    "success" => false,
                    "message" =>
                        "Gagal memperbarui produk. Silakan periksa data yang dimasukkan.",
                ],
                500,
            );
        }
    }

    public function destroy(Product $product)
    {
        /*
         * Jangan hapus product yang sudah menjadi bagian
         * dari history transaksi / master lain.
         */

        $hasOrderHistory = DB::table("order_items")
            ->where("product_id", $product->id)
            ->exists();

        $hasPurchaseHistory = DB::table("supplier_purchase_items")
            ->where("product_id", $product->id)
            ->exists();

        $hasRecipes = DB::table("product_recipes")
            ->where("product_id", $product->id)
            ->exists();

        $hasPackagings = DB::table("product_packagings")
            ->where("product_id", $product->id)
            ->exists();

        $hasOptions = DB::table("product_option_groups")
            ->where("product_id", $product->id)
            ->exists();

        $hasDiscounts = DB::table("product_discounts")
            ->where("product_id", $product->id)
            ->exists();

        if (
            $hasOrderHistory ||
            $hasPurchaseHistory ||
            $hasRecipes ||
            $hasPackagings ||
            $hasOptions ||
            $hasDiscounts
        ) {
            return response()->json(
                [
                    "success" => false,
                    "message" =>
                        "Produk tidak dapat dihapus karena sudah digunakan dalam data lain atau memiliki riwayat transaksi.",
                ],
                409,
            );
        }

        $product->delete();

        return response()->json([
            "success" => true,
            "message" => "Product deleted successfully.",
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | PRODUCT PACKAGING
    |--------------------------------------------------------------------------
    */

    public function packagingIndex(Product $product)
    {
        $packagings = $product->packagings()->orderBy("purchase_unit")->get();

        return response()->json([
            "success" => true,
            "message" => "Get Product Packagings",
            "data" => $packagings,
        ]);
    }

    public function packagingStore(Request $request, Product $product)
    {
        /*
         * Packaging pembelian hanya berlaku untuk
         * produk dengan stock_type = static.
         */
        if ($product->stock_type !== "static") {
            return response()->json(
                [
                    "success" => false,
                    "message" =>
                        "Packaging pembelian hanya dapat digunakan untuk produk static.",
                ],
                422,
            );
        }

        $validated = $request->validate([
            "purchase_unit" => "required|string|max:20",

            "conversion_factor" => "required|integer|between:1,9999999",

            "is_active" => "nullable|boolean",
        ]);

        $exists = $product
            ->packagings()
            ->where("purchase_unit", $validated["purchase_unit"])
            ->exists();

        if ($exists) {
            return response()->json(
                [
                    "success" => false,
                    "message" =>
                        "Satuan pembelian tersebut sudah terdaftar untuk produk ini.",
                ],
                422,
            );
        }

        $packaging = $product->packagings()->create([
            "purchase_unit" => $validated["purchase_unit"],
            "conversion_factor" => $validated["conversion_factor"],
            "is_active" => $validated["is_active"] ?? true,
        ]);

        return response()->json(
            [
                "success" => true,
                "message" => "Product packaging created successfully.",
                "data" => $packaging,
            ],
            201,
        );
    }

    public function packagingUpdate(
        Request $request,
        Product $product,
        ProductPackaging $packaging,
    ) {
        /*
         * Pastikan packaging memang milik product tersebut.
         */
        if ($packaging->product_id !== $product->id) {
            return response()->json(
                [
                    "success" => false,
                    "message" => "Packaging tidak ditemukan untuk produk ini.",
                ],
                404,
            );
        }

        $validated = $request->validate([
            "purchase_unit" => "required|string|max:20",

            "conversion_factor" => "required|integer|between:1,9999999",

            "is_active" => "nullable|boolean",
        ]);

        $exists = $product
            ->packagings()
            ->where("purchase_unit", $validated["purchase_unit"])
            ->where("id", "!=", $packaging->id)
            ->exists();

        if ($exists) {
            return response()->json(
                [
                    "success" => false,
                    "message" =>
                        "Satuan pembelian tersebut sudah terdaftar untuk produk ini.",
                ],
                422,
            );
        }

        $packaging->update([
            "purchase_unit" => $validated["purchase_unit"],

            "conversion_factor" => $validated["conversion_factor"],

            "is_active" => $validated["is_active"] ?? true,
        ]);

        return response()->json([
            "success" => true,
            "message" => "Product packaging updated successfully.",
            "data" => $packaging->fresh(),
        ]);
    }

    public function packagingDestroy(
        Product $product,
        ProductPackaging $packaging,
    ) {
        if ($packaging->product_id !== $product->id) {
            return response()->json(
                [
                    "success" => false,
                    "message" => "Packaging tidak ditemukan untuk produk ini.",
                ],
                404,
            );
        }

        /*
         * Jangan hapus packaging yang sudah dipakai
         * dalam transaksi pembelian.
         */
        $used = SupplierPurchaseItem::where(
            "product_packaging_id",
            $packaging->id,
        )->exists();

        if ($used) {
            return response()->json(
                [
                    "success" => false,
                    "message" =>
                        "Packaging tidak dapat dihapus karena sudah digunakan dalam riwayat pembelian.",
                ],
                409,
            );
        }

        $packaging->delete();

        return response()->json([
            "success" => true,
            "message" => "Product packaging deleted successfully.",
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | HELPER
    |--------------------------------------------------------------------------
    */

    private function formatProduct(Product $product): array
    {
        return [
            "id" => $product->id,

            "category_id" => $product->category_id,

            "category" => $product->category
                ? [
                    "id" => $product->category->id,
                    "name" => $product->category->name,
                ]
                : null,

            "name" => $product->name,
            "description" => $product->description,
            "base_price" => $product->base_price,
            "base_unit" => "pcs",

            /*
             * Ini stok yang akan dipakai frontend.
             *
             * static    -> products.stock
             * recipe    -> hasil hitung bahan baku
             * untracked -> null
             */
            "stock" => $this->stockService->calculateStock($product),
            "stock_type" => $product->stock_type,
            "image_url" => $product->image_url,
            "is_recommended" => $product->is_recommended,
            "status" => $product->status,
            "recipes" => $product->recipes
                ->map(function ($recipe) {
                    return [
                        "id" => $recipe->id,
                        "raw_material_id" => $recipe->raw_material_id,
                        "raw_material" => $recipe->rawMaterial
                            ? [
                                "id" => $recipe->rawMaterial->id,
                                "name" => $recipe->rawMaterial->name,
                                "unit_measurement" =>
                                    $recipe->rawMaterial->unit_measurement,
                                "current_stock" =>
                                    $recipe->rawMaterial->current_stock,
                            ]
                            : null,
                        "amount_needed" => $recipe->amount_needed,
                    ];
                })
                ->values(),

            "packagings" => $product->packagings
                ->map(function ($packaging) {
                    return [
                        "id" => $packaging->id,
                        "purchase_unit" => $packaging->purchase_unit,
                        "conversion_factor" => $packaging->conversion_factor,
                        "is_active" => $packaging->is_active,
                    ];
                })
                ->values(),

            "created_at" => $product->created_at,
            "updated_at" => $product->updated_at,
        ];
    }

    private function formatCashierProduct(Product $product): array
    {
        $stock = $this->stockService->calculateStock($product);

        return [
            "id" => $product->id,
            "category_id" => $product->category_id,
            "category" => $product->category
                ? [
                    "id" => $product->category->id,
                    "name" => $product->category->name,
                ]
                : null,
            "name" => $product->name,
            "description" => $product->description,
            "base_price" => $product->base_price,
            "base_unit" => "pcs",
            "stock" => $stock,
            "stock_type" => $product->stock_type,
            "image_url" => $product->image_url,
            "is_recommended" => $product->is_recommended,
            "status" => $product->status,
            "is_orderable" => $this->stockService->isOrderable($product, $stock),
            "option_groups" => $product->optionGroups
                ->map(fn ($group): array => [
                    "id" => $group->id,
                    "group_name" => $group->group_name,
                    "is_required" => (bool) $group->is_required,
                    "max_choices" => (int) $group->max_choices,
                    "values" => $group->values
                        ->map(fn ($value): array => [
                            "id" => $value->id,
                            "option_name" => $value->option_name,
                            "extra_price" => (int) $value->extra_price,
                        ])
                        ->values(),
                ])
                ->values(),
        ];
    }
}
