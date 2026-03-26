<?php

namespace App\Models;

use App\Enums\ExportStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderExport extends Model
{
    protected $fillable = [
        'order_id',
        'status',
        'attempts',
        'exported_at',
        'response_code',
    ];

    protected $casts = [
        'status' => ExportStatus::class,
        'exported_at' => 'datetime',
        'attempts' => 'integer',
        'response_code' => 'integer',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
