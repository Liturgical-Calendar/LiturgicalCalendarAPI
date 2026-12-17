<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Http;

use LiturgicalCalendar\Api\Http\Enum\KeyStatus;
use LiturgicalCalendar\Api\Http\Exception\ForbiddenException;
use LiturgicalCalendar\Api\Http\Exception\TooManyRequestsException;
use LiturgicalCalendar\Api\Http\Middleware\ClientKeyMiddleware;
use LiturgicalCalendar\Api\Repositories\ClientKeyRepository;
use LiturgicalCalendar\Api\Repositories\InstallationRepository;
use LiturgicalCalendar\Api\Services\ClientKeys\BlockedHostCache;
use LiturgicalCalendar\Api\Services\ClientKeys\ClientKeyCounters;
use LiturgicalCalendar\Api\Services\ClientKeys\KeyValueStore;
use LiturgicalCalendar\Api\Services\ClientKeys\LazyKeyValueStore;
use LiturgicalCalendar\Api\Services\ClientKeys\SiteOrigin;
use LiturgicalCalendar\Tests\Support\InMemoryKeyValueStore;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class ClientKeyMiddlewareTest extends TestCase
{
    private const KEY = 'litclient_live_0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef';

    /** @var array<string, mixed>|null */
    private ?array $keyRow;
    /** @var array{id: string, is_blocked: bool, created: bool}|null */
    private ?array $installRow;
    private ?string $blockReason = null;
    private object $counters;

    protected function setUp(): void
    {
        $this->keyRow      = ['id' => 'key-1', 'environment' => 'live', 'component' => 'web', 'component_version' => '1.0', 'registration_cap_per_hour' => null];
        $this->installRow  = ['id' => 'inst-1', 'is_blocked' => false, 'created' => true];
        $this->blockReason = null;
        $this->counters    = new class implements ClientKeyCounters {
            /** @var list<array{string, string}> */
            public array $calls = [];

            public function incrementSite(string $installationId, \DateTimeImmutable $now): ?int
            {
                return null;
            }

            public function addUsage(string $installationId, string $clientKeyId, \DateTimeImmutable $now): void
            {
                $this->calls[] = [$installationId, $clientKeyId];
            }
        };
    }

    private function middleware(
        string $env = 'development',
        ?InstallationRepository $installs = null,
        ?KeyValueStore $store = null
    ): ClientKeyMiddleware {
        $keys = $this->createStub(ClientKeyRepository::class);
        $keys->method('findActive')->willReturn($this->keyRow);
        $installs ??= $this->createStub(InstallationRepository::class);
        $installs->method('findOrRegister')->willReturn($this->installRow);
        $blocked = $this->createStub(BlockedHostCache::class);
        $blocked->method('reasonFor')->willReturnCallback(fn(string $w): ?string => $this->blockReason);

        return new ClientKeyMiddleware($keys, $installs, $blocked, $this->counters, $env, 200, null, $store, SiteOrigin::fromHeader('https://litcal.example.org'));
    }

    private function capture(): RequestHandlerInterface
    {
        return new class implements RequestHandlerInterface {
            public ?ServerRequestInterface $captured = null;

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->captured = $request;

                return new Response(200);
            }
        };
    }

    private function request(string $method = 'GET', ?string $origin = 'https://www.example.org', bool $key = true): ServerRequestInterface
    {
        $r = new ServerRequest($method, 'http://localhost/calendar');
        if ($key) {
            $r = $r->withQueryParams(['client_key' => self::KEY]);
        }
        return $origin !== null ? $r->withHeader('Origin', $origin) : $r;
    }

    public function testNoClientKeyPassesThrough(): void
    {
        $h = $this->capture();
        $this->middleware()->process($this->request('GET', 'https://example.org', false), $h);
        $this->assertNull($h->captured?->getAttribute('client_key'));
        $this->assertSame([], $this->counters->calls);
    }

    public function testValidKeyFromPublicOriginAttachesInstallation(): void
    {
        $h        = $this->capture();
        $installs = $this->createMock(InstallationRepository::class);
        $installs->method('findOrRegister')->willReturn($this->installRow);
        $installs->expects($this->once())->method('touch');
        $this->middleware('development', $installs)->process($this->request(), $h);
        $this->assertSame(['id' => 'key-1', 'component' => 'web', 'component_version' => '1.0'], $h->captured?->getAttribute('client_key'));
        $this->assertSame(['id' => 'inst-1', 'host' => 'example.org', 'origin' => 'https://www.example.org'], $h->captured?->getAttribute('installation'));
        $this->assertSame([['inst-1', 'key-1']], $this->counters->calls);
    }

    public function testUnknownRevokedAndTestKeyInProductionAreInvalid(): void
    {
        $this->keyRow = null;
        $h            = $this->capture();
        $this->middleware()->process($this->request(), $h);
        $this->assertNotNull($h->captured);
        $this->assertNull($h->captured->getAttribute('client_key'));
        $this->assertSame(KeyStatus::INVALID, KeyStatus::of($h->captured));

        $this->keyRow = ['id' => 'key-1', 'environment' => 'test', 'component' => 'web', 'component_version' => '1.0', 'registration_cap_per_hour' => null];
        $h            = $this->capture();
        $this->middleware('production')->process($this->request(), $h);
        $this->assertNull($h->captured?->getAttribute('client_key'));
        $this->assertSame(KeyStatus::INVALID, KeyStatus::of($h->captured));
    }

    public function testLookupFailureIsUnverifiable(): void
    {
        $keys = $this->createStub(ClientKeyRepository::class);
        $keys->method('findActive')->willThrowException(new \PDOException('down'));
        $blocked = $this->createStub(BlockedHostCache::class);
        $mw      = new ClientKeyMiddleware($keys, $this->createStub(InstallationRepository::class), $blocked, $this->counters, 'development');
        $h       = $this->capture();
        $mw->process($this->request(), $h);
        $this->assertNotNull($h->captured);
        $this->assertNull($h->captured->getAttribute('client_key'));
        $this->assertSame(KeyStatus::UNVERIFIABLE, KeyStatus::of($h->captured));
    }

    /**
     * What the key's form already settles is settled without the database: a test key in production, or a malformed
     * key, is invalid even when the lookup would fail, and is never looked up.
     */
    public function testTestKeyInProductionAndMalformedKeyAreInvalidWithoutALookup(): void
    {
        $testKey = 'litclient_test_' . str_repeat('ab', 32);
        $cases   = [
            'test key, production'  => [$testKey, 'production', KeyStatus::INVALID],
            'malformed, production' => ['litclient_live_abc', 'production', KeyStatus::INVALID],
            'malformed, dev'        => ['litclient_live_abc', 'development', KeyStatus::INVALID],
            'live key, production'  => [self::KEY, 'production', KeyStatus::UNVERIFIABLE],
            'test key, dev'         => [$testKey, 'development', KeyStatus::UNVERIFIABLE],
        ];
        foreach ($cases as $label => [$key, $appEnv, $expected]) {
            $keys = $this->createMock(ClientKeyRepository::class);
            $keys->expects($expected === KeyStatus::INVALID ? $this->never() : $this->once())
                ->method('findActive')
                ->willThrowException(new \PDOException('down'));
            $mw = new ClientKeyMiddleware($keys, $this->createStub(InstallationRepository::class), $this->createStub(BlockedHostCache::class), $this->counters, $appEnv);
            $h  = $this->capture();
            $mw->process(( new ServerRequest('GET', 'http://localhost/calendar') )->withQueryParams(['client_key' => $key])->withHeader('Origin', 'https://www.example.org'), $h);
            $this->assertNotNull($h->captured, $label);
            $this->assertSame($expected, KeyStatus::of($h->captured), $label);
        }
    }

    public function testSameOriginRequestWithoutOriginRecordsTheOwnSite(): void
    {
        $h       = $this->capture();
        $request = $this->request('GET', null)->withHeader('Sec-Fetch-Site', 'same-origin')->withHeader('Sec-Fetch-Mode', 'cors');
        $this->middleware()->process($request, $h);
        $this->assertNotNull($h->captured?->getAttribute('client_key'));
        $installation = $h->captured->getAttribute('installation');
        $this->assertIsArray($installation);
        $this->assertSame('litcal.example.org', $installation['host']);
        $this->assertSame(KeyStatus::VALID, KeyStatus::of($h->captured));
    }

    public function testNavigationIsValidWithoutAnInstallation(): void
    {
        $h       = $this->capture();
        $request = $this->request('GET', null)->withHeader('Sec-Fetch-Site', 'cross-site')->withHeader('Sec-Fetch-Mode', 'navigate');
        $this->middleware()->process($request, $h);
        $this->assertNotNull($h->captured?->getAttribute('client_key'));
        $this->assertNull($h->captured->getAttribute('installation'));
        $this->assertSame(KeyStatus::VALID, KeyStatus::of($h->captured));
        $this->assertSame([], $this->counters->calls);
    }

    public function testNonBrowserRequestIsInvalid(): void
    {
        $h = $this->capture();
        $this->middleware()->process($this->request('GET', null), $h);
        $this->assertNotNull($h->captured);
        $this->assertNull($h->captured->getAttribute('client_key'));
        $this->assertSame(KeyStatus::INVALID, KeyStatus::of($h->captured));
    }

    public function testLocalhostGetsClientKeyButNoInstallation(): void
    {
        $h = $this->capture();
        $this->middleware()->process($this->request('GET', 'http://localhost:3000'), $h);
        $this->assertNotNull($h->captured?->getAttribute('client_key'));
        $this->assertNull($h->captured->getAttribute('installation'));
        $this->assertSame([], $this->counters->calls);
    }

    public function testMissingOrNullOriginIsInvalid(): void
    {
        foreach ([null, 'null'] as $origin) {
            $h = $this->capture();
            $this->middleware()->process($this->request('GET', $origin), $h);
            $this->assertNotNull($h->captured);
            $this->assertNull($h->captured->getAttribute('client_key'));
            $this->assertNull($h->captured->getAttribute('installation'));
            $this->assertSame(KeyStatus::INVALID, KeyStatus::of($h->captured));
        }
    }

    public function testRegistrationCapServesUnderTheKey(): void
    {
        $this->installRow = null;
        $h                = $this->capture();
        $this->middleware()->process($this->request(), $h);
        $this->assertNotNull($h->captured);
        $this->assertNull($h->captured->getAttribute('installation'));
        $this->assertNotNull($h->captured->getAttribute('client_key'));
        $this->assertSame(KeyStatus::VALID, KeyStatus::of($h->captured));
        $this->assertSame([], $this->counters->calls);
    }

    public function testBlockedWebsiteGets403WithOrWithoutKey(): void
    {
        $this->blockReason = 'abuse';
        foreach ([true, false] as $withKey) {
            try {
                $this->middleware()->process($this->request('GET', 'https://example.org', $withKey), $this->capture());
                $this->fail('Expected ForbiddenException');
            } catch (ForbiddenException $e) {
                $this->assertStringContainsString('example.org', $e->getMessage());
                $this->assertStringContainsString('abuse', $e->getMessage());
            }
        }
    }

    public function testStaleCacheBlockedInstallationGets403(): void
    {
        $this->installRow = ['id' => 'inst-1', 'is_blocked' => true, 'created' => false];
        $installs         = $this->createStub(InstallationRepository::class);
        $installs->method('findOrRegister')->willReturn($this->installRow);
        $installs->method('blockReason')->willReturn('spam');
        try {
            $this->middleware('development', $installs)->process($this->request(), $this->capture());
            $this->fail('Expected ForbiddenException');
        } catch (ForbiddenException $e) {
            $this->assertStringContainsString('example.org', $e->getMessage());
            $this->assertStringContainsString('spam', $e->getMessage());
        }
        $this->assertSame([], $this->counters->calls);
    }

    public function testDatabaseFailureFailsOpen(): void
    {
        $keys = $this->createStub(ClientKeyRepository::class);
        $keys->method('findActive')->willThrowException(new \PDOException('down'));
        $installs = $this->createStub(InstallationRepository::class);
        $blocked  = $this->createStub(BlockedHostCache::class);
        $blocked->method('reasonFor')->willThrowException(new \PDOException('down'));
        $mw = new ClientKeyMiddleware($keys, $installs, $blocked, $this->counters, 'development');
        foreach ([true, false] as $withKey) {
            $h = $this->capture();
            $mw->process($this->request('GET', 'https://example.org', $withKey), $h);
            $this->assertNotNull($h->captured);
            $this->assertNull($h->captured->getAttribute('client_key'));
            $this->assertNull($h->captured->getAttribute('installation'));
            $this->assertSame($withKey ? KeyStatus::UNVERIFIABLE : KeyStatus::NONE, KeyStatus::of($h->captured));
        }
        $this->assertSame([], $this->counters->calls);
    }

    public function testRegistrationFailureServesUnderTheKey(): void
    {
        $installs = $this->createStub(InstallationRepository::class);
        $installs->method('findOrRegister')->willThrowException(new \PDOException('down'));
        $h = $this->capture();
        $this->middleware('development', $installs)->process($this->request(), $h);
        $this->assertNotNull($h->captured);
        $this->assertNotNull($h->captured->getAttribute('client_key'));
        $this->assertNull($h->captured->getAttribute('installation'));
        $this->assertSame(KeyStatus::VALID, KeyStatus::of($h->captured));
    }

    public function testTouchFailureKeepsAttributes(): void
    {
        $installs = $this->createStub(InstallationRepository::class);
        $installs->method('findOrRegister')->willReturn($this->installRow);
        $installs->method('touch')->willThrowException(new \PDOException('down'));
        $h = $this->capture();
        $this->middleware('development', $installs)->process($this->request(), $h);
        $this->assertNotNull($h->captured?->getAttribute('client_key'));
        $this->assertNotNull($h->captured->getAttribute('installation'));
        $this->assertSame([['inst-1', 'key-1']], $this->counters->calls);
    }

    public function testPreflightFromBlockedWebsitePasses(): void
    {
        $this->blockReason = 'abuse';
        $h                 = $this->capture();
        $this->middleware()->process($this->request('OPTIONS'), $h);
        $this->assertNotNull($h->captured);
        $this->assertSame([], $this->counters->calls);
    }

    public function testSecretKeyWinsOverClientKey(): void
    {
        $h = $this->capture();
        $this->middleware()->process($this->request()->withAttribute('api_key', ['id' => 1]), $h);
        $this->assertNull($h->captured?->getAttribute('client_key'));
        $this->assertSame([], $this->counters->calls);
    }

    public function testSecretKeyStatusIsKept(): void
    {
        $h = $this->capture();
        $this->middleware()->process(
            $this->request()->withAttribute('api_key', ['id' => 1])->withAttribute(KeyStatus::ATTRIBUTE, KeyStatus::VALID),
            $h
        );
        $this->assertNotNull($h->captured);
        $this->assertSame(KeyStatus::VALID, KeyStatus::of($h->captured));

        // A refused secret key leaves no `api_key`; a valid client key is still attached, but the status stays INVALID.
        $h = $this->capture();
        $this->middleware()->process($this->request()->withAttribute(KeyStatus::ATTRIBUTE, KeyStatus::INVALID), $h);
        $this->assertNotNull($h->captured);
        $this->assertNotNull($h->captured->getAttribute('client_key'));
        $this->assertSame(KeyStatus::INVALID, KeyStatus::of($h->captured));
    }

    /**
     * With keys required, a refused secret key means the request will be refused: the client key is not looked up and
     * registers no website, so the refusal uses none of its registration allowance. A subscription, where an invalid key
     * is ignored and the request is served, still has its client key processed.
     */
    public function testWithKeysRequiredARefusedSecretKeyLeavesRegistrationUntouched(): void
    {
        $keys = $this->createMock(ClientKeyRepository::class);
        $keys->expects($this->once())->method('findActive')->willReturn($this->keyRow);
        $installs = $this->createMock(InstallationRepository::class);
        $installs->expects($this->once())->method('findOrRegister')->willReturn($this->installRow);
        $mw = new ClientKeyMiddleware(
            $keys,
            $installs,
            $this->createStub(BlockedHostCache::class),
            $this->counters,
            'development',
            200,
            null,
            null,
            SiteOrigin::fromHeader('https://litcal.example.org'),
            true
        );

        $refused = $this->request()->withAttribute(KeyStatus::ATTRIBUTE, KeyStatus::INVALID);
        $h       = $this->capture();
        $mw->process($refused, $h);
        $this->assertNotNull($h->captured);
        $this->assertNull($h->captured->getAttribute('client_key'));
        $this->assertNull($h->captured->getAttribute('installation'));
        $this->assertSame(KeyStatus::INVALID, KeyStatus::of($h->captured));

        // The one lookup and registration the mocks allow are the subscription's.
        $h = $this->capture();
        $mw->process($refused->withAttribute('subscription', true), $h);
        $this->assertNotNull($h->captured?->getAttribute('client_key'));
    }

    public function testPutIgnoresClientKey(): void
    {
        $h = $this->capture();
        $this->middleware()->process($this->request('PUT'), $h);
        $this->assertNull($h->captured?->getAttribute('client_key'));
        $this->assertSame([], $this->counters->calls);
    }

    public function testUsageCountedOnlyAfterHandlerReturns(): void
    {
        $throwing = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                throw new TooManyRequestsException();
            }
        };
        try {
            $this->middleware()->process($this->request(), $throwing);
            $this->fail('Expected TooManyRequestsException');
        } catch (TooManyRequestsException) {
            $this->assertSame([], $this->counters->calls);
        }
    }

    public function testTouchSkippedWhileTheMinuteMarkerExists(): void
    {
        $installs = $this->createMock(InstallationRepository::class);
        $installs->method('findOrRegister')->willReturn($this->installRow);
        $installs->expects($this->once())->method('touch');
        $middleware = $this->middleware('development', $installs, new InMemoryKeyValueStore());

        $middleware->process($this->request(), $this->capture());
        $middleware->process($this->request(), $this->capture());
        $this->assertSame([['inst-1', 'key-1'], ['inst-1', 'key-1']], $this->counters->calls);
    }

    public function testAKeyChangeIsTouchedEvenWhenTheOldKeyIsSeenAgain(): void
    {
        $touched  = [];
        $installs = $this->createStub(InstallationRepository::class);
        $installs->method('findOrRegister')->willReturn($this->installRow);
        $installs->method('touch')->willReturnCallback(function (string $id, $origin, string $keyId) use (&$touched): void {
            $touched[] = $keyId;
        });
        $store = new InMemoryKeyValueStore();

        foreach (['key-A', 'key-B', 'key-A', 'key-A'] as $keyId) {
            $this->keyRow['id'] = $keyId;
            $this->middleware('development', $installs, $store)->process($this->request(), $this->capture());
        }

        // A, then B, then A again (a change back) are each recorded; the repeated A is throttled.
        $this->assertSame(['key-A', 'key-B', 'key-A'], $touched);
    }

    public function testAKeyChangeFromAnotherOriginIsNotHiddenByTheFirstOriginsMarker(): void
    {
        $touched  = [];
        $installs = $this->createStub(InstallationRepository::class);
        $installs->method('findOrRegister')->willReturn($this->installRow);
        $installs->method('touch')->willReturnCallback(function (string $id, $origin, string $keyId) use (&$touched): void {
            $touched[] = $keyId;
        });
        $store = new InMemoryKeyValueStore();

        $steps = [['key-A', 'https://www.example.org'], ['key-B', 'https://example.org'], ['key-A', 'https://www.example.org']];
        foreach ($steps as [$keyId, $origin]) {
            $this->keyRow['id'] = $keyId;
            $this->middleware('development', $installs, $store)->process($this->request('GET', $origin), $this->capture());
        }

        $this->assertSame(['key-A', 'key-B', 'key-A'], $touched);
    }

    public function testRepeatedUseOfOneKeyFromTwoOriginsTouchesOncePerOrigin(): void
    {
        $installs = $this->createMock(InstallationRepository::class);
        $installs->method('findOrRegister')->willReturn($this->installRow);
        $installs->expects($this->exactly(2))->method('touch');
        $middleware = $this->middleware('development', $installs, new InMemoryKeyValueStore());

        foreach (['https://www.example.org', 'https://example.org', 'https://www.example.org', 'https://example.org'] as $origin) {
            $middleware->process($this->request('GET', $origin), $this->capture());
        }
    }

    public function testAFailingWriteThroughTheLazyStoreLeavesNoMarkerAndStillTouches(): void
    {
        $inner = new InMemoryKeyValueStore();
        $inner->failCommand('setEx');
        $store    = new LazyKeyValueStore(static fn (): KeyValueStore => $inner);
        $installs = $this->createMock(InstallationRepository::class);
        $installs->method('findOrRegister')->willReturn($this->installRow);
        $installs->expects($this->exactly(2))->method('touch');
        $middleware = $this->middleware('development', $installs, $store);

        $middleware->process($this->request(), $this->capture());
        $this->assertSame([], $inner->keys('*'));
        // Nothing was left behind to throttle the same key, so it is recorded again.
        $middleware->process($this->request(), $this->capture());
    }

    public function testTouchMarkerIsPerOrigin(): void
    {
        $installs = $this->createMock(InstallationRepository::class);
        $installs->method('findOrRegister')->willReturn($this->installRow);
        $installs->expects($this->exactly(2))->method('touch');
        $middleware = $this->middleware('development', $installs, new InMemoryKeyValueStore());

        $middleware->process($this->request('GET', 'https://www.example.org'), $this->capture());
        $middleware->process($this->request('GET', 'https://example.org'), $this->capture());
    }

    public function testTouchStillRunsWhenTheStoreFails(): void
    {
        $store = new InMemoryKeyValueStore();
        $store->failAll(true);
        $installs = $this->createMock(InstallationRepository::class);
        $installs->method('findOrRegister')->willReturn($this->installRow);
        $installs->expects($this->exactly(2))->method('touch');
        $middleware = $this->middleware('development', $installs, $store);

        $middleware->process($this->request(), $this->capture());
        $middleware->process($this->request(), $this->capture());
    }
}
