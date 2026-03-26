<?php

namespace App\Jobs;

use App\Enums\ExportStatus;
use App\Models\OrderExport;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;

class ExportOrderJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 10;

    public function __construct(private readonly OrderExport $export) {}

    public function handle(): void
    {
        $url = config('services.order_export.url');

        $response = Http::timeout(15)->post($url, [
            'order_id' => $this->export->order_id,
            'exported_at' => now()->toIso8601String(),
        ]);

        $response->throw();

        $this->export->update([
            'status' => ExportStatus::Success->value,
            'attempts' => $this->attempts(),
            'exported_at' => now(),
            'response_code' => $response->status(),
        ]);
    }

    public function failed(\Throwable $exception): void
    {
        $this->export->update([
            'status' => ExportStatus::Failed->value,
            'attempts' => $this->attempts(),
        ]);
    }
}
