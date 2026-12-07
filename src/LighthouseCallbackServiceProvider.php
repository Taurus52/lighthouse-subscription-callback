<?php

declare(strict_types=1);

namespace Taurus52\LighthouseSubscriptionCallback;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\ServiceProvider;
use Nuwave\Lighthouse\Subscriptions\BroadcastDriverManager;
use Nuwave\Lighthouse\Subscriptions\Contracts\StoresSubscriptions;
use Nuwave\Lighthouse\Subscriptions\SubscriptionRegistry;
use Taurus52\LighthouseSubscriptionCallback\Console\HeartbeatCommand;

final class LighthouseCallbackServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__).'/config/callback.php', 'lighthouse-subscription-callback');
        $this->registerBroadcasterConfig();

        $this->app->singleton(CallbackClient::class);
        $this->app->singleton(CallbackSessionStore::class);
        $this->app->singleton(CallbackSubscriptions::class);

        $this->app->afterResolving(BroadcastDriverManager::class, function (BroadcastDriverManager $manager, Application $app): void {
            $manager->extend('callback', function (Application $app, array $config) use ($manager): CallbackBroadcaster {
                return new CallbackBroadcaster(
                    $app->make(CallbackClient::class),
                    $app->make(CallbackSessionStore::class),
                    $app->make(CallbackSubscriptions::class),
                    $manager,
                    $this->viaName($config),
                );
            });
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                HeartbeatCommand::class,
            ]);
        }

        $this->app->make('events')->listen(RequestHandled::class, function (RequestHandled $event): void {
            if ($event->request->attributes->get('lighthouse.callback.rejected') === true) {
                $event->response->setStatusCode(400);
            }
        });

        // SubscriptionServiceProvider регистрируется приложением и может
        // загрузиться после этого пакета. Перепривязка — после всех boot.
        $this->app->booted(function (Application $app): void {
            if ($app->bound(SubscriptionRegistry::class)) {
                $app->singleton(SubscriptionRegistry::class, CallbackSubscriptionRegistry::class);
                $app->forgetInstance(SubscriptionRegistry::class);
            }

            if ($app->bound(StoresSubscriptions::class)) {
                $app->extend(StoresSubscriptions::class, function (StoresSubscriptions $inner, Application $app): StoresSubscriptions {
                    if ($inner instanceof CompletingSubscriptionStorage) {
                        return $inner;
                    }

                    return new CompletingSubscriptionStorage(
                        $inner,
                        $app->make(CallbackClient::class),
                        $app->make(CallbackSessionStore::class),
                    );
                });
            }
        });
    }

    private function registerBroadcasterConfig(): void
    {
        /** @var mixed $broadcasters */
        $broadcasters = config('lighthouse.subscriptions.broadcasters');
        if (! is_array($broadcasters)) {
            $broadcasters = [];
        }

        $via = $this->configuredVia($broadcasters);
        $viaConfig = $broadcasters[$via] ?? null;
        $viaRoutes = is_array($viaConfig) ? ($viaConfig['routes'] ?? null) : null;

        $callback = is_array($broadcasters['callback'] ?? null) ? $broadcasters['callback'] : [];
        $callback = array_merge([
            'driver' => 'callback',
            'via' => $via,
        ], $callback);
        $callback['driver'] = 'callback';

        $callbackVia = $callback['via'] ?? null;
        if (! is_string($callbackVia) || $callbackVia === '' || $callbackVia === 'callback') {
            $callback['via'] = $via;
        }

        if (! isset($callback['routes']) && is_string($viaRoutes) && $viaRoutes !== '') {
            $callback['routes'] = $viaRoutes;
        }

        $broadcasters['callback'] = $callback;
        config(['lighthouse.subscriptions.broadcasters' => $broadcasters]);
    }

    /**
     * @param  array<mixed, mixed>  $broadcasters
     */
    private function configuredVia(array $broadcasters): string
    {
        $explicit = config('lighthouse-subscription-callback.via');
        if (is_string($explicit) && $explicit !== '' && $explicit !== 'callback') {
            return $explicit;
        }

        $existingCallback = $broadcasters['callback'] ?? null;
        $existing = is_array($existingCallback) ? ($existingCallback['via'] ?? null) : null;
        if (is_string($existing) && $existing !== '' && $existing !== 'callback') {
            return $existing;
        }

        $current = config('lighthouse.subscriptions.broadcaster');
        if (is_string($current) && $current !== '' && $current !== 'callback' && isset($broadcasters[$current])) {
            return $current;
        }

        return 'pusher';
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function viaName(array $config): string
    {
        $via = $config['via'] ?? null;
        if (! is_string($via) || $via === '' || $via === 'callback') {
            return 'pusher';
        }

        return $via;
    }
}
