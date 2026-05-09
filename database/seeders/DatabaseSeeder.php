<?php

namespace Database\Seeders;

use App\Enums\CouponType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Enums\PromotionStatus;
use App\Enums\UserRole;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Promotion;
use App\Models\Review;
use App\Models\StoreSetting;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::factory()->create([
            'name' => 'Administrador MiniShop',
            'email' => 'admin@minishop.com',
            'phone' => '+244 900 000 001',
            'role' => UserRole::Admin->value,
            'password' => Hash::make('password'),
        ]);

        $customer = User::factory()->create([
            'name' => 'Cliente MiniShop',
            'email' => 'cliente@minishop.com',
            'phone' => '+244 900 000 002',
            'role' => UserRole::Customer->value,
            'password' => Hash::make('password'),
        ]);

        $customer->addresses()->create([
            'type' => 'shipping',
            'recipient_name' => $customer->name,
            'phone' => $customer->phone,
            'country' => 'Angola',
            'province' => 'Luanda',
            'city' => 'Luanda',
            'district' => 'Talatona',
            'street' => 'Rua principal',
            'reference' => 'Próximo ao centro comercial',
            'is_default' => true,
        ]);

        $brands = collect(['Apple', 'Sony', 'Nordic Home', 'MiniFit'])->map(
            fn (string $name) => Brand::create([
                'name' => $name,
                'slug' => Str::slug($name),
                'is_active' => true,
            ])
        );

        $categories = collect([
            ['name' => 'Eletrônicos', 'icon' => 'fa-solid fa-mobile-screen-button'],
            ['name' => 'Informática', 'icon' => 'fa-solid fa-laptop'],
            ['name' => 'Casa e Decoração', 'icon' => 'fa-solid fa-couch'],
            ['name' => 'Moda', 'icon' => 'fa-solid fa-shirt'],
            ['name' => 'Beleza', 'icon' => 'fa-solid fa-spa'],
            ['name' => 'Esportes', 'icon' => 'fa-solid fa-dumbbell'],
            ['name' => 'Livros', 'icon' => 'fa-solid fa-book-open'],
        ])->map(fn (array $category, int $index) => Category::create([
            'name' => $category['name'],
            'slug' => Str::slug($category['name']),
            'icon' => $category['icon'],
            'description' => 'Categoria MiniShop para '.$category['name'],
            'position' => $index + 1,
            'is_active' => true,
        ]));

        $catalog = [
            ['MacBook Air M2 13" - 256GB SSD', 'Informática', 1199, 'https://images.unsplash.com/photo-1517336714731-489689fd1ca8?q=80&w=800'],
            ['iPhone 15 Pro Max 256GB', 'Eletrônicos', 1499.90, 'https://images.unsplash.com/photo-1695048133142-1a20484d2569?q=80&w=800'],
            ['PlayStation 5 Slim Edition', 'Eletrônicos', 449, 'https://images.unsplash.com/photo-1606144042614-b2417e99c4e3?q=80&w=800'],
            ['Monitor Gamer Curved 27"', 'Informática', 299, 'https://images.unsplash.com/photo-1527443224154-c4a3942d3acf?q=80&w=800'],
            ['Smartwatch Series 9', 'Eletrônicos', 399, 'https://images.unsplash.com/photo-1523275335684-37898b6baf30?q=80&w=800'],
            ['Sapatilhas Training Flex', 'Esportes', 118, 'https://images.unsplash.com/photo-1542291026-7eec264c27ff?q=80&w=800'],
        ];

        $products = collect($catalog)->map(function (array $item, int $index) use ($brands, $categories) {
            [$name, $categoryName, $price, $image] = $item;
            $product = Product::create([
                'brand_id' => $brands->random()->id,
                'name' => $name,
                'slug' => Str::slug($name),
                'sku' => 'MS-'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT),
                'short_description' => 'Produto premium disponível na MiniShop.',
                'description' => 'Descrição completa preparada para integração com o frontend Angular.',
                'price' => $price,
                'compare_price' => $price * 1.12,
                'cost_price' => $price * 0.68,
                'currency' => 'EUR',
                'status' => ProductStatus::Active->value,
                'is_featured' => $index < 4,
                'is_new' => $index % 2 === 0,
                'published_at' => now(),
                'metadata' => ['rating' => 4.5 + (($index % 5) / 10)],
            ]);

            $category = $categories->firstWhere('name', $categoryName);
            $product->categories()->attach($category->id, ['is_primary' => true]);

            ProductImage::create([
                'product_id' => $product->id,
                'path' => $image,
                'alt_text' => $name,
                'position' => 1,
                'is_primary' => true,
            ]);

            Inventory::create([
                'product_id' => $product->id,
                'quantity' => [24, 8, 15, 4, 10, 18][$index] ?? 10,
                'reserved_quantity' => 0,
                'low_stock_threshold' => 5,
                'warehouse' => 'main',
            ]);

            return $product;
        });

        $coupon = Coupon::create([
            'code' => 'MINI10',
            'name' => 'Desconto MiniShop',
            'type' => CouponType::Percentage->value,
            'value' => 10,
            'minimum_order_amount' => 50,
            'usage_limit' => 500,
            'usage_limit_per_user' => 2,
            'is_active' => true,
            'starts_at' => now()->subDay(),
            'expires_at' => now()->addMonth(),
        ]);

        $promotion = Promotion::create([
            'name' => 'Semana Tech',
            'slug' => 'semana-tech',
            'status' => PromotionStatus::Active->value,
            'discount_value' => 12,
            'discount_type' => 'percentage',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addWeeks(2),
        ]);
        $promotion->products()->attach($products->take(3)->pluck('id'));

        $orderProducts = $products->take(2);
        $subtotal = $orderProducts->sum('price');
        $order = Order::create([
            'user_id' => $customer->id,
            'coupon_id' => $coupon->id,
            'order_number' => 'MS-2026-0481',
            'status' => OrderStatus::Processing->value,
            'currency' => 'EUR',
            'subtotal' => $subtotal,
            'discount_total' => $subtotal * 0.10,
            'tax_total' => 0,
            'shipping_total' => 0,
            'grand_total' => $subtotal * 0.90,
            'billing_address' => ['city' => 'Luanda', 'country' => 'Angola'],
            'shipping_address' => ['city' => 'Luanda', 'country' => 'Angola'],
            'paid_at' => now(),
        ]);

        $orderProducts->each(function (Product $product) use ($order) {
            OrderItem::create([
                'order_id' => $order->id,
                'product_id' => $product->id,
                'product_name' => $product->name,
                'sku' => $product->sku,
                'quantity' => 1,
                'unit_price' => $product->price,
                'line_total' => $product->price,
            ]);
        });

        Payment::create([
            'order_id' => $order->id,
            'provider' => 'manual',
            'method' => 'bank_transfer',
            'status' => PaymentStatus::Paid->value,
            'transaction_id' => 'PAY-'.Str::upper(Str::random(10)),
            'amount' => $order->grand_total,
            'currency' => 'EUR',
            'paid_at' => now(),
        ]);

        OrderStatusHistory::create([
            'order_id' => $order->id,
            'changed_by' => $admin->id,
            'from_status' => OrderStatus::Paid->value,
            'to_status' => OrderStatus::Processing->value,
            'note' => 'Pedido enviado para preparação.',
        ]);

        Review::create([
            'user_id' => $customer->id,
            'product_id' => $products->first()->id,
            'rating' => 5,
            'title' => 'Excelente compra',
            'comment' => 'Produto chegou em ótimo estado.',
            'is_approved' => true,
            'approved_at' => now(),
        ]);

        StoreSetting::insert([
            ['group' => 'general', 'key' => 'store_name', 'value' => json_encode('MiniShop'), 'created_at' => now(), 'updated_at' => now()],
            ['group' => 'general', 'key' => 'currency', 'value' => json_encode('EUR'), 'created_at' => now(), 'updated_at' => now()],
            ['group' => 'orders', 'key' => 'low_stock_threshold', 'value' => json_encode(5), 'created_at' => now(), 'updated_at' => now()],
        ]);
    }
}
