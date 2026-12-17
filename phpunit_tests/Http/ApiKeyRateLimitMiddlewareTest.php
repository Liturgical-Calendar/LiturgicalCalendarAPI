<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Http;

use LiturgicalCalendar\Api\Http\Exception\TooManyRequestsException;
use LiturgicalCalendar\Api\Http\Middleware\ApiKeyRateLimitMiddleware;
use LiturgicalCalendar\Api\Services\ClientKeys\ClientKeyCounters;
use LiturgicalCalendar\Tests\Support\InMemoryKeyValueStore;
use PHPUnit\Framework\Attributes\DataProvider;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Unit tests for ApiKeyRateLimitMiddleware client-IP resolution.
 *
 * Exercises getClientIp() through process() to cover the env-read branch
 * that distinguishes dev/test (proxy headers honoured) from production
 * (REMOTE_ADDR only, unless trustProxyHeaders is explicitly set).
 */
final class ApiKeyRateLimitMiddlewareTest extends TestCase
{
    private string $storagePath = '';

    /** @var array<string, string> */
    private array $envBackup = [];

    private RequestHandlerInterface $okHandler;

    protected function setUp(): void
    {
        parent::setUp();

        $this->storagePath = sys_get_temp_dir() . DIRECTORY_SEPARATOR
            . 'litcal_test_rl_' . bin2hex(random_bytes(6));

        $this->envBackup = [
            'APP_ENV_env'    => $_ENV['APP_ENV']    ?? '__UNSET__',
            'APP_ENV_getenv' => getenv('APP_ENV') === false ? '__UNSET__' : (string) getenv('APP_ENV'),
        ];

        $this->okHandler = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response(200);
            }
        };
    }

    protected function tearDown(): void
    {
        if ($this->envBackup['APP_ENV_env'] === '__UNSET__') {
            unset($_ENV['APP_ENV']);
        } else {
            $_ENV['APP_ENV'] = $this->envBackup['APP_ENV_env'];
        }
        if ($this->envBackup['APP_ENV_getenv'] === '__UNSET__') {
            putenv('APP_ENV');
        } else {
            putenv('APP_ENV=' . $this->envBackup['APP_ENV_getenv']);
        }

        // Cleanup is constrained to the sandbox directory created in setUp().
        // realpath() canonicalizes both sides so symlinks/.. tricks can't
        // escape the sandbox even if the rate-limiter ever wrote unusual paths.
        $sandboxReal = realpath($this->storagePath);
        if ($sandboxReal !== false && is_dir($sandboxReal)) {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($sandboxReal, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($iterator as $entry) {
                /** @var \SplFileInfo $entry */
                $entryReal = realpath($entry->getPathname());
                if ($entryReal === false || !str_starts_with($entryReal, $sandboxReal . DIRECTORY_SEPARATOR)) {
                    continue;
                }
                if ($entry->isDir()) {
                    @rmdir($entryReal);
                } elseif ($entry->isFile()) {
                    @unlink($entryReal);
                }
            }
            @rmdir($sandboxReal);
        }

        parent::tearDown();
    }

    private function makeRequest(string $forwardedFor, string $remoteAddr = '203.0.113.1'): ServerRequestInterface
    {
        return new ServerRequest(
            'GET',
            '/calendar',
            ['X-Forwarded-For' => $forwardedFor],
            null,
            '1.1',
            ['REMOTE_ADDR' => $remoteAddr]
        );
    }

    public function testAppEnvTestHonoursForwardedForAndIsolatesPerIp(): void
    {
        $_ENV['APP_ENV'] = 'test';
        putenv('APP_ENV=test');

        $limit      = 3;
        $middleware = new ApiKeyRateLimitMiddleware($limit, $this->storagePath, false);

        // Saturate the IP 198.51.100.7 budget exactly.
        for ($i = 0; $i < $limit; $i++) {
            $response = $middleware->process($this->makeRequest('198.51.100.7'), $this->okHandler);
            $this->assertSame(200, $response->getStatusCode());
        }

        // A different X-Forwarded-For must have its own untouched budget,
        // proving the middleware keyed on the forwarded value (not REMOTE_ADDR).
        $other = $middleware->process($this->makeRequest('198.51.100.99'), $this->okHandler);
        $this->assertSame(200, $other->getStatusCode());
        $this->assertSame((string) ( $limit - 1 ), $other->getHeaderLine('X-RateLimit-Remaining'));

        // The original IP is now over-limit and must throw.
        $this->expectException(TooManyRequestsException::class);
        $middleware->process($this->makeRequest('198.51.100.7'), $this->okHandler);
    }

    public function testAppEnvProductionIgnoresForwardedForWithoutTrustProxy(): void
    {
        $_ENV['APP_ENV'] = 'production';
        putenv('APP_ENV=production');

        $limit      = 2;
        $middleware = new ApiKeyRateLimitMiddleware($limit, $this->storagePath, false);

        // Two requests from different X-Forwarded-For values but the same
        // REMOTE_ADDR. With proxy headers untrusted, both must count against
        // the REMOTE_ADDR bucket and exhaust the limit.
        $r1 = $middleware->process($this->makeRequest('198.51.100.10', '203.0.113.50'), $this->okHandler);
        $r2 = $middleware->process($this->makeRequest('198.51.100.20', '203.0.113.50'), $this->okHandler);
        $this->assertSame(200, $r1->getStatusCode());
        $this->assertSame(200, $r2->getStatusCode());

        $this->expectException(TooManyRequestsException::class);
        $middleware->process($this->makeRequest('198.51.100.30', '203.0.113.50'), $this->okHandler);
    }

    public function testEnvFallbackFromGetenvWhenSuperglobalUnset(): void
    {
        // Simulate a runtime where $_ENV doesn't carry APP_ENV (e.g. PHP-FPM
        // with restrictive variables_order) but getenv() does — the new
        // getenv() ?: ($_ENV[...] ?? '') read must still detect dev/test.
        unset($_ENV['APP_ENV']);
        putenv('APP_ENV=test');

        $limit      = 2;
        $middleware = new ApiKeyRateLimitMiddleware($limit, $this->storagePath, false);

        $r1 = $middleware->process($this->makeRequest('198.51.100.40'), $this->okHandler);
        $r2 = $middleware->process($this->makeRequest('198.51.100.40'), $this->okHandler);
        $this->assertSame(200, $r1->getStatusCode());
        $this->assertSame(200, $r2->getStatusCode());

        // If getenv() weren't consulted, APP_ENV would resolve to '' (production-
        // like) and the per-IP forwarded address would be ignored, so requests
        // from the same REMOTE_ADDR would exhaust together. The test asserts
        // the X-Forwarded-For path is taken: a different forwarded IP gets a
        // fresh budget.
        $other = $middleware->process($this->makeRequest('198.51.100.41'), $this->okHandler);
        $this->assertSame(200, $other->getStatusCode());
        $this->assertSame((string) ( $limit - 1 ), $other->getHeaderLine('X-RateLimit-Remaining'));
    }

    private function makeLoopbackRequest(string $remoteAddr): ServerRequestInterface
    {
        // A genuine API self-call (RegionalDataHandler / EventsParams fetching
        // /calendars) carries no X-Forwarded-For and arrives from loopback.
        return new ServerRequest(
            'GET',
            '/calendars',
            [],
            null,
            '1.1',
            ['REMOTE_ADDR' => $remoteAddr]
        );
    }

    public function testLoopbackIpv4SelfCallsAreExemptFromRateLimit(): void
    {
        $_ENV['APP_ENV'] = 'production';
        putenv('APP_ENV=production');

        $limit      = 2;
        $middleware = new ApiKeyRateLimitMiddleware($limit, $this->storagePath, false);

        // Far more than `$limit` loopback self-calls must all pass: the API
        // must never throttle its own internal requests to itself.
        for ($i = 0; $i < $limit + 5; $i++) {
            $response = $middleware->process($this->makeLoopbackRequest('127.0.0.1'), $this->okHandler);
            $this->assertSame(200, $response->getStatusCode());
        }
    }

    public function testLoopbackIpv6SelfCallsAreExemptFromRateLimit(): void
    {
        $_ENV['APP_ENV'] = 'production';
        putenv('APP_ENV=production');

        $limit      = 2;
        $middleware = new ApiKeyRateLimitMiddleware($limit, $this->storagePath, false);

        for ($i = 0; $i < $limit + 5; $i++) {
            $response = $middleware->process($this->makeLoopbackRequest('::1'), $this->okHandler);
            $this->assertSame(200, $response->getStatusCode());
        }
    }

    public function testIpv4MappedIpv6LoopbackSelfCallsAreExemptFromRateLimit(): void
    {
        // Dual-stack IPv6 sockets can surface IPv4 loopback connections as the
        // IPv4-mapped form ::ffff:127.0.0.1 — this must be exempt too.
        $_ENV['APP_ENV'] = 'production';
        putenv('APP_ENV=production');

        $limit      = 2;
        $middleware = new ApiKeyRateLimitMiddleware($limit, $this->storagePath, false);

        for ($i = 0; $i < $limit + 5; $i++) {
            $response = $middleware->process($this->makeLoopbackRequest('::ffff:127.0.0.1'), $this->okHandler);
            $this->assertSame(200, $response->getStatusCode());
        }
    }

    public function testLoopbackExemptionDoesNotExemptOtherIps(): void
    {
        $_ENV['APP_ENV'] = 'production';
        putenv('APP_ENV=production');

        $limit      = 2;
        $middleware = new ApiKeyRateLimitMiddleware($limit, $this->storagePath, false);

        // A non-loopback REMOTE_ADDR must still be throttled normally, proving
        // the exemption is scoped strictly to loopback self-calls.
        $middleware->process($this->makeLoopbackRequest('203.0.113.7'), $this->okHandler);
        $middleware->process($this->makeLoopbackRequest('203.0.113.7'), $this->okHandler);

        $this->expectException(TooManyRequestsException::class);
        $middleware->process($this->makeLoopbackRequest('203.0.113.7'), $this->okHandler);
    }

    public function testTrustProxyHeadersOverridesProductionEnv(): void
    {
        $_ENV['APP_ENV'] = 'production';
        putenv('APP_ENV=production');

        $limit      = 2;
        $middleware = new ApiKeyRateLimitMiddleware($limit, $this->storagePath, true);

        // trustProxyHeaders=true must honour X-Forwarded-For even outside
        // dev/test, so two distinct forwarded IPs each get their own budget.
        $a = $middleware->process($this->makeRequest('198.51.100.50', '203.0.113.99'), $this->okHandler);
        $b = $middleware->process($this->makeRequest('198.51.100.51', '203.0.113.99'), $this->okHandler);
        $this->assertSame((string) ( $limit - 1 ), $a->getHeaderLine('X-RateLimit-Remaining'));
        $this->assertSame((string) ( $limit - 1 ), $b->getHeaderLine('X-RateLimit-Remaining'));
    }

    private function clientRequest(string $ip, bool $withInstallation = true, string $method = 'GET'): ServerRequestInterface
    {
        $request = ( new ServerRequest($method, '/calendar', [], null, '1.1', ['REMOTE_ADDR' => $ip]) )
            ->withAttribute('client_key', ['id' => 'key-1', 'component' => 'web', 'component_version' => '1.0']);
        if ($withInstallation) {
            $request = $request->withAttribute('installation', ['id' => 'inst-1', 'host' => 'example.org', 'origin' => 'https://example.org']);
        }
        return $request;
    }

    private function fakeCounters(?int $value): object
    {
        return new class ($value) implements ClientKeyCounters {
            public int $calls                   = 0;
            public ?\DateTimeImmutable $lastNow = null;

            public function __construct(private ?int $value)
            {
            }

            public function incrementSite(string $installationId, \DateTimeImmutable $now): ?int
            {
                ++$this->calls;
                $this->lastNow = $now;
                return $this->value === null ? null : $this->value + $this->calls - 1;
            }

            public function addUsage(string $installationId, string $clientKeyId, \DateTimeImmutable $now): void
            {
            }
        };
    }

    public function testOptionsIsNotCounted(): void
    {
        $middleware = new ApiKeyRateLimitMiddleware(1, $this->storagePath, false);
        for ($i = 0; $i < 5; $i++) {
            $response = $middleware->process(new ServerRequest('OPTIONS', '/calendar', [], null, '1.1', ['REMOTE_ADDR' => '203.0.113.5']), $this->okHandler);
            $this->assertSame(200, $response->getStatusCode());
            $this->assertFalse($response->hasHeader('X-RateLimit-Limit'));
        }
        // The anonymous budget is untouched.
        $response = $middleware->process(new ServerRequest('GET', '/calendar', [], null, '1.1', ['REMOTE_ADDR' => '203.0.113.5']), $this->okHandler);
        $this->assertSame('0', $response->getHeaderLine('X-RateLimit-Remaining'));
    }

    public function testClientKeyRequestsUseTheirOwnIpBucket(): void
    {
        $middleware = new ApiKeyRateLimitMiddleware(1, $this->storagePath, false, 3);
        for ($i = 0; $i < 3; $i++) {
            $response = $middleware->process($this->clientRequest('203.0.113.6', false), $this->okHandler);
            $this->assertSame(200, $response->getStatusCode());
            $this->assertSame('3', $response->getHeaderLine('X-RateLimit-Limit'));
        }
        // Anonymous bucket for the same IP is separate.
        $anon = $middleware->process(new ServerRequest('GET', '/calendar', [], null, '1.1', ['REMOTE_ADDR' => '203.0.113.6']), $this->okHandler);
        $this->assertSame('1', $anon->getHeaderLine('X-RateLimit-Limit'));

        $this->expectException(TooManyRequestsException::class);
        $middleware->process($this->clientRequest('203.0.113.6', false), $this->okHandler);
    }

    public function testSiteCeilingReturns429(): void
    {
        $counters   = $this->fakeCounters(5);
        $now        = new \DateTimeImmutable('2026-12-06T10:15:30+00:00');
        $middleware = new ApiKeyRateLimitMiddleware(10, $this->storagePath, false, 300, 5, $counters, static fn(): \DateTimeImmutable => $now);

        // First call returns 5 (at the ceiling: allowed), second returns 6.
        $this->assertSame(200, $middleware->process($this->clientRequest('203.0.113.7'), $this->okHandler)->getStatusCode());
        try {
            $middleware->process($this->clientRequest('203.0.113.8'), $this->okHandler);
            $this->fail('Expected TooManyRequestsException');
        } catch (TooManyRequestsException $e) {
            $this->assertSame('This website has exceeded 5 requests per hour.', $e->getMessage());
            $this->assertSame(2670, $e->getRetryAfter());
        }
        $this->assertEquals($now, $counters->lastNow);
    }

    public function testVisitorOverLimitDoesNotIncrementSiteCounter(): void
    {
        $counters   = $this->fakeCounters(1);
        $middleware = new ApiKeyRateLimitMiddleware(10, $this->storagePath, false, 1, 100, $counters);
        $middleware->process($this->clientRequest('203.0.113.9'), $this->okHandler);
        try {
            $middleware->process($this->clientRequest('203.0.113.9'), $this->okHandler);
            $this->fail('Expected TooManyRequestsException');
        } catch (TooManyRequestsException $e) {
            $this->assertSame(1, $counters->calls);
        }
    }

    public function testSiteCeilingSkippedWhenCountersUnavailable(): void
    {
        $middleware = new ApiKeyRateLimitMiddleware(10, $this->storagePath, false, 300, 1, $this->fakeCounters(null));
        for ($i = 0; $i < 3; $i++) {
            $this->assertSame(200, $middleware->process($this->clientRequest('203.0.113.10'), $this->okHandler)->getStatusCode());
        }
    }

    public function testKeylessRequestFromBusyWebsiteIsNotSiteLimited(): void
    {
        $counters   = $this->fakeCounters(1000);
        $middleware = new ApiKeyRateLimitMiddleware(10, $this->storagePath, false, 300, 1, $counters);
        $request    = ( new ServerRequest('GET', '/calendar', [], null, '1.1', ['REMOTE_ADDR' => '203.0.113.11']) );
        $this->assertSame(200, $middleware->process($request, $this->okHandler)->getStatusCode());
        $this->assertSame(0, $counters->calls);
    }

    /** @return array<string, array{string}> */
    public static function invalidLimits(): array
    {
        return ['zero' => ['0'], 'negative' => ['-5'], 'not a number' => ['lots']];
    }

    #[DataProvider('invalidLimits')]
    public function testOutOfRangeClientKeyLimitsFallBackToTheDefaults(string $value): void
    {
        $names  = ['CLIENT_KEY_PER_IP_LIMIT', 'CLIENT_KEY_PER_SITE_LIMIT', 'RATE_LIMIT_STORAGE_PATH'];
        $backup = [];
        foreach ($names as $name) {
            $backup[$name] = [$_ENV[$name] ?? null, getenv($name)];
        }
        try {
            foreach (['CLIENT_KEY_PER_IP_LIMIT', 'CLIENT_KEY_PER_SITE_LIMIT'] as $name) {
                $_ENV[$name] = $value;
                putenv($name . '=' . $value);
            }
            $_ENV['RATE_LIMIT_STORAGE_PATH'] = $this->storagePath;
            putenv('RATE_LIMIT_STORAGE_PATH=' . $this->storagePath);

            $response = ApiKeyRateLimitMiddleware::fromEnv(new InMemoryKeyValueStore())
                ->process($this->clientRequest('203.0.113.20'), $this->okHandler);

            $this->assertSame(200, $response->getStatusCode());
            $this->assertSame('300', $response->getHeaderLine('X-RateLimit-Limit'));
        } finally {
            foreach ($backup as $name => [$env, $process]) {
                if ($env === null) {
                    unset($_ENV[$name]);
                } else {
                    $_ENV[$name] = $env;
                }
                putenv($process === false ? $name : $name . '=' . $process);
            }
        }
    }

    public function testSubscriptionsHaveTheirOwnBucket(): void
    {
        $_ENV['APP_ENV'] = 'production';
        putenv('APP_ENV=production');

        $middleware   = new ApiKeyRateLimitMiddleware(1, $this->storagePath, false, 300, 20000, null, null, 3);
        $subscription = $this->makeRequest('198.51.100.60', '203.0.113.60')->withAttribute('subscription', true);

        for ($i = 0; $i < 3; $i++) {
            self::assertSame(200, $middleware->process($subscription, $this->okHandler)->getStatusCode());
        }

        // An ordinary anonymous request from the same IP is untouched by the subscriptions.
        self::assertSame(200, $middleware->process($this->makeRequest('198.51.100.60', '203.0.113.60'), $this->okHandler)->getStatusCode());

        $this->expectException(TooManyRequestsException::class);
        $middleware->process($subscription, $this->okHandler);
    }

    public function testSubscriptionWithAProjectKeyUsesTheKeysLimit(): void
    {
        $_ENV['APP_ENV'] = 'production';
        putenv('APP_ENV=production');

        $middleware = new ApiKeyRateLimitMiddleware(10, $this->storagePath, false, 300, 20000, null, null, 1);
        $request    = $this->makeRequest('198.51.100.61', '203.0.113.61')
            ->withAttribute('subscription', true)
            ->withAttribute('api_key', ['id' => 'key-9', 'rate_limit_per_hour' => 2]);

        $first = $middleware->process($request, $this->okHandler);
        self::assertSame('2', $first->getHeaderLine('X-RateLimit-Limit'));
        $middleware->process($request, $this->okHandler);

        $this->expectException(TooManyRequestsException::class);
        $middleware->process($request, $this->okHandler);
    }

    /**
     * Run $fn with the given settings in both $_ENV and the process environment, restoring them afterwards.
     *
     * @param array<string, string|null> $settings
     */
    private function withEnv(array $settings, callable $fn): void
    {
        $backup = [];
        foreach (array_keys($settings) as $name) {
            $backup[$name] = [$_ENV[$name] ?? null, getenv($name)];
        }
        try {
            foreach ($settings as $name => $value) {
                if ($value === null) {
                    unset($_ENV[$name]);
                    putenv($name);
                } else {
                    $_ENV[$name] = $value;
                    putenv($name . '=' . $value);
                }
            }
            $fn();
        } finally {
            foreach ($backup as $name => [$env, $process]) {
                if ($env === null) {
                    unset($_ENV[$name]);
                } else {
                    $_ENV[$name] = $env;
                }
                putenv($process === false ? $name : $name . '=' . $process);
            }
        }
    }

    private function statusOf(ApiKeyRateLimitMiddleware $middleware, string $ip): int
    {
        try {
            return $middleware->process($this->makeRequest($ip, $ip), $this->okHandler)->getStatusCode();
        } catch (TooManyRequestsException) {
            return 429;
        }
    }

    /**
     * /health has an allowance of its own: it keeps answering once the anonymous allowance of the data routes is used
     * up, it is refused past its own, and health checks use up nothing of the data routes' allowance.
     */
    public function testHealthHasItsOwnBucket(): void
    {
        $this->withEnv([
            'APP_ENV'                    => 'production',
            'TRUST_PROXY_HEADERS'        => 'false',
            'RATE_LIMIT_STORAGE_PATH'    => $this->storagePath,
            'UNAUTHENTICATED_RATE_LIMIT' => '1',
            'HEALTH_RATE_LIMIT'          => '3',
        ], function (): void {
            $data   = ApiKeyRateLimitMiddleware::fromEnv();
            $health = ApiKeyRateLimitMiddleware::forHealthFromEnv();

            // The anonymous allowance is used up...
            self::assertSame(200, $this->statusOf($data, '203.0.113.70'));
            self::assertSame(429, $this->statusOf($data, '203.0.113.70'));
            // ...and /health still answers, up to its own allowance.
            for ($i = 0; $i < 3; $i++) {
                self::assertSame(200, $this->statusOf($health, '203.0.113.70'), 'health call ' . ( $i + 1 ));
            }
            self::assertSame(429, $this->statusOf($health, '203.0.113.70'), 'Past its own allowance');

            // Health checks first, from another address: the data allowance is untouched.
            for ($i = 0; $i < 3; $i++) {
                $this->statusOf($health, '203.0.113.71');
            }
            self::assertSame(200, $this->statusOf($data, '203.0.113.71'), 'Health calls do not count against data requests');
            self::assertSame(
                '3',
                $health->process($this->makeRequest('203.0.113.72', '203.0.113.72'), $this->okHandler)->getHeaderLine('X-RateLimit-Limit')
            );
        });
    }

    /** @return array<string, array{?string}> */
    public static function healthLimitFallbacks(): array
    {
        return ['unset' => [null], 'zero' => ['0'], 'negative' => ['-5'], 'not a number' => ['lots']];
    }

    #[DataProvider('healthLimitFallbacks')]
    public function testHealthLimitDefaultsTo600(?string $value): void
    {
        $this->withEnv([
            'APP_ENV'                 => 'production',
            'RATE_LIMIT_STORAGE_PATH' => $this->storagePath,
            'HEALTH_RATE_LIMIT'       => $value,
        ], function (): void {
            $response = ApiKeyRateLimitMiddleware::forHealthFromEnv()->process($this->makeRequest('203.0.113.73', '203.0.113.73'), $this->okHandler);
            self::assertSame('600', $response->getHeaderLine('X-RateLimit-Limit'));
        });
    }
}
