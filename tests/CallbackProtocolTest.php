<?php

declare(strict_types=1);

namespace Taurus52\LighthouseSubscriptionCallback\Tests;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Testing\TestResponse;
use Nuwave\Lighthouse\Subscriptions\BroadcastDriverManager;
use Nuwave\Lighthouse\Subscriptions\Broadcasters\LogBroadcaster;
use Nuwave\Lighthouse\Subscriptions\Contracts\BroadcastsSubscriptions;
use Nuwave\Lighthouse\Subscriptions\Contracts\StoresSubscriptions;
use Nuwave\Lighthouse\Subscriptions\Subscriber;
use Nuwave\Lighthouse\Subscriptions\SubscriptionRegistry;
use ReflectionClass;
use Taurus52\LighthouseSubscriptionCallback\CallbackClient;
use Taurus52\LighthouseSubscriptionCallback\CallbackSession;
use Taurus52\LighthouseSubscriptionCallback\CallbackSessionStore;

final class CallbackProtocolTest extends TestCase
{
    private const ACCEPT = 'application/json;callbackSpec=1.0';

    private const CALLBACK = 'https://router.test/callback/abc';

    protected function setUp(): void
    {
        parent::setUp();

        $this->http()->preventStrayRequests();
    }

    public function test_check_then_broadcast_sends_next(): void
    {
        $this->fakeCallback();

        $response = $this->subscribe();

        $response->assertOk();
        $response->assertJsonPath('data.pinged', null);
        self::assertNull($response->json('errors'));

        $channel = $response->json('extensions.lighthouse_subscriptions.channel');
        self::assertIsString($channel);

        $this->broadcast('hello');

        $recorded = $this->http()->recorded();
        self::assertCount(2, $recorded);
        self::assertSame('check', $recorded[0][0]['action']);
        self::assertSame('abc', $recorded[0][0]['id']);
        self::assertSame('secret', $recorded[0][0]['verifier']);
        self::assertTrue($recorded[0][0]->hasHeader(CallbackClient::PROTOCOL_HEADER, CallbackClient::PROTOCOL_VERSION));
        self::assertSame('next', $recorded[1][0]['action']);
        self::assertSame('hello', $recorded[1][0]['payload']['data']['pinged']);
        self::assertTrue($recorded[1][0]->hasHeader(CallbackClient::PROTOCOL_HEADER, CallbackClient::PROTOCOL_VERSION));

        $this->artisan('lighthouse-callback:heartbeat')->assertOk();
        self::assertCount(2, $this->http()->recorded());
        self::assertInstanceOf(CallbackSession::class, $this->app->make(CallbackSessionStore::class)->get($channel));
    }

    public function test_rejected_check_does_not_register_subscription(): void
    {
        $this->fakeCallback(400);

        $response = $this->subscribe();

        $response->assertStatus(400);
        self::assertSame([], $this->app->make(CallbackSessionStore::class)->all());
        self::assertCount(0, $this->app->make(StoresSubscriptions::class)->subscribersByTopic('PINGED'));
        self::assertCount(1, $this->http()->recorded());
    }

    public function test_without_callback_header_delegates_to_via(): void
    {
        $response = $this->postGraphQL([
            'query' => 'subscription { pinged }',
        ]);

        $response->assertOk();
        $channel = $response->json('extensions.lighthouse_subscriptions.channel');
        self::assertIsString($channel);

        $this->broadcast('hello');

        $log = $this->app->make(BroadcastDriverManager::class)->driver('log');
        self::assertInstanceOf(LogBroadcaster::class, $log);
        self::assertSame('hello', $log->broadcasts($channel)['data']['pinged']);
        self::assertSame([], $this->app->make(CallbackSessionStore::class)->all());
    }

    public function test_next_404_forgets_session(): void
    {
        $this->fakeSequence(204, 404);

        $response = $this->subscribe();
        $channel = $response->json('extensions.lighthouse_subscriptions.channel');
        self::assertIsString($channel);

        $this->broadcast('hello');

        self::assertNull($this->app->make(CallbackSessionStore::class)->get($channel));
        self::assertCount(0, $this->app->make(StoresSubscriptions::class)->subscribersByTopic('PINGED'));

        $this->broadcast('again');

        $log = $this->app->make(BroadcastDriverManager::class)->driver('log');
        self::assertInstanceOf(LogBroadcaster::class, $log);
        self::assertNull($log->broadcasts($channel));
    }

    public function test_delete_subscriber_sends_complete(): void
    {
        $this->fakeSequence(204, 204);

        $response = $this->subscribe();
        $channel = $response->json('extensions.lighthouse_subscriptions.channel');
        self::assertIsString($channel);

        $this->app->make(StoresSubscriptions::class)->deleteSubscriber($channel);

        $recorded = $this->http()->recorded();
        self::assertSame('complete', $recorded[1][0]['action']);
        self::assertSame('abc', $recorded[1][0]['id']);
        self::assertArrayNotHasKey('errors', $recorded[1][0]->data());
        self::assertNull($this->app->make(CallbackSessionStore::class)->get($channel));
    }

