<?php

namespace App\Services\Commerce;

use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public function availableFor(Product $product, ?ProductVariant $variant = null): int
    {
        return Inventory::query()
            ->where('product_id', $product->id)
            ->when(
                $variant,
                fn ($query) => $query->where('product_variant_id', $variant->id),
                fn ($query) => $query->whereNull('product_variant_id')
            )
            ->get()
            ->sum(fn (Inventory $inventory) => max(0, $inventory->quantity - $inventory->reserved_quantity));
    }

    public function assertAvailable(Product $product, ?ProductVariant $variant, int $quantity): void
    {
        if ($this->availableFor($product, $variant) < $quantity) {
            throw ValidationException::withMessages([
                'stock' => ["Stock insuficiente para {$product->name}."],
            ]);
        }
    }

    public function decrement(Product $product, ?ProductVariant $variant, int $quantity): void
    {
        $remaining = $quantity;

        $inventories = Inventory::query()
            ->where('product_id', $product->id)
            ->when(
                $variant,
                fn ($query) => $query->where('product_variant_id', $variant->id),
                fn ($query) => $query->whereNull('product_variant_id')
            )
            ->orderByDesc('quantity')
            ->lockForUpdate()
            ->get();

        foreach ($inventories as $inventory) {
            $available = max(0, $inventory->quantity - $inventory->reserved_quantity);

            if ($available <= 0) {
                continue;
            }

            $take = min($available, $remaining);
            $inventory->decrement('quantity', $take);
            $remaining -= $take;

            if ($remaining === 0) {
                return;
            }
        }

        throw ValidationException::withMessages([
            'stock' => ["Stock insuficiente para {$product->name}."],
        ]);
    }

    public function increment(Product $product, ?ProductVariant $variant, int $quantity): void
    {
        $inventory = Inventory::query()
            ->where('product_id', $product->id)
            ->when(
                $variant,
                fn ($query) => $query->where('product_variant_id', $variant->id),
                fn ($query) => $query->whereNull('product_variant_id')
            )
            ->orderBy('id')
            ->lockForUpdate()
            ->first();

        if ($inventory) {
            $inventory->increment('quantity', $quantity);

            return;
        }

        Inventory::create([
            'product_id' => $product->id,
            'product_variant_id' => $variant?->id,
            'quantity' => $quantity,
            'reserved_quantity' => 0,
            'warehouse' => 'main',
        ]);
    }
}
