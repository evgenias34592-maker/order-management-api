<?php

namespace App\Services;

use App\DTOs\CreateOrderDTO;
use App\DTOs\OrderItemDTO;
use App\Enums\OrderStatus;
use App\Events\OrderStatusChanged;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public function create(CreateOrderDTO $dto): Order
    {
        $order = DB::transaction(function () use ($dto) {
            $productIds = array_column(
                array_map(fn (OrderItemDTO $item) => ['product_id' => $item->productId], $dto->items),
                'product_id'
            );

            $products = Product::whereIn('id', $productIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($dto->items as $item) {
                $product = $products->get($item->productId);

                if ($product->stock_quantity < $item->quantity) {
                    throw ValidationException::withMessages([
                        'items' => "Insufficient stock for: {$product->name}",
                    ]);
                }
            }

            $order = Order::create([
                'customer_id' => $dto->customerId,
                'status' => OrderStatus::New->value,
                'total_amount' => 0,
            ]);

            $total = 0;

            foreach ($dto->items as $item) {
                $product = $products->get($item->productId);
                $lineTotal = $product->price * $item->quantity;

                $order->items()->create([
                    'product_id' => $product->id,
                    'quantity' => $item->quantity,
                    'unit_price' => $product->price,
                    'total_price' => $lineTotal,
                ]);

                $product->decrement('stock_quantity', $item->quantity);

                $total += $lineTotal;
            }

            $order->update(['total_amount' => $total]);

            return $order->load(['customer', 'items.product']);
        });

        try {
            Cache::tags('products')->flush();
        } catch (\Exception) {
            // Redis not available — skipping cache invalidation
        }

        return $order;
    }

    public function updateStatus(Order $order, OrderStatus $newStatus): Order
    {
        if (! $order->status->canTransitionTo($newStatus)) {
            throw ValidationException::withMessages([
                'status' => "Cannot transition from '{$order->status->value}' to '{$newStatus->value}'.",
            ]);
        }

        $previousStatus = $order->status;

        $timestamps = match ($newStatus) {
            OrderStatus::Confirmed => ['confirmed_at' => now()],
            OrderStatus::Shipped => ['shipped_at' => now()],
            default => [],
        };

        $order->update(array_merge(['status' => $newStatus->value], $timestamps));

        OrderStatusChanged::dispatch($order, $previousStatus);

        return $order;
    }
}
