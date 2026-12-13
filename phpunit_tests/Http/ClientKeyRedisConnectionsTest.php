<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Http;

use LiturgicalCalendar\Api\Http\Middleware\ApiKeyRateLimitMiddleware;
use LiturgicalCalendar\Api\Http\Middleware\ClientKeyMiddleware;
use LiturgicalCalendar\Api\Repositories\ClientKeyRepository;
use LiturgicalCalendar\Api\Repositories\InstallationRepository;
use LiturgicalCalendar\Api\Services\ClientKeys\BlockedHostCache;
use LiturgicalCalendar\Api\Services\ClientKeys\KeyValueStore;
use LiturgicalCalendar\Api\Services\ClientKeys\LazyKeyValueStore;
use LiturgicalCalendar\Api\Services\ClientKeys\RedisClientKeyCounters;
use LiturgicalCalendar\Tests\Support\InMemoryKeyValueStore;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * The client-key middleware pair shares one lazily-connecting store per request: no connection unless the request
 * has a public Origin or a client key, at most one otherwise, and a failed connect is not retried.
 */
final class ClientKeyRedisConnectionsTest extends TestCase
{
    private const KEY = 'litclient_live_0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef';

    private int $connects = 0;

    private string $storagePath;

    /** @var array{0: string|null, 1: string|false} RATE_LIMIT_STORAGE_PATH before the test: [$_ENV value, getenv() value]. */
    private array $storageEnvBackup = [null, false];

    protected function setUp(): void
    {
        BlockedHostCache::resetLoggedState();
        RedisClientKeyCounters::resetLoggedState();
        $this->storagePath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'litcal_test_rl_' . bin2hex(random_bytes(6));

        // fromEnv() reads its storage from the environment: point it at this test's directory so it never consumes a
        // shared bucket that outlives the test.
        $env                             = $_ENV['RATE_LIMIT_STORAGE_PATH'] ?? null;
        $this->storageEnvBackup          = [is_string($env) ? $env : null, getenv('RATE_LIMIT_STORAGE_PATH')];
        $_ENV['RATE_LIMIT_STORAGE_PATH'] = $this->storagePath;
        putenv('RATE_LIMIT_STORAGE_PATH=' . $this->storagePath);
    }

    protected function tearDown(): void
    {
        [$env, $getenv] = $this->storageEnvBackup;
        if ($env === null) {
            unset($_ENV['RATE_LIMIT_STORAGE_PATH']);
        } else {
            $_ENV['RATE_LIMIT_STORAGE_PATH'] = $env;
        }
        putenv($getenv === false ? 'RATE_LIMIT_STORAGE_PATH' : 'RATE_LIMIT_STORAGE_PATH=' . $getenv);

        if (!is_dir($this->storagePath)) {
            return;
        }
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->storagePath, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($files as $file) {
            /** @var \SplFileInfo $file */
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->storagePath);
    }

    private function lazy(bool $reachable = true): LazyKeyValueStore
    {
        $inner = $reachable ? new InMemoryKeyValueStore() : null;

        return new LazyKeyValueStore(function () use ($inner): ?KeyValueStore {
            $this->connects++;

            return $inner;
        });
    }

    private function handle(KeyValueStore $store, ServerRequestInterface $request): ResponseInterface
    {
        $keys = $this->createStub(ClientKeyRepository::class);
        $keys->method('findActive')->willReturn([
            'id'                        => 'key-1',
            'environment'               => 'live',
            'component'                 => 'web',
            'component_version'         => '1',
            'registration_cap_per_hour' => null,
        ]);
        $installs = $this->createStub(InstallationRepository::class);
        $installs->method('findOrRegister')->willReturn(['id' => 'inst-1', 'is_blocked' => false, 'created' => false]);
        $installs->method('blockedHosts')->willReturn([]);
        $installs->method('blockReason')->willReturn(null);

        $counters   = new RedisClientKeyCounters($store);
        $clientKeys = new ClientKeyMiddleware($keys, $installs, new BlockedHostCache($installs, $store), $counters, 'development', 200, null, $store);
        $limiter    = new ApiKeyRateLimitMiddleware(100, $this->storagePath, false, 300, 20000, $counters);
        $ok         = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response(200);
            }
        };
        $inner      = new class ($limiter, $ok) implements RequestHandlerInterface {
            public function __construct(private ApiKeyRateLimitMiddleware $limiter, private RequestHandlerInterface $ok)
            {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return $this->limiter->process($request, $this->ok);
            }
        };

        return $clientKeys->process($request, $inner);
    }

    private function request(?string $origin, bool $key): ServerRequestInterface
    {
        $r = new ServerRequest('GET', 'http://localhost/calendar', [], null, '1.1', ['REMOTE_ADDR' => '203.0.113.50']);
        if ($key) {
            $r = $r->withQueryParams(['client_key' => self::KEY]);
        }

        return $origin !== null ? $r->withHeader('Origin', $origin) : $r;
    }

    public function testNoConnectionWithoutOriginOrKey(): void
    {
        $this->assertSame(200, $this->handle($this->lazy(), $this->request(null, false))->getStatusCode());
        $this->assertSame(0, $this->connects);
    }

    public function testNoConnectionForAKeyWithoutOrigin(): void
    {
        $this->handle($this->lazy(), $this->request(null, true));
        $this->assertSame(0, $this->connects);
    }

    public function testOneConnectionForAKeyedRequestFromAPublicOrigin(): void
    {
        $this->handle($this->lazy(), $this->request('https://example.org', true));
        $this->assertSame(1, $this->connects);
    }

    public function testAFailedConnectIsAttemptedOnceAndTheRequestIsServed(): void
    {
        $response = $this->handle($this->lazy(false), $this->request('https://example.org', true));
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(1, $this->connects);
    }

    public function testRateLimiterFromEnvUsesTheSharedStore(): void
    {
        $store   = $this->lazy();
        $limiter = ApiKeyRateLimitMiddleware::fromEnv($store);
        $request = $this->request('https://example.org', true)
            ->withAttribute('client_key', ['id' => 'key-1'])
            ->withAttribute('installation', ['id' => 'inst-1', 'host' => 'example.org', 'origin' => 'https://example.org']);
        $limiter->process($request, new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response(200);
            }
        });

        $this->assertSame(1, $this->connects);
        // The buckets went to this test's temporary storage, not the shared default that outlives the test.
        $this->assertDirectoryExists($this->storagePath);
        $this->assertNotSame([], glob($this->storagePath . DIRECTORY_SEPARATOR . '*') ?: []);
    }
}
