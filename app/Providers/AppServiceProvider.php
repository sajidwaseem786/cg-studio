<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Admin Panel: platform settings, model availability and versioned prices for this request.
        \App\Support\Admin\Platform::flush();
        \App\Support\Admin\PriceBook::boot();
        // Long-running queue workers pick up admin changes (emergency stop, prices, disabled models) before each job.
        \Illuminate\Support\Facades\Queue::before(function () {
            \App\Support\Admin\Platform::flush();
            \App\Support\Admin\PriceBook::apply();
        });
        // Livewire updates of admin pages re-run the admin boundary (role, suspension, confirmation window).
        \Livewire\Livewire::addPersistentMiddleware([\App\Http\Middleware\EnsureAdmin::class]);
    }
}
