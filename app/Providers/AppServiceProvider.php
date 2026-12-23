<?php

namespace App\Providers;

use App\Contracts\SmsSender;
use App\Listeners\WriteInboxNotification;
use App\Sms\EvolutionWhatsAppSender;
use App\Sms\LogSmsSender;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(SmsSender::class, function (): SmsSender {
            $driver = (string) config('sms.driver', 'log');

            if ($driver === 'log') {
                return new LogSmsSender;
            }

            if ($driver === 'evolution') {
                return new EvolutionWhatsAppSender;
            }

            throw new RuntimeException("SMS driver [{$driver}] is not supported.");
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (config('app.env') === 'production') {
            URL::forceScheme('https');
        }

        Event::subscribe(WriteInboxNotification::class);
    }
}
