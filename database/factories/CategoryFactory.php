<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class CategoryFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->words(2, true);

        return [
            'name' => Str::title($name),
            'slug' => Str::slug($name),
            'icon' => 'fa-solid fa-tag',
            'description' => fake()->sentence(),
            'position' => fake()->numberBetween(1, 20),
            'is_active' => true,
        ];
    }
}
