<?php

declare(strict_types=1);

namespace Taurus52\LighthouseSubscriptionCallback\Console;

use Illuminate\Console\Command;
use Taurus52\LighthouseSubscriptionCallback\CallbackClient;
use Taurus52\LighthouseSubscriptionCallback\CallbackSession;
use Taurus52\LighthouseSubscriptionCallback\CallbackSessionStore;
use Taurus52\LighthouseSubscriptionCallback\CallbackSubscriptions;
use Throwable;

final class HeartbeatCommand extends Command
{
    protected $signature = 'lighthouse-callback:heartbeat';

    protected $description = 'Шлёт check активным HTTP Callback подпискам';

    public function handle(
        CallbackSessionStore $sessions,
        CallbackClient $client,
        CallbackSubscriptions $subscriptions,
    ): int {
        $now = CallbackSession::nowMs();
        $checked = 0;
        $forgot = 0;

        foreach ($sessions->all() as $session) {
            if (! $session->due($now)) {
                continue;
            }

            try {
                $response = $client->check($session);
            } catch (Throwable $exception) {
                $this->warn($exception->getMessage());

                continue;
            }

            $checked++;

            if ($response->status() === 404) {
                $subscriptions->forget($session->channel);
                $forgot++;

                continue;
            }

            if ($response->status() !== 204) {
                $subscriptions->complete($session->channel);
                $forgot++;

                continue;
            }

            $session->lastHeartbeatAt = $now;
            $sessions->put($session);
        }

        $this->info("checked {$checked}, forgot {$forgot}");

        return self::SUCCESS;
    }
}
