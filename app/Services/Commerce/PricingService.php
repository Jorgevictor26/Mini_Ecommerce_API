<?php

namespace App\Services\Commerce;

use App\Enums\CouponType;
use App\Models\Cart;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\StoreSetting;
use Illuminate\Validation\ValidationException;

class PricingService
{
    public function quote(Cart $cart, ?string $couponCode = null, array $shippingAddress = []): array
    {
        $cart->loadMissing('items.product', 'items.variant');

        $subtotal = round((float) $cart->items->sum(
            fn ($item) => (float) ($item->variant?->price ?? $item->product->price) * $item->quantity
        ), 2);

        $coupon = $couponCode ? $this->findValidCoupon($couponCode, $cart, $subtotal) : null;
        $shippingTotal = $this->shippingTotal($subtotal, $shippingAddress);
        $discountTotal = $coupon ? $this->discountTotal($coupon, $subtotal, $shippingTotal) : 0.0;

        if ($coupon && $coupon->type === CouponType::FreeShipping) {
            $shippingTotal = 0.0;
        }

        $taxableTotal = max(0, $subtotal - $discountTotal) + $shippingTotal;
        $taxTotal = round($taxableTotal * $this->taxRate($shippingAddress), 2);
        $grandTotal = round(max(0, $subtotal - $discountTotal) + $shippingTotal + $taxTotal, 2);

        return [
            'coupon' => $coupon,
            'subtotal' => $subtotal,
            'discount_total' => round($discountTotal, 2),
            'shipping_total' => round($shippingTotal, 2),
            'tax_total' => $taxTotal,
            'grand_total' => $grandTotal,
        ];
    }

    public function incrementCouponUsage(Coupon $coupon): void
    {
        $coupon->increment('used_count');
    }

    private function findValidCoupon(string $code, Cart $cart, float $subtotal): Coupon
    {
        $coupon = Coupon::whereRaw('LOWER(code) = ?', [mb_strtolower(trim($code))])
            ->lockForUpdate()
            ->first();

        if (! $coupon || ! $coupon->is_active) {
            throw ValidationException::withMessages(['coupon_code' => ['Cupão inválido ou inativo.']]);
        }

        if ($coupon->starts_at && $coupon->starts_at->isFuture()) {
            throw ValidationException::withMessages(['coupon_code' => ['Cupão ainda não está disponível.']]);
        }

        if ($coupon->expires_at && $coupon->expires_at->isPast()) {
            throw ValidationException::withMessages(['coupon_code' => ['Cupão expirado.']]);
        }

        if ($coupon->usage_limit !== null && $coupon->used_count >= $coupon->usage_limit) {
            throw ValidationException::withMessages(['coupon_code' => ['Cupão atingiu o limite de uso.']]);
        }

        if ($coupon->minimum_order_amount !== null && $subtotal < (float) $coupon->minimum_order_amount) {
            throw ValidationException::withMessages([
                'coupon_code' => ['Subtotal abaixo do mínimo exigido para este cupão.'],
            ]);
        }

        if ($coupon->usage_limit_per_user !== null && $cart->user_id) {
            $userUsage = Order::where('user_id', $cart->user_id)->where('coupon_id', $coupon->id)->count();

            if ($userUsage >= $coupon->usage_limit_per_user) {
                throw ValidationException::withMessages(['coupon_code' => ['Cupão já usado no limite permitido.']]);
            }
        }

        return $coupon;
    }

    private function discountTotal(Coupon $coupon, float $subtotal, float $shippingTotal): float
    {
        $discount = match ($coupon->type) {
            CouponType::Fixed => min((float) $coupon->value, $subtotal),
            CouponType::Percentage => $subtotal * min((float) $coupon->value, 100) / 100,
            CouponType::FreeShipping => 0,
        };

        if ($coupon->maximum_discount_amount !== null) {
            $discount = min($discount, (float) $coupon->maximum_discount_amount);
        }

        return round(max(0, $discount), 2);
    }

    private function shippingTotal(float $subtotal, array $shippingAddress): float
    {
        $settings = $this->setting('shipping', [
            'base' => 7.5,
            'free_over' => 250,
            'luanda_base' => 4.5,
        ]);

        if ($subtotal <= 0 || ($settings['free_over'] ?? null) && $subtotal >= (float) $settings['free_over']) {
            return 0.0;
        }

        $province = mb_strtolower((string) ($shippingAddress['province'] ?? ''));

        return round($province === 'luanda'
            ? (float) ($settings['luanda_base'] ?? $settings['base'] ?? 0)
            : (float) ($settings['base'] ?? 0), 2);
    }

    private function taxRate(array $shippingAddress): float
    {
        $settings = $this->setting('tax', ['rate' => 0]);

        return max(0, (float) ($settings['rate'] ?? 0));
    }

    private function setting(string $key, array $fallback): array
    {
        $setting = StoreSetting::where('key', $key)->first();

        return is_array($setting?->value) ? $setting->value : $fallback;
    }
}
