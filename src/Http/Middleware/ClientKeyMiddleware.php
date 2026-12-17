<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Http\Middleware;

use LiturgicalCalendar\Api\Http\Exception\ForbiddenException;
use LiturgicalCalendar\Api\Http\Logs\LoggerFactory;
use LiturgicalCalendar\Api\Repositories\ClientKeyRepository;
use LiturgicalCalendar\Api\Repositories\InstallationRepository;
use LiturgicalCalendar\Api\Services\ClientKeys\BlockedHostCache;
use LiturgicalCalendar\Api\Services\ClientKeys\ClientKeyCounters;
use LiturgicalCalendar\Api\Services\ClientKeys\KeyValueStore;
use LiturgicalCalendar\Api\Services\ClientKeys\KeyValueStoreException;
use LiturgicalCalendar\Api\Services\ClientKeys\NullClientKeyCounters;
use LiturgicalCalendar\Api\Services\ClientKeys\RedisClientKeyCounters;
use LiturgicalCalendar\Api\Services\ClientKeys\SiteOrigin;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;

/**
 * Public client key middleware.
 *
 * Refuses requests from blocked websites (403, with or without a key), and for requests carrying a valid
 * `client_key` query parameter from a public browser Origin records the website (installation) and counts usage.
 * Attaches the `client_key` and `installation` request attributes. A secret key (`api_key` attribute) wins.
 */
class ClientKeyMiddleware implements MiddlewareInterface
{
    private const KEY_PREFIX_LENGTH = 20;

    /** `SET NX EX` marker: while it exists the installation and origin were recorded as seen within the minute. */
    public const TOUCH_MARKER_PREFIX = 'litcal:client-touch:';
    private const TOUCH_MARKER_TTL   = 60;

    private static bool $dbFailureLogged = false;

    public function __construct(
        private readonly ClientKeyRepository $keys,
        private readonly InstallationRepository $installations,
        private readonly BlockedHostCache $blocked,
        private readonly ClientKeyCounters $counters,
        private readonly string $appEnv,
        private readonly int $registrationCap = 200,
        private readonly ?LoggerInterface $logger = null,
        private readonly ?KeyValueStore $store = null
    ) {
    }

