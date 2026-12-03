<?php

namespace App\Services;

use App\Models\CashierShift;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemOption;
use App\Models\Product;
use App\Models\ProductOptionGroup;
use App\Models\ProductOptionValue;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class OrderService
{
    private const INVOICE_PATTERN = '/^CKB-([A-Za-z0-9_-]{1,20})-(\d{2}-\d{2}-\d{2})-([A-Z0-9]{6})$/';

    public function __construct(
        private readonly ProductStockService $stockService,
    ) {}

    public function listActiveShiftOrders(int $perPage = 15): LengthAwarePaginator
    {
        $shift = $this->requireActiveShift();

        return Order::query()
            ->with(['items' => fn ($query) => $query->orderBy('id'), 'items.options' => fn ($query) => $query->orderBy('id')])
            ->where('cashier_shift_id', $shift->id)
            ->orderByDesc('transaction_time')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function findActiveShiftOrder(int $orderId): Order
    {
        $shift = $this->requireActiveShift();

        $order = Order::query()
            ->with([
                'items' => fn ($query) => $query->orderBy('id'),
                'items.options' => fn ($query) => $query->orderBy('id'),
            ])
            ->where('id', $orderId)
            ->where('cashier_shift_id', $shift->id)
            ->first();

        if (! $order) {
            throw new HttpResponseException(response()->json([
                'success' => false,
                'code' => 'ORDER_NOT_FOUND',
                'message' => 'Pesanan tidak ditemukan pada shift aktif.',
            ], 404));
        }

        return $order;
    }

    /**
     * Create a new POS order or replay an existing idempotent order by invoice_code.
     *
     * @param  array<string, mixed>  $payload
     * @return array{order: Order, created: bool}
     */
    public function createOrder(array $payload): array
    {
        $invoiceCode = trim((string) $payload['invoice_code']);
        $parsedInvoice = $this->parseInvoiceCode($invoiceCode);
        $shift = $this->requireActiveShift();

        if ($parsedInvoice['employee_code'] !== $shift->cashier->employee_code) {
            throw new HttpResponseException(response()->json([
                'success' => false,
                'code' => 'INVALID_INVOICE_EMPLOYEE_CODE',
                'message' => 'Kode karyawan pada invoice_code tidak sesuai dengan kasir yang sedang bertugas.',
            ], 422));
        }

        $normalizedRequest = $this->normalizeRequestPayload($payload);

        $existing = $this->findExistingOrderByInvoice($invoiceCode);
        if ($existing) {
            $this->assertValidReplay($existing, $shift, $normalizedRequest);

            return ['order' => $existing, 'created' => false];
        }

        $timezone = config('business.timezone', 'Asia/Jakarta');
        $now = CarbonImmutable::now($timezone);

        if ($parsedInvoice['date'] !== $now->format('d-m-y')) {
            throw new HttpResponseException(response()->json([
                'success' => false,
                'code' => 'INVALID_INVOICE_DATE',
                'message' => 'Tanggal pada invoice_code harus sesuai dengan tanggal WIB hari ini.',
            ], 422));
        }

        try {
            $order = DB::transaction(function () use ($payload, $invoiceCode, $normalizedRequest, $timezone): Order {
                $lockedShift = CashierShift::query()
                    ->with('cashier')
                    ->where('status', 'open')
                    ->lockForUpdate()
                    ->latest('id')
                    ->first();

                if (! $lockedShift || ! $lockedShift->cashier) {
                    throw new HttpResponseException(response()->json([
                        'success' => false,
                        'code' => 'NO_ACTIVE_SHIFT',
                        'message' => 'Tidak ada shift kasir yang aktif. Silakan buka shift terlebih dahulu.',
                    ], 409));
                }

                $existingInTx = $this->findExistingOrderByInvoice($invoiceCode, true);
                if ($existingInTx) {
                    $this->assertValidReplay($existingInTx, $lockedShift, $normalizedRequest);

                    return $existingInTx;
                }

                $itemsInput = $payload['items'];
                $productIds = collect($itemsInput)
                    ->pluck('product_id')
                    ->map(fn ($id): int => (int) $id)
                    ->unique()
                    ->sort()
                    ->values()
                    ->all();

                $products = Product::query()
                    ->with(['optionGroups.values', 'recipes'])
                    ->whereIn('id', $productIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                $preparedItems = [];
                $grossAmount = 0;

                foreach ($itemsInput as $itemInput) {
                    $productId = (int) $itemInput['product_id'];
                    $quantity = (int) $itemInput['quantity'];
                    $optionValueIds = collect($itemInput['option_value_ids'] ?? [])
                        ->map(fn ($id): int => (int) $id)
                        ->unique()
                        ->values()
                        ->all();

                    /** @var Product|null $product */
                    $product = $products->get($productId);

                    if (! $product || $product->status !== 'available') {
                        throw new HttpResponseException(response()->json([
                            'success' => false,
                            'code' => 'PRODUCT_UNAVAILABLE',
                            'message' => 'Produk tidak ditemukan atau sedang tidak dapat dipesan.',
                        ], 422));
                    }

                    $selectedOptions = $this->validateAndResolveOptions($product, $optionValueIds);

                    try {
                        $this->stockService->deductForOrderItem($product, $quantity);
                    } catch (\RuntimeException $exception) {
                        throw new HttpResponseException(response()->json([
                            'success' => false,
                            'code' => 'INSUFFICIENT_STOCK',
                            'message' => $exception->getMessage(),
                        ], 422));
                    }

                    $unitPrice = (int) $product->base_price;
                    $optionPrice = array_sum(array_map(
                        fn (array $opt): int => (int) $opt['extra_price_snapshot'],
                        $selectedOptions,
                    ));
                    $subtotal = ($unitPrice + $optionPrice) * $quantity;
                    $grossAmount += $subtotal;

                    $variantSummary = $selectedOptions === []
                        ? null
                        : implode(', ', array_map(
                            fn (array $opt): string => "{$opt['option_group_name_snapshot']}: {$opt['option_name_snapshot']}",
                            $selectedOptions,
                        ));

                    $preparedItems[] = [
                        'product_id' => $product->id,
                        'product_name_snapshot' => $product->name,
                        'variant_summary_snapshot' => $variantSummary,
                        'quantity' => $quantity,
                        'unit_price' => $unitPrice,
                        'option_price' => $optionPrice,
                        'subtotal' => $subtotal,
                        'discount_amount' => 0,
                        'final_subtotal' => $subtotal,
                        'options' => $selectedOptions,
                    ];
                }

                $txNowUtc = CarbonImmutable::now($timezone)->utc();

                $order = Order::query()->create([
                    'invoice_code' => $invoiceCode,
                    'cashier_shift_id' => $lockedShift->id,
                    'cashier_id' => $lockedShift->cashier_id,
                    'cashier_name_snapshot' => $lockedShift->cashier->full_name,
                    'store_name_snapshot' => (string) config('store.name', 'Warkop Cak Kebo'),
                    'status' => 'completed',
                    'order_type' => (string) $payload['order_type'],
                    'gross_amount' => $grossAmount,
                    'discount_amount' => 0,
                    'final_amount' => $grossAmount,
                    'payment_method' => (string) $payload['payment_method'],
                    'payment_status' => 'paid',
                    'transaction_time' => $txNowUtc,
                    'paid_at' => $txNowUtc,
                    'receipt_issued_at' => $txNowUtc,
                ]);

                foreach ($preparedItems as $preparedItem) {
                    $options = $preparedItem['options'];
                    unset($preparedItem['options']);

                    /** @var OrderItem $orderItem */
                    $orderItem = $order->items()->create($preparedItem);

                    foreach ($options as $option) {
                        OrderItemOption::query()->create([
                            'order_item_id' => $orderItem->id,
                            ...$option,
                        ]);
                    }
                }

                $salesColumn = match ($payload['payment_method']) {
                    'cash' => 'total_sales_cash',
                    'qris' => 'total_sales_qris',
                };
                $lockedShift->increment($salesColumn, $grossAmount);

                return $order->load([
                    'items' => fn ($query) => $query->orderBy('id'),
                    'items.options' => fn ($query) => $query->orderBy('id'),
                ]);
            }, 3);

            return [
                'order' => $order,
                'created' => $order->wasRecentlyCreated,
            ];
        } catch (QueryException $exception) {
            if ($this->isUniqueConstraintViolation($exception)) {
                $existingAfterConflict = $this->findExistingOrderByInvoice($invoiceCode);
                if ($existingAfterConflict) {
                    $this->assertValidReplay($existingAfterConflict, $shift, $normalizedRequest);

                    return ['order' => $existingAfterConflict, 'created' => false];
                }
            }

            throw $exception;
        }
    }

    private function requireActiveShift(): CashierShift
    {
        $shift = CashierShift::query()
            ->with('cashier')
            ->where('status', 'open')
            ->latest('id')
            ->first();

        if (! $shift || ! $shift->cashier) {
            throw new HttpResponseException(response()->json([
                'success' => false,
                'code' => 'NO_ACTIVE_SHIFT',
                'message' => 'Tidak ada shift kasir yang aktif. Silakan buka shift terlebih dahulu.',
            ], 409));
        }

        return $shift;
    }

    /**
     * @return array{employee_code: string, date: string, random: string}
     */
    private function parseInvoiceCode(string $invoiceCode): array
    {
        if (! preg_match(self::INVOICE_PATTERN, $invoiceCode, $matches)) {
            throw new HttpResponseException(response()->json([
                'success' => false,
                'code' => 'INVALID_INVOICE_FORMAT',
                'message' => 'Format invoice_code tidak valid.',
            ], 422));
        }

        return [
            'employee_code' => $matches[1],
            'date' => $matches[2],
            'random' => $matches[3],
        ];
    }

    /**
     * @param  array<int, int>  $optionValueIds
     * @return array<int, array<string, int|string>>
     */
    private function validateAndResolveOptions(Product $product, array $optionValueIds): array
    {
        /** @var Collection<int, ProductOptionGroup> $groups */
        $groups = $product->optionGroups->keyBy('id');

        /** @var array<int, array{group: ProductOptionGroup, value: ProductOptionValue}> $allowedValues */
        $allowedValues = [];
        foreach ($groups as $group) {
            foreach ($group->values as $value) {
                $allowedValues[(int) $value->id] = [
                    'group' => $group,
                    'value' => $value,
                ];
            }
        }

        $selectedByGroup = [];
        $resolvedOptions = [];

        foreach ($optionValueIds as $valueId) {
            if (! isset($allowedValues[$valueId])) {
                throw new HttpResponseException(response()->json([
                    'success' => false,
                    'code' => 'INVALID_PRODUCT_OPTION',
                    'message' => 'Opsi varian tidak valid untuk produk yang dipilih.',
                ], 422));
            }

            $group = $allowedValues[$valueId]['group'];
            $value = $allowedValues[$valueId]['value'];
            $selectedByGroup[$group->id][] = $value;

            $resolvedOptions[] = [
                'option_value_id' => $value->id,
                'option_group_name_snapshot' => $group->group_name,
                'option_name_snapshot' => $value->option_name,
                'extra_price_snapshot' => (int) $value->extra_price,
            ];
        }

        foreach ($groups as $group) {
            $count = count($selectedByGroup[$group->id] ?? []);

            if ($group->is_required && $count < 1) {
                throw new HttpResponseException(response()->json([
                    'success' => false,
                    'code' => 'REQUIRED_OPTION_MISSING',
                    'message' => "Opsi wajib '{$group->group_name}' pada produk {$product->name} harus dipilih.",
                ], 422));
            }

            if ($count > (int) $group->max_choices) {
                throw new HttpResponseException(response()->json([
                    'success' => false,
                    'code' => 'OPTION_MAX_CHOICES_EXCEEDED',
                    'message' => "Pilihan pada '{$group->group_name}' melebihi batas maksimal ({$group->max_choices}).",
                ], 422));
            }
        }

        return $resolvedOptions;
    }

    private function findExistingOrderByInvoice(string $invoiceCode, bool $lock = false): ?Order
    {
        $query = Order::query()
            ->with([
                'items' => fn ($q) => $q->orderBy('id'),
                'items.options' => fn ($q) => $q->orderBy('id'),
            ])
            ->where('invoice_code', $invoiceCode);

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    /**
     * @param  array<string, mixed>  $normalizedRequest
     */
    private function assertValidReplay(Order $existing, CashierShift $activeShift, array $normalizedRequest): void
    {
        if (
            (int) $existing->cashier_shift_id !== (int) $activeShift->id
            || (int) $existing->cashier_id !== (int) $activeShift->cashier_id
            || $this->normalizePersistedOrder($existing) !== $normalizedRequest
        ) {
            throw new HttpResponseException(response()->json([
                'success' => false,
                'code' => 'INVOICE_CODE_REUSED',
                'message' => 'invoice_code sudah digunakan untuk transaksi lain.',
            ], 409));
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function normalizeRequestPayload(array $payload): array
    {
        $items = collect($payload['items'])
            ->map(function (array $item): array {
                $optionIds = collect($item['option_value_ids'] ?? [])
                    ->map(fn ($id): int => (int) $id)
                    ->unique()
                    ->sort()
                    ->values()
                    ->all();

                return [
                    'product_id' => (int) $item['product_id'],
                    'quantity' => (int) $item['quantity'],
                    'option_value_ids' => $optionIds,
                ];
            })
            ->sort(fn (array $a, array $b): int => [
                $a['product_id'],
                $a['quantity'],
                implode(',', $a['option_value_ids']),
            ] <=> [
                $b['product_id'],
                $b['quantity'],
                implode(',', $b['option_value_ids']),
            ])
            ->values()
            ->all();

        return [
            'order_type' => (string) $payload['order_type'],
            'payment_method' => (string) $payload['payment_method'],
            'items' => $items,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizePersistedOrder(Order $order): array
    {
        $items = $order->items
            ->map(function (OrderItem $item): array {
                $optionIds = $item->options
                    ->pluck('option_value_id')
                    ->filter(fn ($id): bool => $id !== null)
                    ->map(fn ($id): int => (int) $id)
                    ->unique()
                    ->sort()
                    ->values()
                    ->all();

                return [
                    'product_id' => (int) $item->product_id,
                    'quantity' => (int) $item->quantity,
                    'option_value_ids' => $optionIds,
                ];
            })
            ->sort(fn (array $a, array $b): int => [
                $a['product_id'],
                $a['quantity'],
                implode(',', $a['option_value_ids']),
            ] <=> [
                $b['product_id'],
                $b['quantity'],
                implode(',', $b['option_value_ids']),
            ])
            ->values()
            ->all();

        return [
            'order_type' => (string) $order->order_type,
            'payment_method' => (string) $order->payment_method,
            'items' => $items,
        ];
    }

    private function isUniqueConstraintViolation(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());

        return in_array($sqlState, ['23505', '23000'], true);
    }
}
