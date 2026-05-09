<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Services\Commerce\CheckoutService;
use App\Services\Commerce\PricingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CheckoutController extends Controller
{
    public function quote(Request $request, PricingService $pricing): JsonResponse
    {
        $data = $request->validate([
            'coupon_code' => ['nullable', 'string', 'max:80'],
            'shipping_address' => ['nullable', 'array'],
        ]);

        $cart = $this->cart($request)->load('items.product', 'items.variant');

        return response()->json($pricing->quote($cart, $data['coupon_code'] ?? null, $data['shipping_address'] ?? []));
    }

    public function store(Request $request, CheckoutService $checkout): JsonResponse
    {
        $data = $request->validate([
            'coupon_code' => ['nullable', 'string', 'max:80'],
            'billing_address' => ['required', 'array'],
            'shipping_address' => ['required', 'array'],
            'customer_note' => ['nullable', 'string', 'max:1000'],
            'payment_provider' => ['nullable', 'string', 'max:80'],
            'payment_method' => ['nullable', 'string', 'max:80'],
            'payment_payload' => ['nullable', 'array'],
        ]);

        return response()->json($checkout->checkout($this->cart($request), $data), 201);
    }

    private function cart(Request $request): Cart
    {
        if ($request->user()) {
            return Cart::firstOrCreate(['user_id' => $request->user()->id], ['currency' => 'EUR']);
        }

        $sessionId = $request->header('X-Cart-Session') ?: (string) Str::uuid();

        return Cart::firstOrCreate(['session_id' => $sessionId], ['currency' => 'EUR']);
    }
}
