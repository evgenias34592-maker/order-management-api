<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class ProductFactory extends Factory
{
    private static array $categories = ['engine', 'brakes', 'suspension', 'electrical', 'body'];

    public function definition(): array
    {
        $category = $this->faker->randomElement(self::$categories);

        return [
            'name' => $this->faker->words(3, true) . ' ' . strtoupper($this->faker->lexify('??-???')),
            'sku' => strtoupper($category[0]) . '-' . strtoupper($this->faker->lexify('????')) . '-' . $this->faker->numerify('####'),
            'price' => $this->faker->randomFloat(2, 5, 2500),
            'stock_quantity' => $this->faker->numberBetween(0, 500),
            'category' => $category,
        ];
    }

    public function inCategory(string $category): static
    {
        return $this->state(['category' => $category]);
    }

    public function outOfStock(): static
    {
        return $this->state(['stock_quantity' => 0]);
    }
}