    /**
     * @param KeyValueStore|null $store The request's store (see {@see \LiturgicalCalendar\Api\Services\ClientKeys\RedisKeyValueStore::lazyFromEnv()}),
     *                                  shared with the rate limiter; null runs without Redis.
     */
    public static function fromEnv(?KeyValueStore $store = null): self
    {
        $appEnv = getenv('APP_ENV') ?: ( $_ENV['APP_ENV'] ?? '' );
        $appEnv = is_string($appEnv) ? $appEnv : '';
        $capEnv = getenv('CLIENT_KEY_REGISTRATION_CAP') ?: ( $_ENV['CLIENT_KEY_REGISTRATION_CAP'] ?? '' );
        $cap    = is_numeric($capEnv) && (int) $capEnv >= 1 ? (int) $capEnv : 200;

        $logger        = LoggerFactory::create('client_keys', null, 30, false, true, false);
        $installations = new InstallationRepository();

        return new self(
            new ClientKeyRepository(),
            $installations,
            new BlockedHostCache($installations, $store, $logger),
            $store === null ? new NullClientKeyCounters() : new RedisClientKeyCounters($store, $logger),
            $appEnv,
            $cap,
            $logger,
            $store
        );
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $method     = strtoupper($request->getMethod());
        $originInfo = SiteOrigin::fromHeader($request->getHeaderLine('Origin'));

        // 1. Blocked websites are refused with or without a key (preflights are never blocked).
        if ($originInfo !== null && $originInfo->isPublic && $method !== 'OPTIONS') {
            try {
                $reason = $this->blocked->reasonFor($originInfo->website);
            } catch (\PDOException $e) {
                $this->logDbFailure($e, null);
                $reason = null;
            }
            if ($reason !== null) {
                throw new ForbiddenException(
                    "This website ({$originInfo->website}) is blocked from the Liturgical Calendar API: {$reason}"
                );
            }
        }

        // 2. Only reads count; a secret key wins; no client key means nothing to do.
        $queryParams = $request->getQueryParams();
        $plainKey    = $queryParams['client_key'] ?? null;
        if (
            !in_array($method, ['GET', 'HEAD', 'POST'], true)
            || $request->getAttribute('api_key') !== null
            || !is_string($plainKey)
            || $plainKey === ''
        ) {
            return $handler->handle($request);
        }

        // 3. Look the key up.
        try {
            $keyRow = $this->keys->findActive($plainKey);
        } catch (\PDOException $e) {
            $this->logDbFailure($e, $plainKey);
            return $handler->handle($request);
        }
        if ($keyRow === null || ( $keyRow['environment'] === 'test' && $this->appEnv === 'production' )) {
            $this->logger?->info('Unknown, revoked or disallowed client key provided', [
                'key_prefix' => substr($plainKey, 0, self::KEY_PREFIX_LENGTH),
                'path'       => $request->getUri()->getPath(),
                'method'     => $method,
            ]);
            return $handler->handle($request);
        }

        // 4. No usable origin: anonymous. Non-public origin: key only.
        if ($originInfo === null) {
            return $handler->handle($request);
        }

        $clientKey = [
            'id'                => $keyRow['id'],
            'component'         => $keyRow['component'],
            'component_version' => $keyRow['component_version'],
        ];

        if (!$originInfo->isPublic) {
            return $handler->handle($request->withAttribute('client_key', $clientKey));
        }

        // 5. Public origin: find or register the installation.
        try {
            $installation = $this->installations->findOrRegister(
                $originInfo,
                $keyRow['id'],
                $keyRow['registration_cap_per_hour'] ?? $this->registrationCap
            );
        } catch (\PDOException $e) {
            $this->logDbFailure($e, $plainKey);
            return $handler->handle($request);
        }
        if ($installation === null) {
            $this->logger?->warning('Client key registration cap reached; serving request anonymously', [
                'key_prefix' => substr($plainKey, 0, self::KEY_PREFIX_LENGTH),
                'website'    => $originInfo->website,
            ]);
            return $handler->handle($request);
        }

        // The cache may be stale: the database row is authoritative.
        if ($installation['is_blocked']) {
            try {
                $reason = $this->installations->blockReason($originInfo->website);
                $this->blocked->invalidate();
            } catch (\PDOException $e) {
                $this->logDbFailure($e, $plainKey);
                $reason = null;
            }
            throw new ForbiddenException(
                "This website ({$originInfo->website}) is blocked from the Liturgical Calendar API: " . ( $reason ?? 'blocked' )
            );
        }

        if ($this->firstSightingThisMinute($installation['id'], $originInfo->origin, $keyRow['id'])) {
            try {
                $this->installations->touch($installation['id'], $originInfo, $keyRow['id']);
            } catch (\PDOException $e) {
                $this->logDbFailure($e, $plainKey);
            }
        }

        $request  = $request
            ->withAttribute('client_key', $clientKey)
            ->withAttribute('installation', [
                'id'     => $installation['id'],
                'host'   => $originInfo->website,
                'origin' => $originInfo->origin,
            ]);
        $response = $handler->handle($request);

        // Reached only when the downstream handler returns (a thrown 429 is not counted).
        $this->counters->addUsage($installation['id'], $keyRow['id'], new \DateTimeImmutable('now', new \DateTimeZone('UTC')));

        return $response;
    }

    /**
     * Whether to record the sighting in the database: false only while this minute's markers for both the website and the
     * origin hold the same key. The installation marker catches a key change made from another origin of the same website;
     * the origin marker makes sure each origin is recorded. A different key, even one seen a moment ago, is always recorded
     * and becomes both markers' value. Each value and its expiry are written in one command, so a marker never exists
     * without a TTL. Without a store, or when it errors, always true (the repository throttles to once a minute on its own).
     */
    private function firstSightingThisMinute(string $installationId, string $origin, string $clientKeyId): bool
    {
        if ($this->store === null) {
            return true;
        }
        $installationMarker = self::TOUCH_MARKER_PREFIX . $installationId;
        $originMarker       = $installationMarker . ':' . sha1($origin);
        try {
            if ($this->store->get($installationMarker) === $clientKeyId && $this->store->get($originMarker) === $clientKeyId) {
                return false;
            }
            $this->store->setEx($installationMarker, $clientKeyId, self::TOUCH_MARKER_TTL);
            $this->store->setEx($originMarker, $clientKeyId, self::TOUCH_MARKER_TTL);

            return true;
        } catch (KeyValueStoreException) {
            return true;
        }
    }

    /** Database failures fail open: log once per process (key prefix only) and serve the request anonymously. */
    private function logDbFailure(\PDOException $e, ?string $plainKey): void
    {
        if (self::$dbFailureLogged) {
            return;
        }
        self::$dbFailureLogged = true;
        $this->logger?->warning('Client key database lookup failed; failing open', [
            'key_prefix' => $plainKey !== null ? substr($plainKey, 0, self::KEY_PREFIX_LENGTH) : null,
            'error'      => $e->getMessage(),
        ]);
    }
}
