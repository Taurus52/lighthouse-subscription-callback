<?php

declare(strict_types=1);

namespace Taurus52\LighthouseSubscriptionCallback\Tests;

use Nuwave\Lighthouse\LighthouseServiceProvider;
use Nuwave\Lighthouse\Subscriptions\SubscriptionServiceProvider;
use Nuwave\Lighthouse\Testing\MakesGraphQLRequests;
use Orchestra\Testbench\TestCase as Orchestra;
use Taurus52\LighthouseSubscriptionCallback\LighthouseCallbackServiceProvider;

abstract class TestCase extends Orchestra
{
    use MakesGraphQLRequests;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'lighthouse.schema_path' => __DIR__.'/schema.graphql',
            'lighthouse.schema_cache.enable' => false,
            'lighthouse.query_cache.enable' => false,
            'lighthouse.subscriptions.storage' => 'array',
            'lighthouse.subscriptions.storage_ttl' => null,
            'lighthouse.subscriptions.broadcaster' => 'callback',
            'lighthouse.subscriptions.broadcasters.callback.driver' => 'callback',
            'lighthouse.subscriptions.broadcasters.callback.via' => 'log',
            'lighthouse.subscriptions.queue_broadcasts' => false,
            'lighthouse.namespaces.subscriptions' => 'Taurus52\\LighthouseSubscriptionCallback\\Tests\\Subscriptions',
        ]);
    }

    protected function getPackageProviders($app): array
    {
        return [
            LighthouseServiceProvider::class,
            SubscriptionServiceProvider::class,
            LighthouseCallbackServiceProvider::class,
        ];
    }
}
