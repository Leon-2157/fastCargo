<?php

namespace App\Providers;

use App\Modules\Customer\Livewire\BookingWizard;
use App\Modules\Shared\Livewire\AiChatWidget;
use App\Modules\Shared\Middleware\ResolveBroadcastGuard;
use App\Modules\Shared\Services\ActiveServiceCountryService;
use App\Modules\Shared\Services\MailSettingsService;
use App\Modules\Shared\Services\PilotAudience;
use App\Modules\Shared\Services\WebsocketHttpBroadcaster;
use Illuminate\Foundation\Auth\User;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Pusher\Pusher;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Bind Spatie Permission to the custom FastCargo User model instead of Laravel default.
        $this->app->bind(
            User::class,
            \App\Modules\Shared\Models\User::class
        );
    }

    public function boot(): void
    {
        ActiveServiceCountryService::observeChanges();

        // Apply dynamic SMTP/Mail settings from database.
        MailSettingsService::apply();
        Event::listen(MessageSending::class, static function ($event): void {
            if (! config('pilot.enabled')) {
                return;
            }
            foreach (array_merge($event->message->getTo(), $event->message->getCc(), $event->message->getBcc()) as $recipient) {
                if (! PilotAudience::allowsEmail($recipient->getAddress())) {
                    throw new \RuntimeException('Email recipient is outside the pilot audience.');
                }
            }
        });

        // Provide native HTTP WebSocket broadcast driver when pusher/pusher-php-server is absent.
        if (! class_exists(Pusher::class)) {
            Broadcast::extend('pusher', function ($app, array $config) {
                return new WebsocketHttpBroadcaster($config);
            });
        }

        // Ensure all third-party auth consumers resolve the modular User model.
        config(['auth.providers.users.model' => \App\Modules\Shared\Models\User::class]);

        Livewire::component('booking-wizard', BookingWizard::class);
        Livewire::component('ai-chat-widget', AiChatWidget::class);

        Broadcast::routes(['middleware' => ['web', ResolveBroadcastGuard::class]]);
        require base_path('routes/channels.php');

        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        if (! $this->app->runningInConsole() && $this->app->environment('local')) {
            $request = $this->app['request'];
            $portalUrl = match ($request->getHost()) {
                config('app.domains.admin') => config('app.portal_urls.admin'),
                config('app.domains.operator') => config('app.portal_urls.operator'),
                config('app.domains.customer') => config('app.portal_urls.customer'),
                config('app.domains.landing') => config('app.portal_urls.landing'),
                default => null,
            };

            if ($portalUrl && $request->getPort() === 80 && ($port = parse_url($portalUrl, PHP_URL_PORT))) {
                $hostWithPort = $request->getHost().':'.$port;
                $request->headers->set('HOST', $hostWithPort);
                $request->server->set('HTTP_HOST', $hostWithPort);
                URL::forceRootUrl($portalUrl);
            }
        }
    }
}
