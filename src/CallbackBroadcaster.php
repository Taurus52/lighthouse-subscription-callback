<?php

declare(strict_types=1);

namespace Taurus52\LighthouseSubscriptionCallback;

use Illuminate\Http\Request;
use Nuwave\Lighthouse\Subscriptions\BroadcastDriverManager;
use Nuwave\Lighthouse\Subscriptions\Contracts\Broadcaster;
use Nuwave\Lighthouse\Subscriptions\Subscriber;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

final class CallbackBroadcaster implements Broadcaster
{
    public function __construct(
        private readonly CallbackClient $client,
        private readonly CallbackSessionStore $sessions,
        private readonly CallbackSubscriptions $subscriptions,
        private readonly BroadcastDriverManager $manager,
        private readonly string $via,
    ) {}

    public function authorized(Request $request): Response
    {
        return $this->via()->authorized($request);
    }

    public function unauthorized(Request $request): Response
    {
        return $this->via()->unauthorized($request);
    }

    public function hook(Request $request): Response
    {
        return $this->via()->hook($request);
    }

    public function broadcast(Subscriber $subscriber, mixed $data): void
    {
        $session = $this->sessions->get($subscriber->channel);
        if ($session === null) {
            $this->via()->broadcast($subscriber, $data);

            return;
        }

        $payload = is_array($data) ? $data : ['data' => $data];
        $response = $this->client->next($session, $payload);

        if ($response->status() === 404) {
            $this->subscriptions->forget($subscriber->channel);
        }
    }

    private function via(): Broadcaster
    {
        if ($this->via === 'callback') {
            throw new RuntimeException('Broadcaster [callback] cannot delegate to itself.');
        }

        $driver = $this->manager->driver($this->via);
        if (! $driver instanceof Broadcaster) {
            throw new RuntimeException("Broadcaster [{$this->via}] is not a Lighthouse broadcaster.");
        }

        return $driver;
    }
}
