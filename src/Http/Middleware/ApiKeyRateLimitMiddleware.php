<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Http\Middleware;

use LiturgicalCalendar\Api\Http\Exception\TooManyRequestsException;
use LiturgicalCalendar\Api\Services\ClientKeys\ClientKeyCounters;
use LiturgicalCalendar\Api\Services\ClientKeys\KeyValueStore;
use LiturgicalCalendar\Api\Services\ClientKeys\RedisClientKeyCounters;
use LiturgicalCalendar\Api\Services\RateLimiter;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Rate limiting middleware for API key-authenticated and unauthenticated requests.
 *
 * Tracks request counts per API key (or per IP for unauthenticated requests)
 * within a one-hour sliding window. Throws TooManyRequestsException when the
 * limit is exceeded, which ErrorHandlingMiddleware converts to a 429 response
 * with a Retry-After header.
 *
 * Must be piped after ApiKeyMiddleware so the api_key request attribute is available.
 */
class ApiKeyRateLimitMiddleware implements MiddlewareInterface
{
    private RateLimiter $rateLimiter;
    private int $defaultLimit;
    private bool $trustProxyHeaders;
    private int $clientKeyPerIpLimit;
    private int $perSiteLimit;
    private int $subscriptionLimit;
    private ?ClientKeyCounters $counters;
    /** @var \Closure(): \DateTimeImmutable */
    private \Closure $clock;

    private const WINDOW_SECONDS = 3600; // 1 hour

    /** The bucket prefix for requests without a key. */
    public const ANONYMOUS_BUCKET = 'ip_';

    /** The bucket prefix for `/health`: its own allowance, apart from the anonymous one. */
    public const HEALTH_BUCKET = 'health_';

    /** Requests per hour per IP to `/health` when `HEALTH_RATE_LIMIT` is unset or below 1. */
    public const DEFAULT_HEALTH_LIMIT = 600;

    private string $anonymousBucket;

    /**
     * Create the rate limit middleware.
     *
     * @param int $defaultLimit Default requests per hour for unauthenticated requests
     * @param string|null $storagePath Path to store rate limit data (default: system temp dir)
     * @param bool $trustProxyHeaders Whether to trust X-Forwarded-For/X-Real-IP headers for client IP
     * @param int $clientKeyPerIpLimit Requests per hour per IP for requests carrying a valid client key
     * @param int $perSiteLimit Requests per hour per website (installation) with a valid client key
     * @param ClientKeyCounters|null $counters Per-website counters; null disables the per-website ceiling
     * @param (\Closure(): \DateTimeImmutable)|null $clock Time source (default: now, UTC)
     * @param int $subscriptionLimit Requests per hour per IP for calendar subscriptions (the `subscription` request attribute)
     * @param string $anonymousBucket Prefix of the per-IP bucket of requests without a key; a route with an allowance of
     *                                its own (see {@see self::forHealthFromEnv()}) names a bucket of its own
     */
    public function __construct(
        int $defaultLimit = 10,
        ?string $storagePath = null,
        bool $trustProxyHeaders = false,
        int $clientKeyPerIpLimit = 300,
        int $perSiteLimit = 20000,
        ?ClientKeyCounters $counters = null,
        ?\Closure $clock = null,
        int $subscriptionLimit = 300,
        string $anonymousBucket = self::ANONYMOUS_BUCKET
    ) {
        $this->anonymousBucket     = $anonymousBucket;
        $this->subscriptionLimit   = $subscriptionLimit;
        $this->clientKeyPerIpLimit = $clientKeyPerIpLimit;
        $this->perSiteLimit        = $perSiteLimit;
        $this->counters            = $counters;
        $this->clock               = $clock ?? static fn(): \DateTimeImmutable => new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $this->defaultLimit        = $defaultLimit;
        $this->trustProxyHeaders   = $trustProxyHeaders;
        // maxAttempts is set high because we compare against per-key limits ourselves.
        // The RateLimiter only handles window-based counting and file storage.
        $this->rateLimiter = new RateLimiter(PHP_INT_MAX, self::WINDOW_SECONDS, $storagePath);
    }

