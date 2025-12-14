<?php

namespace UserDiscounts;

use Illuminate\Support\ServiceProvider;
use UserDiscounts\Services\DiscountService;

class UserDiscountsServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     *
     * @return void
     */
    public function register()
    {
        // Merge config
        $this->mergeConfigFrom(
            __DIR__.'/Config/discounts.php', 'discounts'
        );

        // Register the service as a singleton
        $this->app->singleton(DiscountService::class, function ($app) {
            return new DiscountService();
        });

        // Register alias
        $this->app->alias(DiscountService::class, 'discount-service');
    }

    /**
     * Bootstrap services.
     *
     * @return void
     */
    public function boot()
    {
        // Publish config
        $this->publishes([
            __DIR__.'/Config/discounts.php' => config_path('discounts.php'),
        ], 'discounts-config');

        // Publish migrations
        $this->publishes([
            __DIR__.'/Database/Migrations/' => database_path('migrations'),
        ], 'discounts-migrations');

        // Load migrations if running in console
        if ($this->app->runningInConsole()) {
            $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        }
    }
}

