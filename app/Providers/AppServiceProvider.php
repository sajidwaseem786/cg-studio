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
        // V1.41.2 AM-040: simulated sessions unless the owner switched live sessions on (CG_H3_LIVE).
        $this->app->bind(\App\Services\Realtime\RealtimeDriver::class, fn () => config('v1412.h3.live')
            ? new \App\Services\Realtime\LiveRealtimeDriver
            : new \App\Services\Realtime\MockRealtimeDriver);
        // V1.43 writing assistant: simulation unless live mode AND a server-side key are configured.
        $this->app->bind(\App\Services\Writing\Drivers\TextDriver::class, fn () => \App\Services\Writing\Drivers\OpenAiTextDriver::available()
            ? new \App\Services\Writing\Drivers\OpenAiTextDriver
            : new \App\Services\Writing\Drivers\MockTextDriver);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // V1.41.2 AM-024: Smart Slider definitions edited in the Admin Panel override the configured defaults.
        $sliders = \App\Support\Admin\Platform::get('smart_sliders');
        if (is_array($sliders) && $sliders) {
            config(['v1412.smart_sliders' => $sliders]);
        }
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
