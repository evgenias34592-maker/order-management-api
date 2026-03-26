<?php

namespace App\Providers;

use App\Events\OrderStatusChanged;
use App\Listeners\HandleOrderConfirmed;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Event::listen(OrderStatusChanged::class, HandleOrderConfirmed::class);

        RateLimiter::for('orders', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip())->response(function () {
                return response()->json(['message' => 'Too many order requests. Please wait before trying again.'], 429);
            });
        });
    }
}

