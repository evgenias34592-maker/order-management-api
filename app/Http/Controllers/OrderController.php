<?php

namespace App\Http\Controllers;

use App\DTOs\CreateOrderDTO;
use App\DTOs\OrderItemDTO;
use App\Enums\OrderStatus;
use App\Http\Requests\OrderIndexRequest;
use App\Http\Requests\StoreOrderRequest;
use App\Http\Requests\UpdateOrderStatusRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class OrderController extends Controller
{
    public function __construct(private readonly OrderService $orderService) {}

    public function index(OrderIndexRequest $request): AnonymousResourceCollection
    {
        $orders = Order::with(['customer', 'items.product'])
            ->when($request->validated('status'), fn ($q, $status) => $q->byStatus($status))
            ->when($request->validated('customer_id'), fn ($q, $id) => $q->byCustomer($id))
            ->inDateRange($request->validated('date_from'), $request->validated('date_to'))
            ->latest()
            ->paginate($request->validated('per_page', 15));

        return OrderResource::collection($orders);
    }

    public function store(StoreOrderRequest $request): JsonResponse
    {
        $dto = new CreateOrderDTO(
            customerId: $request->validated('customer_id'),
            items: array_map(
                fn (array $item) => new OrderItemDTO($item['product_id'], $item['quantity']),
                $request->validated('items')
            ),
        );

        $order = $this->orderService->create($dto);

        return (new OrderResource($order))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Order $order): OrderResource
    {
        $order->load(['customer', 'items.product']);

        return new OrderResource($order);
    }

    public function updateStatus(UpdateOrderStatusRequest $request, Order $order): OrderResource
    {
        $newStatus = OrderStatus::from($request->validated('status'));

        $order = $this->orderService->updateStatus($order, $newStatus);

        $order->load(['customer', 'items.product']);

        return new OrderResource($order);
    }
}
