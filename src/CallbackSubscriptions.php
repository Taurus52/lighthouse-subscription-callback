<?php

declare(strict_types=1);

namespace Taurus52\LighthouseSubscriptionCallback;

use Nuwave\Lighthouse\Subscriptions\Contracts\StoresSubscriptions;
use Throwable;

/**
 * Снимает callback-сессию и, когда это ещё возможно, подписчика Lighthouse.
 */
final class CallbackSubscriptions
{
    public function __construct(
        private readonly CallbackSessionStore $sessions,
        private readonly CallbackClient $client,
        private readonly StoresSubscriptions $subscriptions,
    ) {}

    public function forget(string $channel): void
    {
        $this->sessions->forget($channel);
        $this->subscriptions->deleteSubscriber($channel);
    }

    /**
     * @param  list<array<string, mixed>>|null  $errors
     */
    public function complete(string $channel, ?array $errors = null): void
    {
        $session = $this->sessions->pull($channel);
        if ($session !== null) {
            try {
                $this->client->complete($session, $errors);
            } catch (Throwable) {
                // complete только если роутер ещё доступен
            }
        }

        $this->subscriptions->deleteSubscriber($channel);
    }
}
