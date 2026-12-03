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
     * Seed randomized demo orders from the Python-generated JSON file.
     * Cashier identity is referenced by employee_code; product ID and price are
     * resolved from the current database and copied into immutable snapshots.
     * DateTime values are stored as UTC DATETIME values for MySQL portability.
     */
    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('OrderHistorySeeder is for development/testing only.');
        }

        $orders = $this->loadDefinitions();
        $this->validateDefinitions($orders);

        $cashierCodes = array_values(array_unique(array_column($orders, 'cashier_employee_code')));
        $cashiers = DB::table('employees as e')
            ->join('users as u', 'u.id', '=', 'e.user_id')
            ->whereIn('e.employee_code', $cashierCodes)
            ->where('e.is_active', true)
            ->whereRaw('LOWER(TRIM(e.position)) IN (?, ?)', ['cashier', 'kasir'])
            ->where('u.role', 'cashier')
            ->get(['e.id', 'e.employee_code', 'e.full_name'])
            ->keyBy('employee_code');

        $missingCashiers = array_values(array_diff($cashierCodes, $cashiers->keys()->all()));
        if ($missingCashiers !== []) {
            throw new RuntimeException(
                'Cashier employee references are missing, inactive, or not linked to a cashier-role user: ' .
                implode(', ', $missingCashiers) . '. Run UserRoleSeeder first.',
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

                    $cashier = $cashiers->get($definition['cashier_employee_code']);
                    if (!$cashier) {
                        throw new RuntimeException(
                            "Cashier {$definition['cashier_employee_code']} was not found for {$date}.",
                        );
                    }

                    $localTransactionTime = CarbonImmutable::parse(
                        $definition['date'] . ' ' . $definition['time'],
                        $timezone,
                    );
                    $transactionTimeUtc = $localTransactionTime->utc();

                    $shiftId = $this->getOrCreateShift(
                        (int) $cashier->id,
                        $localTransactionTime,
                        $timezone,
                    );
                    $shiftIds[$shiftId] = true;

                    $orderItems = $this->buildOrderItems($definition['items'], $products);
                    $grossAmount = array_sum(array_column($orderItems, 'subtotal'));
                    $discountAmount = 0;
                    $finalAmount = $grossAmount;
                    $isCancelled = $definition['status'] === 'cancelled';
                    $paidAtUtc = $isCancelled ? null : $transactionTimeUtc->addMinutes(5);
                    $receiptIssuedAtUtc = $paidAtUtc?->addMinute();
                    $nowUtc = CarbonImmutable::now('UTC');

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
                        'transaction_time' => $transactionTimeUtc->format('Y-m-d H:i:s'),
                        'paid_at' => $paidAtUtc?->format('Y-m-d H:i:s'),
                        'receipt_issued_at' => $receiptIssuedAtUtc?->format('Y-m-d H:i:s'),
                        'created_at' => $transactionTimeUtc->format('Y-m-d H:i:s'),
                        'updated_at' => $nowUtc->format('Y-m-d H:i:s'),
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
                    $this->recalculateShiftTotals((int) $shiftId);
                }
            });
        }
    }

    /** @return array<int, array<string, mixed>> */
    private function loadDefinitions(): array
    {
        if (!is_file(self::DATA_FILE) || !is_readable(self::DATA_FILE)) {
            throw new RuntimeException(
                'Order history JSON is missing or unreadable: ' . self::DATA_FILE .
                '. Run database/seeders/tools/generate_order_history.py first.',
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
                'Order history JSON is invalid: ' . $exception->getMessage(),
                previous: $exception,
            );
        }

        $orders = $payload['orders'] ?? null;
        if (!is_array($orders) || !array_is_list($orders) || $orders === []) {
            throw new RuntimeException('order_history.json must contain a non-empty orders array.');
        }

        return $orders;
    }

    /** @param array<int, mixed> $orders */
    private function validateDefinitions(array $orders): void
    {
        $seenInvoices = [];

        foreach ($orders as $index => $order) {
            if (!is_array($order)) {
                throw new RuntimeException("Invalid order definition at index {$index}.");
            }

            $required = [
                'invoice_code',
                'date',
                'time',
                'cashier_employee_code',
                'status',
                'order_type',
                'payment_method',
                'items',
            ];
            foreach ($required as $field) {
                if (!array_key_exists($field, $order)) {
                    throw new RuntimeException("Missing '{$field}' in order definition at index {$index}.");
                }
            }

            foreach (['invoice_code', 'date', 'time', 'cashier_employee_code'] as $field) {
                if (!is_string($order[$field]) || trim($order[$field]) === '') {
                    throw new RuntimeException("Invalid '{$field}' at order index {$index}.");
                }
            }

            if (strlen($order['invoice_code']) > 50) {
                throw new RuntimeException("invoice_code exceeds 50 characters at order index {$index}.");
            }
            if (isset($seenInvoices[$order['invoice_code']])) {
                throw new RuntimeException("Duplicate invoice_code '{$order['invoice_code']}' in JSON.");
            }
            $seenInvoices[$order['invoice_code']] = true;

            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $order['date']);
            if (!$date || $date->format('Y-m-d') !== $order['date']) {
                throw new RuntimeException("Invalid date at order index {$index}.");
            }

            $time = \DateTimeImmutable::createFromFormat('!H:i:s', $order['time']);
            if (!$time || $time->format('H:i:s') !== $order['time']) {
                throw new RuntimeException("Invalid time at order index {$index}.");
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
                    || trim($item['category']) === ''
                    || !is_string($item['product'])
                    || trim($item['product']) === ''
                    || !is_int($item['quantity'])
                    || $item['quantity'] < 1
                    || $item['quantity'] > 999
                ) {
                    throw new RuntimeException(
                        "Invalid item at order index {$index}, item index {$itemIndex}.",
                    );
                }
            }
        }
    }

    /**
     * Resolve every JSON product using category + product name.
     * Disabled and placeholder products cannot be used in demo sales.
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
            ->where('p.status', 'available')
            ->where('p.base_price', '>', 0)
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
                'Some order-history products are missing, disabled, or have zero price. ' .
                'Run CategorySeeder and ProductSeeder first: ' . implode('; ', $missing),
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

    /** Create or reuse one closed demo shift per cashier per business day. */
    private function getOrCreateShift(
        int $cashierId,
        CarbonImmutable $localTransactionTime,
        string $timezone,
    ): int {
        $shiftStartUtc = $localTransactionTime
            ->setTimezone($timezone)
            ->setTime(7, 55)
            ->utc();
        $shiftEndUtc = $localTransactionTime
            ->setTimezone($timezone)
            ->setTime(22, 5)
            ->utc();
        $shiftStartValue = $shiftStartUtc->format('Y-m-d H:i:s');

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
            'end_time' => $shiftEndUtc->format('Y-m-d H:i:s'),
            'starting_cash' => self::STARTING_CASH,
            'ending_cash' => self::STARTING_CASH,
            'total_sales_cash' => 0,
            'total_sales_qris' => 0,
            'total_sales_transfer' => 0,
            'status' => 'closed',
            'created_at' => $shiftStartValue,
            'updated_at' => $shiftEndUtc->format('Y-m-d H:i:s'),
        ]);
    }

    /** Recalculate shift totals from completed and paid orders only. */
    private function recalculateShiftTotals(int $shiftId): void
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
                'updated_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s'),
            ]);
    }

    private function productKey(string $category, string $name): string
    {
        return mb_strtolower(trim($category)) . '|' . mb_strtolower(trim($name));
    }
}
