<?php

namespace App\Services\Commerce;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Models\Cart;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CheckoutService
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly PricingService $pricing,
    ) {}

    public function checkout(Cart $cart, array $data): Order
    {
        return DB::transaction(function () use ($cart, $data) {
            $cart = Cart::with('items.product', 'items.variant')->lockForUpdate()->findOrFail($cart->id);

            if ($cart->items->isEmpty()) {
                throw ValidationException::withMessages(['cart' => ['O carrinho está vazio.']]);
            }

            foreach ($cart->items as $item) {
                $status = $item->product->status instanceof ProductStatus ? $item->product->status->value : $item->product->status;

                if ($status !== ProductStatus::Active->value) {
                    throw ValidationException::withMessages(['cart' => ["Produto indisponível: {$item->product->name}."]]);
                }

                if ($item->product_variant_id && (! $item->variant || ! $item->variant->is_active)) {
                    throw ValidationException::withMessages(['cart' => ["Variante indisponível para {$item->product->name}."]]);
                }

                $this->inventory->decrement($item->product, $item->variant, $item->quantity);
            }

            $quote = $this->pricing->quote($cart, $data['coupon_code'] ?? null, $data['shipping_address'] ?? []);
            $order = Order::create([
                'user_id' => $cart->user_id,
                'coupon_id' => $quote['coupon']?->id,
                'order_number' => $this->orderNumber(),
                'status' => OrderStatus::Pending->value,
                'currency' => $cart->currency,
                'subtotal' => $quote['subtotal'],
                'discount_total' => $quote['discount_total'],
                'tax_total' => $quote['tax_total'],
                'shipping_total' => $quote['shipping_total'],
                'grand_total' => $quote['grand_total'],
                'billing_address' => $data['billing_address'] ?? null,
                'shipping_address' => $data['shipping_address'] ?? null,
                'customer_note' => $data['customer_note'] ?? null,
            ]);

            foreach ($cart->items as $item) {
                $unitPrice = (float) ($item->variant?->price ?? $item->product->price);
                $lineSubtotal = round($unitPrice * $item->quantity, 2);
                $lineDiscount = $quote['subtotal'] > 0
                    ? round($quote['discount_total'] * ($lineSubtotal / $quote['subtotal']), 2)
                    : 0;
                $lineTax = $quote['subtotal'] > 0
                    ? round($quote['tax_total'] * ($lineSubtotal / $quote['subtotal']), 2)
                    : 0;

                $order->items()->create([
                    'product_id' => $item->product_id,
                    'product_variant_id' => $item->product_variant_id,
                    'product_name' => $item->product->name,
                    'sku' => $item->variant?->sku ?? $item->product->sku,
                    'quantity' => $item->quantity,
                    'unit_price' => $unitPrice,
                    'discount_total' => $lineDiscount,
                    'tax_total' => $lineTax,
                    'line_total' => max(0, $lineSubtotal - $lineDiscount + $lineTax),
                    'options' => $item->options,
                ]);
            }

            if ($quote['coupon']) {
                $this->pricing->incrementCouponUsage($quote['coupon']);
            }

            $order->payment()->create([
                'provider' => $data['payment_provider'] ?? 'manual',
                'method' => $data['payment_method'] ?? 'cash_on_delivery',
                'status' => PaymentStatus::Pending->value,
                'amount' => $quote['grand_total'],
                'currency' => $cart->currency,
                'payload' => $data['payment_payload'] ?? null,
            ]);

            $order->statusHistories()->create([
                'changed_by' => $cart->user_id,
                'to_status' => OrderStatus::Pending->value,
                'note' => 'Pedido criado a partir do checkout.',
            ]);

            $cart->items()->delete();

            return $order->load(['items.product.primaryImage', 'payment', 'coupon']);
        });
    }

    private function orderNumber(): string
    {
        do {
            $number = 'MS-'.now()->format('Ymd').'-'.Str::upper(Str::random(6));
        } while (Order::where('order_number', $number)->exists());

        return $number;
    }
}
