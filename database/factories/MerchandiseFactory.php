<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class MerchandiseFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
            'points_required' => 500,
            'stock' => 5,
            'image_url' => null,
            'is_active' => true,
        ];
    }
}
