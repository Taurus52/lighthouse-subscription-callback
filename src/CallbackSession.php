<?php

declare(strict_types=1);

namespace Taurus52\LighthouseSubscriptionCallback;

final class CallbackSession
{
    public function __construct(
        public readonly string $channel,
        public readonly string $callbackUrl,
        public readonly string $subscriptionId,
        public readonly string $verifier,
        public readonly int $heartbeatIntervalMs,
        public int $lastHeartbeatAt,
    ) {}

    public function due(int $nowMs): bool
    {
        return $this->heartbeatIntervalMs > 0
            && ($nowMs - $this->lastHeartbeatAt) >= $this->heartbeatIntervalMs;
    }

    public static function nowMs(): int
    {
        return (int) floor(microtime(true) * 1000);
    }
}
