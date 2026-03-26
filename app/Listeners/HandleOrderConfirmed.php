<?php

namespace App\Listeners;

use App\Enums\ExportStatus;
use App\Enums\OrderStatus;
use App\Events\OrderStatusChanged;
use App\Jobs\ExportOrderJob;
use App\Models\OrderExport;

class HandleOrderConfirmed
{
    public function handle(OrderStatusChanged $event): void
    {
        if ($event->order->status !== OrderStatus::Confirmed) {
            return;
        }

        $export = OrderExport::create([
            'order_id' => $event->order->id,
            'status' => ExportStatus::Pending->value,
        ]);

        ExportOrderJob::dispatch($export)->onQueue('exports');
    }
}
