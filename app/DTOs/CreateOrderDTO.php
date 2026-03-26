<?php

namespace App\DTOs;

readonly class CreateOrderDTO
{
    /**
     * @param  OrderItemDTO[]  $items
     */
    public function __construct(
        public int $customerId,
        public array $items,
    ) {}
}
