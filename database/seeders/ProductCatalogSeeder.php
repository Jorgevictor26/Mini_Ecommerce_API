<?php

namespace Database\Seeders;

use App\Enums\ProductStatus;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class ProductCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $categories = collect([
            ['name' => 'Eletrônicos', 'icon' => 'fa-solid fa-mobile-screen-button'],
            ['name' => 'Informática', 'icon' => 'fa-solid fa-laptop'],
            ['name' => 'Casa e Decoração', 'icon' => 'fa-solid fa-couch'],
            ['name' => 'Moda', 'icon' => 'fa-solid fa-shirt'],
            ['name' => 'Beleza', 'icon' => 'fa-solid fa-spa'],
            ['name' => 'Esportes', 'icon' => 'fa-solid fa-dumbbell'],
            ['name' => 'Livros', 'icon' => 'fa-solid fa-book-open'],
        ])->mapWithKeys(fn (array $category, int $index) => [
            $category['name'] => Category::updateOrCreate(
                ['slug' => Str::slug($category['name'])],
                [
                    'name' => $category['name'],
                    'icon' => $category['icon'],
                    'description' => 'Categoria MiniShop para '.$category['name'],
                    'position' => $index + 1,
                    'is_active' => true,
                ]
            ),
        ]);

        $brands = collect(['Apple', 'Sony', 'Logitech', 'Nordic Home', 'MiniFit', 'UrbanStyle', 'Glow Lab', 'BookHouse'])
            ->mapWithKeys(fn (string $name) => [
                $name => Brand::updateOrCreate(
                    ['slug' => Str::slug($name)],
                    ['name' => $name, 'is_active' => true]
                ),
            ]);

        $products = [
            ['MacBook Air M2 13" 256GB', 'Informática', 'Apple', 1199, 1349, 24, 'https://images.unsplash.com/photo-1517336714731-489689fd1ca8?q=80&w=1200'],
            ['iPhone 15 Pro Max 256GB', 'Eletrônicos', 'Apple', 1499.90, 1599, 8, 'https://images.unsplash.com/photo-1695048133142-1a20484d2569?q=80&w=1200'],
            ['PlayStation 5 Slim Edition', 'Eletrônicos', 'Sony', 449, 549, 15, 'https://images.unsplash.com/photo-1606144042614-b2417e99c4e3?q=80&w=1200'],
            ['Monitor Gamer Curved 27"', 'Informática', 'Sony', 299, 350, 4, 'https://images.unsplash.com/photo-1527443224154-c4a3942d3acf?q=80&w=1200'],
            ['Teclado Mecânico RGB Pro', 'Informática', 'Logitech', 89.90, 120, 42, 'https://images.unsplash.com/photo-1587829741301-dc798b83add3?q=80&w=1200'],
            ['Auscultadores Noise Cancelling', 'Eletrônicos', 'Sony', 249, 299, 21, 'https://images.unsplash.com/photo-1505740420928-5e560c06d30e?q=80&w=1200'],
            ['Smartwatch Series 9', 'Eletrônicos', 'Apple', 399, 449, 10, 'https://images.unsplash.com/photo-1523275335684-37898b6baf30?q=80&w=1200'],
            ['Candeeiro de Mesa Nordic', 'Casa e Decoração', 'Nordic Home', 39.90, 55, 18, 'https://images.unsplash.com/photo-1507473885765-e6ed057f782c?q=80&w=1200'],
            ['Poltrona Lounge Minimal', 'Casa e Decoração', 'Nordic Home', 189, 230, 9, 'https://images.unsplash.com/photo-1567538096630-e0c55bd6374c?q=80&w=1200'],
            ['Casaco Essential Urban', 'Moda', 'UrbanStyle', 74.90, 95, 16, 'https://images.unsplash.com/photo-1523398002811-999ca8dec234?q=80&w=1200'],
            ['Sapatilhas Training Flex', 'Esportes', 'MiniFit', 118, 145, 18, 'https://images.unsplash.com/photo-1542291026-7eec264c27ff?q=80&w=1200'],
            ['Mochila Everyday Tech', 'Moda', 'UrbanStyle', 64.90, 82, 27, 'https://images.unsplash.com/photo-1553062407-98eeb64c6a62?q=80&w=1200'],
            ['Kit Skincare Glow Daily', 'Beleza', 'Glow Lab', 62.50, 79.90, 31, 'https://images.unsplash.com/photo-1556228578-8c89e6adf883?q=80&w=1200'],
            ['Perfume Citrus Noir 100ml', 'Beleza', 'Glow Lab', 84, 105, 20, 'https://images.unsplash.com/photo-1594035910387-fea47794261f?q=80&w=1200'],
            ['Livro Hábitos de Alta Performance', 'Livros', 'BookHouse', 24.90, 31, 53, 'https://images.unsplash.com/photo-1544947950-fa07a98d237f?q=80&w=1200'],
            ['Guia Prático de Finanças Pessoais', 'Livros', 'BookHouse', 19.90, 25, 34, 'https://images.unsplash.com/photo-1497633762265-9d179a990aa6?q=80&w=1200'],
        ];

        collect($products)->each(function (array $item, int $index) use ($brands, $categories) {
            [$name, $categoryName, $brandName, $price, $comparePrice, $stock, $image] = $item;

            $product = Product::updateOrCreate(
                ['slug' => Str::slug($name)],
                [
                    'brand_id' => $brands[$brandName]->id,
                    'name' => $name,
                    'sku' => 'MS-CAT-'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT),
                    'short_description' => 'Produto selecionado pela MiniShop.',
                    'description' => 'Produto real do catálogo dinâmico, consumido via JSON API Laravel.',
                    'price' => $price,
                    'compare_price' => $comparePrice,
                    'cost_price' => round($price * 0.68, 2),
                    'currency' => 'EUR',
                    'status' => ProductStatus::Active->value,
                    'is_featured' => $index < 8,
                    'is_new' => $index % 3 === 0,
                    'published_at' => now(),
                    'metadata' => ['rating' => 4.3 + (($index % 7) / 10)],
                ]
            );

            $product->categories()->sync([$categories[$categoryName]->id => ['is_primary' => true]]);

            ProductImage::updateOrCreate(
                ['product_id' => $product->id, 'position' => 1],
                [
                    'path' => $image,
                    'alt_text' => $name,
                    'is_primary' => true,
                ]
            );

            Inventory::updateOrCreate(
                ['product_id' => $product->id, 'product_variant_id' => null, 'warehouse' => 'main'],
                [
                    'quantity' => $stock,
                    'reserved_quantity' => 0,
                    'low_stock_threshold' => 5,
                ]
            );
        });
    }
}
