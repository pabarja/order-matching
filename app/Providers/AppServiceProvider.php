<?php

namespace App\Providers;

use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Repositories\Contracts\TradeRepositoryInterface;
use App\Repositories\OrderRepository;
use App\Repositories\TradeRepository;
use App\Services\OrderbookService;
use App\Services\OrderMatchingService;
use App\Services\OrderService;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Register Repositories
        $this->app->bind(OrderRepositoryInterface::class, OrderRepository::class);

        $this->app->bind(TradeRepositoryInterface::class, TradeRepository::class);

        // Register Services
        $this->app->singleton(OrderbookService::class);
        $this->app->singleton(OrderMatchingService::class);
        $this->app->singleton(OrderService::class);

    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
