<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Http\Middleware;

use LiturgicalCalendar\Api\Http\Exception\ForbiddenException;
use LiturgicalCalendar\Api\Http\Middleware\CachedBlockedWebsiteMiddleware;
use LiturgicalCalendar\Api\Services\ClientKeys\BlockedHostCache;
use LiturgicalCalendar\Tests\Support\InMemoryKeyValueStore;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

#[CoversClass(CachedBlockedWebsiteMiddleware::class)]
#[CoversClass(BlockedHostCache::class)]
final class CachedBlockedWebsiteMiddlewareTest extends TestCase
{
    private function handler(): RequestHandlerInterface
    {
        return new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response(200);
            }
        };
    }

    private function store(): InMemoryKeyValueStore
    {
        $store = new InMemoryKeyValueStore();
        $store->hMSet(BlockedHostCache::KEY, ['__loaded' => '1', 'bad.example.org' => 'abuse']);

        return $store;
    }

    private function from(string $origin): ServerRequest
    {
        return ( new ServerRequest('GET', 'http://localhost/calendar') )->withHeader('Origin', $origin);
    }

    public function testABlockedWebsiteIsRefusedDuringAnOutage(): void
    {
        $this->expectException(ForbiddenException::class);
        $this->expectExceptionMessage('This website (bad.example.org) is blocked from the Liturgical Calendar API: abuse');

        ( new CachedBlockedWebsiteMiddleware($this->store(), null) )->process($this->from('https://bad.example.org'), $this->handler());
    }

    public function testAnUnblockedWebsiteAndAKeylessRequestAreServed(): void
    {
        $middleware = new CachedBlockedWebsiteMiddleware($this->store(), null);

        self::assertSame(200, $middleware->process($this->from('https://good.example.org'), $this->handler())->getStatusCode());
        self::assertSame(200, $middleware->process(new ServerRequest('GET', 'http://localhost/calendar'), $this->handler())->getStatusCode());
    }

    public function testAColdCacheNoStoreAndARedisErrorFailOpen(): void
    {
        $failing = $this->store();
        $failing->failAll(true);

        foreach ([new InMemoryKeyValueStore(), null, $failing] as $store) {
            $response = ( new CachedBlockedWebsiteMiddleware($store, null) )->process($this->from('https://bad.example.org'), $this->handler());
            self::assertSame(200, $response->getStatusCode());
        }
    }

    public function testPreflightsAreNeverBlocked(): void
    {
        $request = ( new ServerRequest('OPTIONS', 'http://localhost/calendar') )->withHeader('Origin', 'https://bad.example.org');

        self::assertSame(200, ( new CachedBlockedWebsiteMiddleware($this->store(), null) )->process($request, $this->handler())->getStatusCode());
    }
}
