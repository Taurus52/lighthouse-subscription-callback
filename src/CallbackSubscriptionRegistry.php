<?php

declare(strict_types=1);

namespace Taurus52\LighthouseSubscriptionCallback;

use Illuminate\Http\Request;
use Nuwave\Lighthouse\Subscriptions\Subscriber;
use Nuwave\Lighthouse\Subscriptions\SubscriptionRegistry;
use Throwable;

/**
 * Handshake HTTP Callback выполняется в subscriber() — это ещё исполнение
 * запроса, до того как Lighthouse отдаст ответ роутеру.
 */
final class CallbackSubscriptionRegistry extends SubscriptionRegistry
{
    public const ACCEPT = 'application/json;callbackSpec=1.0';

    public function subscriber(Subscriber $subscriber, string $topic): self
    {
        $request = request();
        if (! $request instanceof Request || ! $this->acceptsCallbackSpec($request)) {
            return parent::subscriber($subscriber, $topic);
        }

        $extension = $request->input('extensions.subscription');
        if (! is_array($extension)) {
            return parent::subscriber($subscriber, $topic);
        }

        $session = $this->sessionFrom($subscriber->channel, $extension);
        if ($session === null) {
            $this->reject($request);
        }

        $this->assertChecked($request, $session);

        $registered = parent::subscriber($subscriber, $topic);
        app(CallbackSessionStore::class)->put($session);

        return $registered;
    }

    /**
     * AcceptJson в Lighthouse затирает заголовок Accept до application/json.
     * Исходное значение остаётся в серверном HTTP_ACCEPT.
     */
    private function acceptsCallbackSpec(Request $request): bool
    {
        $candidates = [
            $request->server('HTTP_ACCEPT'),
            $request->headers->get('Accept'),
        ];

        foreach ($candidates as $value) {
            if (! is_string($value)) {
                continue;
            }

            if (str_contains(str_replace(' ', '', $value), self::ACCEPT)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<mixed, mixed>  $extension
     */
    private function sessionFrom(string $channel, array $extension): ?CallbackSession
    {
        $url = $extension['callbackUrl'] ?? null;
        $id = $extension['subscriptionId'] ?? null;
        $verifier = $extension['verifier'] ?? null;

        if (! is_string($url) || $url === '' || ! is_string($id) || $id === '' || ! is_string($verifier)) {
            return null;
        }

        return new CallbackSession(
            $channel,
            $url,
            $id,
            $verifier,
            $this->interval($extension['heartbeatIntervalMs'] ?? 0),
            CallbackSession::nowMs(),
        );
    }

    private function interval(mixed $value): int
    {
        if (is_string($value) && is_numeric($value)) {
            $value = (int) $value;
        }

        if (! is_int($value) || $value < 0) {
            return 0;
        }

        return $value;
    }

    private function assertChecked(Request $request, CallbackSession $session): void
    {
        try {
            $response = app(CallbackClient::class)->check($session);
        } catch (Throwable) {
            $this->reject($request);
        }

        if ($response->status() !== 204) {
            $this->reject($request);
        }
    }

    private function reject(Request $request): never
    {
        $request->attributes->set('lighthouse.callback.rejected', true);

        throw new CallbackRejectedException('Callback subscription was rejected.');
    }
}
