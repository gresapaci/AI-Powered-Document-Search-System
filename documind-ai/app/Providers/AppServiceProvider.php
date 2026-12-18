<?php

namespace App\Providers;

use App\Mail\BrevoTransport;
use App\Models\Document;
use App\Observers\AdvancedDocumentObserver;
use App\Support\ChatModelChoice;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(ChatModelChoice::class,
            fn () => new ChatModelChoice);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Document::observe(AdvancedDocumentObserver::class);

        // Feedback form: a few per minute and a hard hourly cap per client.
        RateLimiter::for('feedback', fn (Request $request) => [
            Limit::perMinute(3)->by('fb-m:'.$request->ip()),
            Limit::perHour(10)->by('fb-h:'.$request->ip()),
        ]);

        // Brevo over HTTPS: SMTP ports are blocked on Render Free.
        Mail::extend('brevo', fn (array $config) => new BrevoTransport(
            $config['key'] ?? null,
            $config['endpoint'] ?? 'https://api.brevo.com/v3/smtp/email',
            (int) ($config['timeout'] ?? 10)
        ));
    }
}
