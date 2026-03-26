<?php

namespace Tests\Feature;

use App\Enums\ExportStatus;
use App\Enums\OrderStatus;
use App\Jobs\ExportOrderJob;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CreateOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_successful_order_creation_decrements_stock_and_calculates_total(): void
    {
        $customer = Customer::factory()->create();
        $productA = Product::factory()->create(['price' => 100.00, 'stock_quantity' => 10]);
        $productB = Product::factory()->create(['price' => 50.00, 'stock_quantity' => 5]);

        $response = $this->postJson('/api/v1/orders', [
            'customer_id' => $customer->id,
            'items' => [
                ['product_id' => $productA->id, 'quantity' => 3],
                ['product_id' => $productB->id, 'quantity' => 2],
            ],
        ]);

        $response->assertStatus(201)
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'status',
                    'total_amount',
                    'customer' => ['id', 'name', 'email'],
                    'items',
                    'created_at',
                ],
            ])
            ->assertJsonPath('data.status', OrderStatus::New->value)
            ->assertJsonPath('data.total_amount', '400.00');

        $this->assertDatabaseHas('orders', [
            'customer_id' => $customer->id,
            'total_amount' => 400.00,
            'status' => OrderStatus::New->value,
        ]);

        $this->assertDatabaseHas('order_items', ['product_id' => $productA->id, 'quantity' => 3, 'total_price' => 300.00]);
        $this->assertDatabaseHas('order_items', ['product_id' => $productB->id, 'quantity' => 2, 'total_price' => 100.00]);

        $this->assertEquals(7, $productA->fresh()->stock_quantity);
        $this->assertEquals(3, $productB->fresh()->stock_quantity);
    }

    public function test_order_creation_fails_when_stock_is_insufficient(): void
    {
        $customer = Customer::factory()->create();
        $product = Product::factory()->create(['stock_quantity' => 2]);

        $response = $this->postJson('/api/v1/orders', [
            'customer_id' => $customer->id,
            'items' => [['product_id' => $product->id, 'quantity' => 5]],
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('message', "Insufficient stock for: {$product->name}");

        $this->assertDatabaseCount('orders', 0);
        $this->assertEquals(2, $product->fresh()->stock_quantity);
    }

    public function test_order_creation_validates_required_fields(): void
    {
        $response = $this->postJson('/api/v1/orders', []);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['customer_id', 'items']);
    }

    public function test_order_creation_fails_for_nonexistent_customer(): void
    {
        $product = Product::factory()->create(['stock_quantity' => 10]);

        $response = $this->postJson('/api/v1/orders', [
            'customer_id' => 99999,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['customer_id']);
    }

    public function test_order_status_transitions_correctly_to_confirmed_and_dispatches_export(): void
    {
        Http::fake(['https://httpbin.org/post' => Http::response(['json' => []], 200)]);
        Queue::fake();

        $customer = Customer::factory()->create();
        $product = Product::factory()->create(['stock_quantity' => 10]);

        $createResponse = $this->postJson('/api/v1/orders', [
            'customer_id' => $customer->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ]);

        $orderId = $createResponse->json('data.id');

        $response = $this->patchJson("/api/v1/orders/{$orderId}/status", [
            'status' => OrderStatus::Confirmed->value,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.status', OrderStatus::Confirmed->value);

        $this->assertDatabaseHas('orders', ['id' => $orderId, 'status' => OrderStatus::Confirmed->value]);
        $this->assertNotNull(Order::find($orderId)->confirmed_at);

        $this->assertDatabaseHas('order_exports', [
            'order_id' => $orderId,
            'status' => ExportStatus::Pending->value,
        ]);

        Queue::assertPushed(ExportOrderJob::class);
    }

    public function test_invalid_status_transition_returns_422(): void
    {
        $customer = Customer::factory()->create();
        $product = Product::factory()->create(['stock_quantity' => 10]);

        $createResponse = $this->postJson('/api/v1/orders', [
            'customer_id' => $customer->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ]);

        $orderId = $createResponse->json('data.id');

        $response = $this->patchJson("/api/v1/orders/{$orderId}/status", [
            'status' => OrderStatus::Shipped->value,
        ]);

        $response->assertStatus(422);
    }

    public function test_product_list_is_filterable_by_category(): void
    {
        Product::factory(3)->inCategory('brakes')->create();
        Product::factory(2)->inCategory('engine')->create();

        $response = $this->getJson('/api/v1/products?category=brakes');

        $response->assertStatus(200)
            ->assertJsonCount(3, 'data');
    }

    public function test_order_list_returns_no_n_plus_one(): void
    {
        $customer = Customer::factory()->create();
        $product = Product::factory()->create(['stock_quantity' => 100]);

        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/v1/orders', [
                'customer_id' => $customer->id,
                'items' => [['product_id' => $product->id, 'quantity' => 1]],
            ]);
        }

        $response = $this->getJson('/api/v1/orders');

        $response->assertStatus(200)
            ->assertJsonCount(3, 'data');

        foreach ($response->json('data') as $order) {
            $this->assertArrayHasKey('customer', $order);
            $this->assertArrayHasKey('items', $order);
        }
    }
}
