<?php

namespace Database\Factories;

use App\Enums\OrderStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class OrderFactory extends Factory
{
    public function definition(): array
    {
        $subtotal = fake()->randomFloat(2, 80, 2200);
        $shipping = fake()->randomFloat(2, 0, 25);
        $discount = fake()->randomFloat(2, 0, 80);

        return [
            'user_id' => User::factory(),
            'order_number' => strtoupper(fake()->unique()->bothify('MS-2026-####')),
            'status' => fake()->randomElement(array_column(OrderStatus::cases(), 'value')),
            'currency' => 'EUR',
            'subtotal' => $subtotal,
            'discount_total' => $discount,
            'tax_total' => 0,
            'shipping_total' => $shipping,
            'grand_total' => $subtotal + $shipping - $discount,
            'billing_address' => ['city' => 'Luanda', 'country' => 'Angola'],
            'shipping_address' => ['city' => 'Luanda', 'country' => 'Angola'],
        ];
    }
}
