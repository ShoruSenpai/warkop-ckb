<?php

namespace App\Http\Resources\Cashier;

use App\Models\OrderItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $timezone = config('business.timezone', 'Asia/Jakarta');

        return [
            'id' => $this->id,
            'invoice_code' => $this->invoice_code,
            'cashier_shift_id' => $this->cashier_shift_id,
            'cashier_id' => $this->cashier_id,
            'cashier_name_snapshot' => $this->cashier_name_snapshot,
            'store_name_snapshot' => $this->store_name_snapshot,
            'status' => $this->status,
            'order_type' => $this->order_type,
            'payment_method' => $this->payment_method,
            'payment_status' => $this->payment_status,
            'gross_amount' => (int) $this->gross_amount,
            'discount_amount' => (int) $this->discount_amount,
            'final_amount' => (int) $this->final_amount,
            'transaction_time' => $this->transaction_time?->setTimezone($timezone)->toIso8601String(),
            'paid_at' => $this->paid_at?->setTimezone($timezone)->toIso8601String(),
            'receipt_issued_at' => $this->receipt_issued_at?->setTimezone($timezone)->toIso8601String(),
            'items' => $this->items->map(fn (OrderItem $item): array => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'product_name_snapshot' => $item->product_name_snapshot,
                'variant_summary_snapshot' => $item->variant_summary_snapshot,
                'quantity' => (int) $item->quantity,
                'unit_price' => (int) $item->unit_price,
                'option_price' => (int) $item->option_price,
                'subtotal' => (int) $item->subtotal,
                'discount_amount' => (int) $item->discount_amount,
                'final_subtotal' => (int) $item->final_subtotal,
                'options' => $item->options->map(fn ($option): array => [
                    'option_value_id' => $option->option_value_id,
                    'option_group_name_snapshot' => $option->option_group_name_snapshot,
                    'option_name_snapshot' => $option->option_name_snapshot,
                    'extra_price_snapshot' => (int) $option->extra_price_snapshot,
                ])->values(),
            ])->values(),
        ];
    }
}
