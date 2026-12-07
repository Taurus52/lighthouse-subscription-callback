<?php

declare(strict_types=1);

namespace Taurus52\LighthouseSubscriptionCallback;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Config\Repository as ConfigRepository;

final class CallbackSessionStore
{
    private const INDEX = 'lighthouse-callback:channels';

    private const PREFIX = 'lighthouse-callback:session:';

    public function __construct(
        private readonly CacheFactory $cache,
        private readonly ConfigRepository $config,
    ) {}

    public function put(CallbackSession $session): void
    {
        $store = $this->store();
        $this->write($store, self::PREFIX.$session->channel, $session);

        $channels = $this->channels();
        if (! in_array($session->channel, $channels, true)) {
            $channels[] = $session->channel;
            $this->write($store, self::INDEX, $channels);
        }
    }

    public function get(string $channel): ?CallbackSession
    {
        $session = $this->store()->get(self::PREFIX.$channel);

        return $session instanceof CallbackSession ? $session : null;
    }

    public function pull(string $channel): ?CallbackSession
    {
        $session = $this->get($channel);
        $this->forget($channel);

        return $session;
    }

    public function forget(string $channel): void
    {
        $store = $this->store();
        $store->forget(self::PREFIX.$channel);

        $channels = array_values(array_filter(
            $this->channels(),
            static fn (string $known): bool => $known !== $channel,
        ));

        if ($channels === []) {
            $store->forget(self::INDEX);

            return;
        }

        $this->write($store, self::INDEX, $channels);
    }

    /**
     * @return list<CallbackSession>
     */
    public function all(): array
    {
        $sessions = [];

        foreach ($this->channels() as $channel) {
            $session = $this->get($channel);
            if ($session !== null) {
                $sessions[] = $session;
            }
        }

        return $sessions;
    }

    /**
     * ponytail: индекс каналов — один cache-ключ, параллельные heartbeat могут потерять запись; апгрейд — lock или Redis set.
     *
     * @return list<string>
     */
    private function channels(): array
    {
        $channels = $this->store()->get(self::INDEX, []);

        if (! is_array($channels)) {
            return [];
        }

        $names = [];
        foreach ($channels as $channel) {
            if (is_string($channel)) {
                $names[] = $channel;
            }
        }

        return $names;
    }

    private function store(): Repository
    {
        $name = $this->config->get('lighthouse.subscriptions.storage') ?? 'file';
        if (! is_string($name) || $name === '') {
            $name = 'file';
        }

        return $this->cache->store($name);
    }

    private function write(Repository $store, string $key, mixed $value): void
    {
        $ttl = $this->config->get('lighthouse.subscriptions.storage_ttl');
        if (is_string($ttl) && is_numeric($ttl)) {
            $ttl = (int) $ttl;
        }

        if (is_int($ttl) && $ttl > 0) {
            $store->put($key, $value, $ttl);

            return;
        }

        $store->forever($key, $value);
    }
}
