<?php

namespace App\Providers;

use App\Payments\Contracts\PaymentProvider;
use App\Payments\Providers\StripePaymentProvider;
use App\Payments\PaymentProviderManager;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(PaymentProviderManager::class);
        $this->app->bind(PaymentProvider::class, fn ($app) =>
            $app->make(PaymentProviderManager::class)->driver(config('payments.default_provider'))
        );
        $this->app->bind('payment.provider.stripe', StripePaymentProvider::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
