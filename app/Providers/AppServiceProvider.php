<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use App\Services\SupabaseService;
use App\Services\InventoryStockService;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Bind SupabaseService sebagai singleton
        $this->app->singleton(SupabaseService::class, function () {
            return new SupabaseService();
        });

        // InventoryStockService inject SupabaseService
        $this->app->singleton(InventoryStockService::class, function ($app) {
            return new InventoryStockService($app->make(SupabaseService::class));
        });
    }

    public function boot(): void
    {
        //
    }
}
