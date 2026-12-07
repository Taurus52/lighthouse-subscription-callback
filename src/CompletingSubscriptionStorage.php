<?php

declare(strict_types=1);

namespace Taurus52\LighthouseSubscriptionCallback;

use Illuminate\Support\Collection;
use Nuwave\Lighthouse\Subscriptions\Contracts\StoresSubscriptions;
use Nuwave\Lighthouse\Subscriptions\Subscriber;
use Throwable;

/**
 * Шлёт complete, когда Lighthouse сам снимает подписчика (например channel_vacated).
 */
final class CompletingSubscriptionStorage implements StoresSubscriptions
{
    public function __construct(
        private readonly StoresSubscriptions $inner,
        private readonly CallbackClient $client,
        private readonly CallbackSessionStore $sessions,
    ) {}

    public function subscriberByChannel(string $channel): ?Subscriber
    {
        return $this->inner->subscriberByChannel($channel);
    }

    public function subscribersByTopic(string $topic): Collection
    {
        return $this->inner->subscribersByTopic($topic);
    }

    public function storeSubscriber(Subscriber $subscriber, string $topic): void
    {
        $this->inner->storeSubscriber($subscriber, $topic);
    }

    public function deleteSubscriber(string $channel): ?Subscriber
    {
        $session = $this->sessions->pull($channel);
        $subscriber = $this->inner->deleteSubscriber($channel);

        if ($session !== null) {
            try {
                $this->client->complete($session);
            } catch (Throwable) {
                // подписчик уже снят; complete — по возможности
            }
        }

        return $subscriber;
    }
}
