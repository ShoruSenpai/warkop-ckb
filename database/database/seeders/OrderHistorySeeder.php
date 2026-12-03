<?php

namespace Database\Seeders;

use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use JsonException;
use RuntimeException;

class OrderHistorySeeder extends Seeder
{
    private const DATA_FILE = __DIR__ . '/data/order_history.json';
    private const STORE_NAME = 'Warkop Cak Kebo';
    private const STARTING_CASH = 100000;

    /**
     * Seed deterministic synthetic sales fixtures from JSON.
     *
     * - 30-50 orders per calendar day from June through December 2026.
     * - Uses two active cashier employees and one closed demo shift per cashier/day.
     * - Uses current product IDs and prices, then stores immutable order snapshots.
     * - Does not create options, recipe rows, packaging rows, or discount rows.
     * - Uses one transaction per day so an interrupted run can safely be resumed.
     *
     * This seeder is for development/testing only. December dates after the current
     * date are simulated future fixtures, not real transaction history.
     */
    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('OrderHistorySeeder is for development/testing only.');
        }

        $payload = $this->loadDefinitions();
        $orders = $payload['orders'];
        $this->validateDefinitions($payload);

        $cashiers = DB::table('employees')
            ->whereRaw('LOWER(TRIM(position)) IN (?, ?)', ['cashier', 'kasir'])
            ->where('is_active', true)
            ->orderBy('id')
            ->limit(2)
            ->get(['id', 'full_name'])
            ->values();

        if ($cashiers->count() < 2) {
            throw new RuntimeException(
                "Two active cashier employees are required. Their position must be 'cashier' or 'kasir'.",
            );
        }

        $products = $this->loadProducts($orders);
        $timezone = config('business.timezone', 'Asia/Jakarta');
        $ordersByDate = [];

        foreach ($orders as $definition) {
            $ordersByDate[$definition['date']][] = $definition;
        }

        ksort($ordersByDate);

        foreach ($ordersByDate as $date => $dayDefinitions) {
            DB::transaction(function () use (
                $date,
                $dayDefinitions,
                $cashiers,
                $products,
                $timezone,
            ): void {
                $shiftIds = [];
                $pendingItemRows = [];

                $invoiceCodes = array_column($dayDefinitions, 'invoice_code');
                $existingOrders = DB::table('orders')
                    ->whereIn('invoice_code', $invoiceCodes)
                    ->get(['invoice_code', 'cashier_shift_id'])
                    ->keyBy('invoice_code');

                foreach ($dayDefinitions as $definition) {
                    $existingOrder = $existingOrders->get($definition['invoice_code']);

                    if ($existingOrder) {
                        $shiftIds[(int) $existingOrder->cashier_shift_id] = true;
                        continue;
                    }

                    $cashier = $cashiers->get($definition['cashier_slot']);
                    if (!$cashier) {
                        throw new RuntimeException(
                            "Cashier slot {$definition['cashier_slot']} is not available for {$date}.",
                        );
                    }

                    $transactionTime = CarbonImmutable::parse(
                        $definition['date'] . ' ' . $definition['time'],
                        $timezone,
                    );

                    $shiftId = $this->getOrCreateShift(
                        (int) $cashier->id,
                        $transactionTime,
                    );
                    $shiftIds[$shiftId] = true;

                    $orderItems = $this->buildOrderItems($definition['items'], $products);
                    $grossAmount = array_sum(array_column($orderItems, 'subtotal'));
                    $discountAmount = 0;
                    $finalAmount = $grossAmount - $discountAmount;
                    $isCancelled = $definition['status'] === 'cancelled';
                    $paidAt = $isCancelled ? null : $transactionTime->addMinutes(5);
                    $receiptIssuedAt = $paidAt?->addMinute();
                    $now = CarbonImmutable::now($timezone);

                    $orderId = (int) DB::table('orders')->insertGetId([
                        'invoice_code' => $definition['invoice_code'],
                        'cashier_shift_id' => $shiftId,
                        'cashier_id' => $cashier->id,
                        'cashier_name_snapshot' => $cashier->full_name,
                        'store_name_snapshot' => self::STORE_NAME,
                        'status' => $definition['status'],
                        'order_type' => $definition['order_type'],
                        'gross_amount' => $grossAmount,
                        'discount_amount' => $discountAmount,
                        'final_amount' => $finalAmount,
                        'payment_method' => $definition['payment_method'],
                        'payment_status' => $isCancelled ? 'cancelled' : 'paid',
                        'transaction_time' => $transactionTime->format('Y-m-d H:i:sP'),
                        'paid_at' => $paidAt?->format('Y-m-d H:i:sP'),
                        'receipt_issued_at' => $receiptIssuedAt?->format('Y-m-d H:i:sP'),
                        'created_at' => $transactionTime->format('Y-m-d H:i:sP'),
                        'updated_at' => $now->format('Y-m-d H:i:sP'),
                    ]);

                    foreach ($orderItems as $item) {
                        $pendingItemRows[] = [
                            'order_id' => $orderId,
                            'product_id' => $item['product_id'],
                            'product_name_snapshot' => $item['product_name_snapshot'],
                            'variant_summary_snapshot' => null,
                            'quantity' => $item['quantity'],
                            'unit_price' => $item['unit_price'],
                            'option_price' => 0,
                            'subtotal' => $item['subtotal'],
                            'discount_amount' => 0,
                            'final_subtotal' => $item['subtotal'],
                        ];
                    }
                }

                if ($pendingItemRows !== []) {
                    DB::table('order_items')->insert($pendingItemRows);
                }

                foreach (array_keys($shiftIds) as $shiftId) {
                    $this->recalculateShiftTotals((int) $shiftId, $timezone);
                }
            });
        }
    }

    /**
     * @return array{meta: array<string, mixed>, daily_counts: array<string, int>, orders: array<int, array<string, mixed>>}
     */
    private function loadDefinitions(): array
    {
        if (!is_file(self::DATA_FILE) || !is_readable(self::DATA_FILE)) {
            throw new RuntimeException('Order history JSON is missing or unreadable: ' . self::DATA_FILE);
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
                'Order history JSON is invalid: ' . $exception->getMessage(),
                previous: $exception,
            );
        }

        if (!is_array($payload) || !isset($payload['meta'], $payload['daily_counts'], $payload['orders'])) {
            throw new RuntimeException(
                'order_history.json must contain meta, daily_counts, and orders keys.',
            );
        }

        if (!is_array($payload['orders']) || !array_is_list($payload['orders'])) {
            throw new RuntimeException('order_history.json orders must be a JSON array.');
        }

        return $payload;
    }

    /**
     * Validate dates, daily volumes, invoice uniqueness, and order item payloads.
     *
     * @param array<string, mixed> $payload
     */
    private function validateDefinitions(array $payload): void
    {
        if (!is_array($payload['meta'])) {
            throw new RuntimeException('Order history metadata must be a JSON object.');
        }

        $meta = $payload['meta'];
        $minOrders = (int) ($meta['orders_per_day_min'] ?? 30);
        $maxOrders = (int) ($meta['orders_per_day_max'] ?? 50);
        $counts = [];
        $seenInvoices = [];

        if ($minOrders < 1 || $maxOrders < $minOrders) {
            throw new RuntimeException('Invalid daily order limits in order_history.json metadata.');
        }

        foreach ($payload['orders'] as $index => $order) {
            if (!is_array($order)) {
                throw new RuntimeException("Invalid order definition at index {$index}.");
            }

            foreach (['invoice_code', 'date', 'time', 'cashier_slot', 'status', 'payment_method', 'order_type', 'items'] as $field) {
                if (!array_key_exists($field, $order)) {
                    throw new RuntimeException("Missing '{$field}' in order definition at index {$index}.");
                }
            }

            if (!is_string($order['invoice_code']) || trim($order['invoice_code']) === '') {
                throw new RuntimeException("Invalid invoice_code at order index {$index}.");
            }

            if (isset($seenInvoices[$order['invoice_code']])) {
                throw new RuntimeException("Duplicate invoice_code '{$order['invoice_code']}' in JSON.");
            }
            $seenInvoices[$order['invoice_code']] = true;

            if (!is_string($order['date']) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $order['date'])) {
                throw new RuntimeException("Invalid date at order index {$index}.");
            }

            if (!is_string($order['time']) || !preg_match('/^\d{2}:\d{2}:\d{2}$/', $order['time'])) {
                throw new RuntimeException("Invalid time at order index {$index}.");
            }

            if (!in_array($order['cashier_slot'], [0, 1], true)) {
                throw new RuntimeException("cashier_slot must be 0 or 1 at order index {$index}.");
            }

            if (!in_array($order['status'], ['completed', 'cancelled'], true)) {
                throw new RuntimeException("Unsupported order status at order index {$index}.");
            }

            if (!in_array($order['payment_method'], ['cash', 'qris', 'transfer'], true)) {
                throw new RuntimeException("Unsupported payment method at order index {$index}.");
            }

            if (!in_array($order['order_type'], ['dinein'], true)) {
                throw new RuntimeException("Unsupported order_type at order index {$index}.");
            }

            if (!is_array($order['items']) || !array_is_list($order['items']) || $order['items'] === []) {
                throw new RuntimeException("Order items must be a non-empty array at order index {$index}.");
            }

            foreach ($order['items'] as $itemIndex => $item) {
                if (!is_array($item)
                    || !isset($item['category'], $item['product'], $item['quantity'])
                    || !is_string($item['category'])
                    || !is_string($item['product'])
                    || !is_int($item['quantity'])
                    || $item['quantity'] < 1
                ) {
                    throw new RuntimeException(
                        "Invalid item at order index {$index}, item index {$itemIndex}.",
                    );
                }
            }

            $counts[$order['date']] = ($counts[$order['date']] ?? 0) + 1;
        }

        if ($counts === []) {
            throw new RuntimeException('Order history JSON does not contain any orders.');
        }

        ksort($counts);
        $expectedCounts = $payload['daily_counts'];
        if (!is_array($expectedCounts)) {
            throw new RuntimeException('daily_counts must be a JSON object.');
        }

        ksort($expectedCounts);
        $expectedCounts = array_map('intval', $expectedCounts);
        if ($expectedCounts !== $counts) {
            throw new RuntimeException('daily_counts does not match the order records in order_history.json.');
        }

        foreach ($counts as $date => $count) {
            if ($count < $minOrders || $count > $maxOrders) {
                throw new RuntimeException(
                    "Date {$date} contains {$count} orders; expected {$minOrders}-{$maxOrders}.",
                );
            }
        }
    }

    /**
     * Resolve all product references in JSON using category + product name.
     * Disabled placeholder products are deliberately excluded from demo orders.
     *
     * @param array<int, array<string, mixed>> $orders
     * @return array<string, object>
     */
    private function loadProducts(array $orders): array
    {
        $required = [];
        foreach ($orders as $order) {
            foreach ($order['items'] as $item) {
                $key = $this->productKey($item['category'], $item['product']);
                $required[$key] = [
                    'category' => $item['category'],
                    'product' => $item['product'],
                ];
            }
        }

        $rows = DB::table('products as p')
            ->join('categories as c', 'c.id', '=', 'p.category_id')
            ->where('p.status', '!=', 'disabled')
            ->get([
                'p.id',
                'p.name',
                'p.base_price',
                'c.name as category_name',
            ]);

        $products = [];
        foreach ($rows as $row) {
            $key = $this->productKey($row->category_name, $row->name);
            if (!isset($required[$key])) {
                continue;
            }

            if (isset($products[$key])) {
                throw new RuntimeException(
                    "Duplicate database product found: '{$row->category_name} / {$row->name}'.",
                );
            }

            $products[$key] = $row;
        }

        $missing = [];
        foreach ($required as $key => $reference) {
            if (!isset($products[$key])) {
                $missing[] = $reference['category'] . ' / ' . $reference['product'];
            }
        }

        if ($missing !== []) {
            throw new RuntimeException(
                'Some order-history products are missing or disabled. Run CategorySeeder and ProductSeeder first: ' .
                implode('; ', $missing),
            );
        }

        return $products;
    }

    /**
     * @param array<int, array<string, mixed>> $definitions
     * @param array<string, object> $products
     * @return array<int, array<string, int|string>>
     */
    private function buildOrderItems(array $definitions, array $products): array
    {
        $items = [];

        foreach ($definitions as $definition) {
            $key = $this->productKey($definition['category'], $definition['product']);
            $product = $products[$key] ?? null;

            if (!$product) {
                throw new RuntimeException(
                    "Product {$definition['category']} / {$definition['product']} was not found.",
                );
            }

            $quantity = (int) $definition['quantity'];
            $unitPrice = (int) $product->base_price;
            if ($unitPrice < 0) {
                throw new RuntimeException("Product {$product->name} has an invalid price.");
            }

            $items[] = [
                'product_id' => (int) $product->id,
                'product_name_snapshot' => $product->name,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'subtotal' => $unitPrice * $quantity,
            ];
        }

        return $items;
    }

    /**
     * Create or reuse one demo shift per cashier per business day.
     */
    private function getOrCreateShift(
        int $cashierId,
        CarbonImmutable $transactionTime,
    ): int {
        $shiftStart = $transactionTime->setTime(7, 55);
        $shiftEnd = $transactionTime->setTime(22, 5);
        $shiftStartValue = $shiftStart->format('Y-m-d H:i:sP');

        $existingShift = DB::table('cashier_shifts')
            ->where('cashier_id', $cashierId)
            ->where('start_time', $shiftStartValue)
            ->first(['id']);

        if ($existingShift) {
            return (int) $existingShift->id;
        }

        return (int) DB::table('cashier_shifts')->insertGetId([
            'cashier_id' => $cashierId,
            'start_time' => $shiftStartValue,
            'end_time' => $shiftEnd->format('Y-m-d H:i:sP'),
            'starting_cash' => self::STARTING_CASH,
            'ending_cash' => self::STARTING_CASH,
            'total_sales_cash' => 0,
            'total_sales_qris' => 0,
            'total_sales_transfer' => 0,
            'status' => 'closed',
            'created_at' => $shiftStartValue,
            'updated_at' => $shiftEnd->format('Y-m-d H:i:sP'),
        ]);
    }

    /**
     * Recalculate the selected demo shift from completed and paid orders only.
     */
    private function recalculateShiftTotals(int $shiftId, string $timezone): void
    {
        $shift = DB::table('cashier_shifts')
            ->where('id', $shiftId)
            ->first(['starting_cash']);

        if (!$shift) {
            return;
        }

        $paidOrders = DB::table('orders')
            ->where('cashier_shift_id', $shiftId)
            ->where('status', 'completed')
            ->where('payment_status', 'paid')
            ->get(['payment_method', 'final_amount']);

        $cashSales = 0;
        $qrisSales = 0;
        $transferSales = 0;

        foreach ($paidOrders as $order) {
            $amount = (int) $order->final_amount;
            if ($order->payment_method === 'cash') {
                $cashSales += $amount;
            } elseif ($order->payment_method === 'qris') {
                $qrisSales += $amount;
            } elseif ($order->payment_method === 'transfer') {
                $transferSales += $amount;
            }
        }

        DB::table('cashier_shifts')
            ->where('id', $shiftId)
            ->update([
                'ending_cash' => (int) $shift->starting_cash + $cashSales,
                'total_sales_cash' => $cashSales,
                'total_sales_qris' => $qrisSales,
                'total_sales_transfer' => $transferSales,
                'updated_at' => CarbonImmutable::now($timezone)->format('Y-m-d H:i:sP'),
            ]);
    }

    private function productKey(string $category, string $name): string
    {
        return mb_strtolower(trim($category)) . '|' . mb_strtolower(trim($name));
    }
}
