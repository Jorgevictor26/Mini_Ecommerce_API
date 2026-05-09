<?php

namespace App\Http\Controllers\Api;

use App\Enums\ProductStatus;
use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Commerce\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CartController extends Controller
{
    public function __construct(private readonly InventoryService $inventory) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json($this->cart($request)->load('items.product.primaryImage', 'items.variant'));
    }

    public function add(Request $request): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'exists:products,id'],
            'product_variant_id' => ['nullable', 'exists:product_variants,id'],
            'quantity' => ['required', 'integer', 'min:1'],
        ]);

        $product = Product::findOrFail($data['product_id']);
        $status = $product->status instanceof ProductStatus ? $product->status->value : $product->status;

        if ($status !== ProductStatus::Active->value) {
            throw ValidationException::withMessages(['product_id' => ['Produto indisponível para compra.']]);
        }

        $variant = null;

        if (! empty($data['product_variant_id'])) {
            $variant = ProductVariant::where('product_id', $product->id)->findOrFail($data['product_variant_id']);

            if (! $variant->is_active) {
                throw ValidationException::withMessages(['product_variant_id' => ['Variante indisponível para compra.']]);
            }
        }

        $this->inventory->assertAvailable($product, $variant, $data['quantity']);

        $cart = $this->cart($request);
        $item = $cart->items()->updateOrCreate(
            [
                'product_id' => $product->id,
                'product_variant_id' => $data['product_variant_id'] ?? null,
            ],
            [
                'quantity' => $data['quantity'],
                'unit_price' => $variant?->price ?? $product->price,
            ]
        );

        return response()->json($item->load('product.primaryImage', 'variant'), 201);
    }

    public function remove(Request $request, int $itemId): JsonResponse
    {
        $this->cart($request)->items()->whereKey($itemId)->delete();

        return response()->json(['message' => 'Cart item removed.']);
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
