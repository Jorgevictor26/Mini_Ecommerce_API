<?php

namespace Database\Factories;

use App\Enums\ProductStatus;
use App\Models\Brand;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class ProductFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->words(4, true);
        $price = fake()->randomFloat(2, 20, 1500);

        return [
            'brand_id' => Brand::factory(),
            'name' => Str::title($name),
            'slug' => Str::slug($name),
            'sku' => strtoupper(fake()->unique()->bothify('MS-####-???')),
            'short_description' => fake()->sentence(),
            'description' => fake()->paragraphs(3, true),
            'price' => $price,
            'compare_price' => $price + fake()->randomFloat(2, 10, 180),
            'cost_price' => $price * 0.65,
            'currency' => 'EUR',
            'status' => ProductStatus::Active->value,
            'is_featured' => fake()->boolean(35),
            'is_new' => fake()->boolean(30),
            'is_digital' => false,
            'weight' => fake()->randomFloat(2, 0.2, 8),
            'dimensions' => ['width' => 20, 'height' => 10, 'depth' => 15],
            'metadata' => ['rating' => fake()->randomFloat(1, 3.8, 5)],
            'published_at' => now(),
        ];
    }
}