    public function test_heartbeat_sends_check_and_forgets_on_404(): void
    {
        $store = $this->app->make(CallbackSessionStore::class);
        $store->put($this->callbackSession(0));

        $this->fakeCallback(404);
        $this->artisan('lighthouse-callback:heartbeat')
            ->expectsOutputToContain('checked 1, forgot 1')
            ->assertOk();

        self::assertSame([], $store->all());
        $recorded = $this->http()->recorded();
        self::assertSame('check', $recorded[0][0]['action']);
        self::assertTrue($recorded[0][0]->hasHeader(CallbackClient::PROTOCOL_HEADER, CallbackClient::PROTOCOL_VERSION));
    }

    public function test_heartbeat_completes_when_check_is_not_204(): void
    {
        $store = $this->app->make(CallbackSessionStore::class);
        $store->put($this->callbackSession(0));

        $this->fakeSequence(500, 204);
        $this->artisan('lighthouse-callback:heartbeat')->assertOk();

        $recorded = $this->http()->recorded();
        self::assertSame('check', $recorded[0][0]['action']);
        self::assertSame('complete', $recorded[1][0]['action']);
        self::assertSame([], $store->all());
    }

    public function test_heartbeat_keeps_session_when_callback_is_unreachable(): void
    {
        $store = $this->app->make(CallbackSessionStore::class);
        $store->put($this->callbackSession(0));

        $this->http()->fake(function (mixed ...$arguments): void {
            throw new ConnectionException('down');
        });

        $this->artisan('lighthouse-callback:heartbeat')
            ->expectsOutputToContain('down')
            ->assertOk();

        self::assertInstanceOf(CallbackSession::class, $store->get('private-lighthouse-test'));
    }

    public function test_callback_broadcaster_delegates_auth_hooks(): void
    {
        $broadcaster = $this->app->make(BroadcastDriverManager::class)->driver('callback');
        $request = HttpRequest::create('/graphql/subscriptions/auth', 'POST');

        self::assertSame(200, $broadcaster->authorized($request)->getStatusCode());
        self::assertSame(403, $broadcaster->unauthorized($request)->getStatusCode());
        self::assertSame(200, $broadcaster->hook($request)->getStatusCode());
    }

    public function test_non_array_broadcast_is_wrapped_as_graphql_data(): void
    {
        $this->fakeCallback(204);

        $subscriber = (new ReflectionClass(Subscriber::class))->newInstanceWithoutConstructor();
        $subscriber->channel = 'private-lighthouse-test';

        $this->app->make(CallbackSessionStore::class)->put($this->callbackSession(CallbackSession::nowMs()));
        $this->app->make(BroadcastDriverManager::class)->driver('callback')->broadcast($subscriber, 'bare');

        $recorded = $this->http()->recorded();
        self::assertSame('next', $recorded[0][0]['action']);
        self::assertSame('bare', $recorded[0][0]['payload']['data']);
    }

    public function test_session_store_honours_storage_ttl(): void
    {
        config(['lighthouse.subscriptions.storage_ttl' => '60']);

        $store = $this->app->make(CallbackSessionStore::class);
        $store->put($this->callbackSession(CallbackSession::nowMs()));

        self::assertSame('abc', $store->get('private-lighthouse-test')?->subscriptionId);
    }

    public function test_malformed_callback_extension_is_rejected(): void
    {
        $response = $this->postGraphQL([
            'query' => 'subscription { pinged }',
            'extensions' => [
                'subscription' => [
                    'callbackUrl' => self::CALLBACK,
                ],
            ],
        ], [
            'Accept' => self::ACCEPT,
        ]);

        $response->assertStatus(400);
        self::assertSame([], $this->app->make(CallbackSessionStore::class)->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function extension(): array
    {
        return [
            'callbackUrl' => self::CALLBACK,
            'subscriptionId' => 'abc',
            'verifier' => 'secret',
            'heartbeatIntervalMs' => '5000',
        ];
    }

    private function subscribe(): TestResponse
    {
        return $this->postGraphQL([
            'query' => 'subscription { pinged }',
            'extensions' => [
                'subscription' => $this->extension(),
            ],
        ], [
            'Accept' => self::ACCEPT,
        ]);
    }

    private function broadcast(string $root): void
    {
        $registry = $this->app->make(SubscriptionRegistry::class);

        $this->app->make(BroadcastsSubscriptions::class)->broadcast(
            $registry->subscription('pinged'),
            'pinged',
            $root,
        );
    }

    private function http(): Factory
    {
        return $this->app->make(Factory::class);
    }

    private function fakeCallback(int $status = 204): void
    {
        $this->http()->fake([
            'https://router.test/*' => Factory::response('', $status),
        ]);
    }

    private function fakeSequence(int ...$statuses): void
    {
        $remaining = $statuses;

        $this->http()->fake(function (mixed ...$arguments) use (&$remaining) {
            $status = array_shift($remaining);

            return Factory::response('', is_int($status) ? $status : 500);
        });
    }

    private function callbackSession(int $lastHeartbeatAt): CallbackSession
    {
        return new CallbackSession(
            'private-lighthouse-test',
            self::CALLBACK,
            'abc',
            'secret',
            1000,
            $lastHeartbeatAt,
        );
    }
}
