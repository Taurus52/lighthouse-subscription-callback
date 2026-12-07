<?php

declare(strict_types=1);

namespace Taurus52\LighthouseSubscriptionCallback;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

final class CallbackClient
{
    public const PROTOCOL_HEADER = 'subscription-protocol';

    public const PROTOCOL_VERSION = 'callback/1.0';

    public function check(CallbackSession $session): Response
    {
        return $this->send($session, 'check');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function next(CallbackSession $session, array $payload): Response
    {
        return $this->send($session, 'next', [
            'payload' => $payload,
        ]);
    }

    /**
     * @param  list<array<string, mixed>>|null  $errors
     */
    public function complete(CallbackSession $session, ?array $errors = null): Response
    {
        $extra = $errors === null ? [] : ['errors' => $errors];

        return $this->send($session, 'complete', $extra);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function send(CallbackSession $session, string $action, array $extra = []): Response
    {
        return Http::withHeaders([
            self::PROTOCOL_HEADER => self::PROTOCOL_VERSION,
        ])->timeout(5)->asJson()->post($session->callbackUrl, [
            'kind' => 'subscription',
            'action' => $action,
            'id' => $session->subscriptionId,
            'verifier' => $session->verifier,
            ...$extra,
        ]);
    }
}