    /**
     * Process the request and enforce rate limits.
     *
     * @param ServerRequestInterface $request
     * @param RequestHandlerInterface $handler
     * @return ResponseInterface
     * @throws TooManyRequestsException If the rate limit is exceeded
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        // Preflights are free: never blocked, never counted.
        if ($request->getMethod() === 'OPTIONS') {
            return $handler->handle($request);
        }

        $apiKeyData   = $request->getAttribute('api_key');
        $clientKey    = $request->getAttribute('client_key');
        $useClientKey = false;
        if (is_array($apiKeyData) && isset($apiKeyData['id']) && is_string($apiKeyData['id'])) {
            $identifier = 'apikey_' . $apiKeyData['id'];
            $rateLimit  = $apiKeyData['rate_limit_per_hour'] ?? $this->defaultLimit;
            $limit      = is_int($rateLimit) ? $rateLimit : ( is_numeric($rateLimit) ? intval($rateLimit) : $this->defaultLimit );
        } else {
            // Unauthenticated (or client-key): rate limit by IP address
            $clientIp = $this->getClientIp($request);

            // Exempt loopback self-calls. The API issues internal HTTP requests
            // to its own endpoints (e.g. RegionalDataHandler and EventsParams
            // fetching /calendars); these originate from 127.0.0.0/8 or ::1 and
            // must not be charged against the public unauthenticated quota —
            // otherwise the API throttles itself once UNAUTHENTICATED_RATE_LIMIT
            // internal calls occur within the window. Deployments that terminate
            // client traffic on the same host must set TRUST_PROXY_HEADERS=true
            // so real clients resolve to their forwarded address, not loopback.
            if (self::isLoopbackAddress($clientIp)) {
                return $handler->handle($request);
            }

            if (is_array($clientKey)) {
                $useClientKey = true;
                $identifier   = 'clientip_' . $clientIp;
                $limit        = $this->clientKeyPerIpLimit;
            } elseif ($request->getAttribute('subscription') === true) {
                // Calendar apps poll a subscription from fixed addresses and cannot carry a key, so they get a bucket of
                // their own: they must neither be starved by, nor use up, the anonymous allowance.
                $identifier = 'ics_' . $clientIp;
                $limit      = $this->subscriptionLimit;
            } else {
                $identifier = $this->anonymousBucket . $clientIp;
                $limit      = $this->defaultLimit;
            }
        }

        // Atomically record the request (capped) and get the count.
        // The cap prevents unbounded file growth from requests that exceed the limit.
        $count     = $this->rateLimiter->recordRequestAndGetCount($identifier, $limit);
        $remaining = $limit - $count;

        if ($remaining < 0) {
            $retryAfter = $this->rateLimiter->getRetryAfter($identifier);
            throw new TooManyRequestsException(
                "Rate limit exceeded. Maximum {$limit} requests per hour.",
                $retryAfter
            );
        }

        // Per-website ceiling, after the visitor's own bucket so refused visitors are not counted.
        $installation = $request->getAttribute('installation');
        $counters     = $this->counters;
        if (
            $useClientKey
            && $counters !== null
            && is_array($installation)
            && isset($installation['id'])
            && is_string($installation['id'])
        ) {
            $now       = ( $this->clock )();
            $siteCount = $counters->incrementSite($installation['id'], $now);
            if ($siteCount !== null && $siteCount > $this->perSiteLimit) {
                $utcNow   = $now->setTimezone(new \DateTimeZone('UTC'));
                $nextHour = $utcNow->setTime((int) $utcNow->format('G') + 1, 0, 0);
                throw new TooManyRequestsException(
                    "This website has exceeded {$this->perSiteLimit} requests per hour.",
                    max(1, $nextHour->getTimestamp() - $utcNow->getTimestamp())
                );
            }
        }

        // Add rate limit headers to response
        $response = $handler->handle($request);
        return $response
            ->withHeader('X-RateLimit-Limit', (string) $limit)
            ->withHeader('X-RateLimit-Remaining', (string) max(0, $remaining))
            ->withHeader('X-RateLimit-Reset', (string) $this->rateLimiter->getWindowResetTime($identifier));
    }

    /**
     * Create middleware from environment variables.
     *
     * @param KeyValueStore|null $store The request's store, shared with {@see ClientKeyMiddleware}; null disables the
     *                                  per-website ceiling.
     * @return self
     */
    public static function fromEnv(?KeyValueStore $store = null): self
    {
        $defaultLimitEnv = getenv('UNAUTHENTICATED_RATE_LIMIT') ?: ( $_ENV['UNAUTHENTICATED_RATE_LIMIT'] ?? '' );
        $defaultLimit    = is_numeric($defaultLimitEnv) ? (int) $defaultLimitEnv : 10;
        $storagePath     = self::storagePathFromEnv();
        $trustProxy      = self::trustProxyFromEnv();

        $perIpEnv = getenv('CLIENT_KEY_PER_IP_LIMIT') ?: ( $_ENV['CLIENT_KEY_PER_IP_LIMIT'] ?? '' );
        // Like CLIENT_KEY_REGISTRATION_CAP: anything below 1 would refuse every keyed request, so it means the default.
        $perIp      = is_numeric($perIpEnv) && (int) $perIpEnv >= 1 ? (int) $perIpEnv : 300;
        $perSiteEnv = getenv('CLIENT_KEY_PER_SITE_LIMIT') ?: ( $_ENV['CLIENT_KEY_PER_SITE_LIMIT'] ?? '' );
        $perSite    = is_numeric($perSiteEnv) && (int) $perSiteEnv >= 1 ? (int) $perSiteEnv : 20000;

        $subscriptionEnv = getenv('SUBSCRIPTION_RATE_LIMIT') ?: ( $_ENV['SUBSCRIPTION_RATE_LIMIT'] ?? '' );
        $subscription    = is_numeric($subscriptionEnv) && (int) $subscriptionEnv >= 1 ? (int) $subscriptionEnv : 300;

        return new self(
            $defaultLimit,
            $storagePath,
            $trustProxy,
            $perIp,
            $perSite,
            $store === null ? null : new RedisClientKeyCounters($store),
            null,
            $subscription
        );
    }

