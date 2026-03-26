<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;

class ProductSeeder extends Seeder
{
    public function run(): void
    {
        $categories = ['engine', 'brakes', 'suspension', 'electrical', 'body'];

        foreach ($categories as $category) {
            Product::factory(10)->inCategory($category)->create();
        }

        try {
            Cache::tags('products')->flush();
        } catch (\Exception) {
            // Redis not available in this environment — skipping cache flush
        }
    }
}