    /**
     * The limiter for `/health`: `HEALTH_RATE_LIMIT` requests per hour per IP (default 600; anything below 1 means the
     * default), counted in a bucket of its own, so health checks neither use up the anonymous allowance of the data
     * routes nor are refused when it is used up.
     */
    public static function forHealthFromEnv(): self
    {
        $limitEnv = getenv('HEALTH_RATE_LIMIT') ?: ( $_ENV['HEALTH_RATE_LIMIT'] ?? '' );
        $limit    = is_numeric($limitEnv) && (int) $limitEnv >= 1 ? (int) $limitEnv : self::DEFAULT_HEALTH_LIMIT;

        return new self(
            defaultLimit: $limit,
            storagePath: self::storagePathFromEnv(),
            trustProxyHeaders: self::trustProxyFromEnv(),
            anonymousBucket: self::HEALTH_BUCKET
        );
    }

    private static function storagePathFromEnv(): ?string
    {
        $storagePath = getenv('RATE_LIMIT_STORAGE_PATH') ?: ( $_ENV['RATE_LIMIT_STORAGE_PATH'] ?? null );

        return is_string($storagePath) && !empty($storagePath) ? $storagePath : null;
    }

    private static function trustProxyFromEnv(): bool
    {
        $trustProxy = getenv('TRUST_PROXY_HEADERS') ?: ( $_ENV['TRUST_PROXY_HEADERS'] ?? 'false' );

        return filter_var($trustProxy, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Extract the client IP address from the request.
     *
     * Only trusts proxy headers (X-Forwarded-For, X-Real-IP) when trustProxyHeaders
     * is enabled. Validates extracted IPs with filter_var to prevent malformed values.
     *
     * @param ServerRequestInterface $request
     * @return string Client IP address
     */
    private function getClientIp(ServerRequestInterface $request): string
    {
        // Honour proxy headers when explicitly trusted, or when running in a
        // local dev/test environment so the test suite can isolate per-class
        // rate-limit budgets without saturating the host's natural IP.
        // Production (APP_ENV=staging|production) is unaffected.
        // Read APP_ENV via getenv() with $_ENV fallback to behave consistently
        // across CLI, FPM, and container environments (matches the pattern in
        // fromEnv() above).
        $appEnv     = getenv('APP_ENV') ?: ( $_ENV['APP_ENV'] ?? '' );
        $devOrTest  = is_string($appEnv) && in_array($appEnv, ['development', 'test'], true);
        $trustProxy = $this->trustProxyHeaders || $devOrTest;

        if ($trustProxy) {
            $headers = ['X-Forwarded-For', 'X-Real-IP'];
            foreach ($headers as $header) {
                $value = $request->getHeaderLine($header);
                if (!empty($value)) {
                    $ips       = array_map('trim', explode(',', $value));
                    $candidate = $ips[0];
                    if (filter_var($candidate, FILTER_VALIDATE_IP) !== false) {
                        return $candidate;
                    }
                }
            }
        }

        $serverParams = $request->getServerParams();
        $remoteAddr   = $serverParams['REMOTE_ADDR'] ?? '127.0.0.1';
        return is_string($remoteAddr) ? $remoteAddr : '127.0.0.1';
    }

    /**
     * Determine whether an IP address is a loopback (self-call) address.
     *
     * Covers the IPv4 loopback range 127.0.0.0/8, the IPv6 loopback ::1, and
     * the IPv4-mapped IPv6 form (::ffff:127.0.0.0/8).
     *
     * @param string $ip
     * @return bool
     */
    private static function isLoopbackAddress(string $ip): bool
    {
        if ($ip === '::1') {
            return true;
        }

        // IPv4-mapped IPv6 loopback, e.g. ::ffff:127.0.0.1
        if (stripos($ip, '::ffff:') === 0) {
            $ip = substr($ip, 7);
        }

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
            && str_starts_with($ip, '127.');
    }
}
