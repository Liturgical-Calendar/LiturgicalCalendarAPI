<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Http\Middleware;

use LiturgicalCalendar\Api\Http\Enum\KeyStatus;
use LiturgicalCalendar\Api\Http\Exception\ForbiddenException;
use LiturgicalCalendar\Api\Http\Logs\LoggerFactory;
use LiturgicalCalendar\Api\Repositories\ClientKeyRepository;
use LiturgicalCalendar\Api\Repositories\InstallationRepository;
use LiturgicalCalendar\Api\Services\ClientKeys\BlockedHostCache;
use LiturgicalCalendar\Api\Services\ClientKeys\BrowserSource;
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
 * Refuses requests from blocked websites (403, with or without a key), and for requests carrying a `client_key` query
 * parameter says whether the key is good: it must be an active key, sent from a browser (see {@see BrowserSource}).
 * Attaches the `client_key` request attribute, and for a public website the `installation` too, and records the verdict
 * in the `key_status` attribute ({@see KeyStatus}). A secret key (`api_key` attribute) wins, and a secret key's own
 * status is never overwritten.
 */
class ClientKeyMiddleware implements MiddlewareInterface
{
    private const KEY_PREFIX_LENGTH = 20;

    /** `SET NX EX` marker: while it exists the installation and origin were recorded as seen within the minute. */
    public const TOUCH_MARKER_PREFIX = 'litcal:client-touch:';
    private const TOUCH_MARKER_TTL   = 60;

    private static bool $dbFailureLogged = false;

    /**
     * @param SiteOrigin|null $ownSite The API's own website, for `same-origin` requests that carry no `Origin`
     * @param bool $keyRequired Whether `REQUIRE_API_KEY` is on: a request whose secret key was refused will then be
     *                          refused ({@see RequireKeyMiddleware}), so its client key is not processed (no website is
     *                          registered, no registration allowance is used)
     */
    public function __construct(
        private readonly ClientKeyRepository $keys,
        private readonly InstallationRepository $installations,
        private readonly BlockedHostCache $blocked,
        private readonly ClientKeyCounters $counters,
        private readonly string $appEnv,
        private readonly int $registrationCap = 200,
        private readonly ?LoggerInterface $logger = null,
        private readonly ?KeyValueStore $store = null,
        private readonly ?SiteOrigin $ownSite = null,
        private readonly bool $keyRequired = false
    ) {
    }

    /**
     * @param KeyValueStore|null $store The request's store (see {@see \LiturgicalCalendar\Api\Services\ClientKeys\RedisKeyValueStore::lazyFromEnv()}),
     *                                  shared with the rate limiter; null runs without Redis.
     */
    public static function fromEnv(?KeyValueStore $store = null): self
    {
        $appEnv = self::appEnvFromEnv();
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
            $store,
            self::ownSiteFromEnv(),
            RequireKeyMiddleware::requiredSetting() === true
        );
    }

    /** `APP_ENV`, or `''` when unset. */
    public static function appEnvFromEnv(): string
    {
        $appEnv = getenv('APP_ENV') ?: ( $_ENV['APP_ENV'] ?? '' );

        return is_string($appEnv) ? $appEnv : '';
    }

    /** Whether a key of this environment (`live` or `test`) may be used under this `APP_ENV`: test keys never in production. */
    public static function environmentAllowed(string $keyEnvironment, string $appEnv): bool
    {
        return !( $keyEnvironment === 'test' && $appEnv === 'production' );
    }

    /**
     * Whether a client key can be refused without the database: it is malformed, or it is a test key in production.
     * Also used by the Router's fallback when the database cannot be reached.
     */
    public static function refusedWithoutLookup(#[\SensitiveParameter] string $plainKey, string $appEnv): bool
    {
        $environment = ClientKeyRepository::environmentOf($plainKey);

        return $environment === null || !self::environmentAllowed($environment, $appEnv);
    }

    /** The API's own website from `API_PROTOCOL`, `API_HOST` and `API_PORT`; null when `API_HOST` is unset. */
    public static function ownSiteFromEnv(): ?SiteOrigin
    {
        $env = static function (string $name): string {
            $value = getenv($name) ?: ( $_ENV[$name] ?? '' );
            return is_string($value) ? $value : '';
        };

        $host = $env('API_HOST');
        if ($host === '') {
            return null;
        }
        $protocol = $env('API_PROTOCOL');
        $port     = $env('API_PORT');

        return SiteOrigin::fromHeader(
            ( $protocol !== '' ? $protocol : 'https' ) . '://' . $host . ( $port !== '' ? ':' . $port : '' )
        );
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $method = strtoupper($request->getMethod());
        $source = BrowserSource::of($request, $this->ownSite);
        $site   = $source->site;

        // 1. Blocked websites are refused with or without a key (preflights are never blocked).
        if ($site !== null && $site->isPublic && $method !== 'OPTIONS') {
            try {
                $reason = $this->blocked->reasonFor($site->website);
            } catch (\PDOException $e) {
                $this->logDbFailure($e, null);
                $reason = null;
            }
            if ($reason !== null) {
                throw new ForbiddenException(
                    "This website ({$site->website}) is blocked from the Liturgical Calendar API: {$reason}"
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

        // A secret key that was refused or could not be checked has already set the status, and keeps it.
        $secretStatus = KeyStatus::of($request);

        // With keys required, a refused secret key decides the request, which will be refused (a subscription excepted,
        // where an invalid key is ignored): the decision comes before any write, so the client key registers no website
        // and uses none of its registration allowance.
        if ($this->keyRequired && $secretStatus === KeyStatus::INVALID && $request->getAttribute('subscription') !== true) {
            return $handler->handle($request);
        }
        $withStatus = static fn(ServerRequestInterface $r, KeyStatus $status): ServerRequestInterface
            => $secretStatus === KeyStatus::NONE ? $r->withAttribute(KeyStatus::ATTRIBUTE, $status) : $r;

        // 3. A key from something that is not a browser is not accepted: the key is public, so a program could send it.
        if (!$source->isBrowser) {
            $this->logger?->info('Client key sent from a request that does not look like a browser', [
                'key_prefix' => substr($plainKey, 0, self::KEY_PREFIX_LENGTH),
                'path'       => $request->getUri()->getPath(),
                'method'     => $method,
            ]);
            return $handler->handle($withStatus($request, KeyStatus::INVALID));
        }

        // 4. A malformed key, or a test key in production, is refused without asking the database, so that an outage
        //    cannot turn it into an unverifiable one.
        if (self::refusedWithoutLookup($plainKey, $this->appEnv)) {
            $this->logger?->info('Unknown, revoked or disallowed client key provided', [
                'key_prefix' => substr($plainKey, 0, self::KEY_PREFIX_LENGTH),
                'path'       => $request->getUri()->getPath(),
                'method'     => $method,
            ]);
            return $handler->handle($withStatus($request, KeyStatus::INVALID));
        }

        // 5. Look the key up.
        try {
            $keyRow = $this->keys->findActive($plainKey);
        } catch (\PDOException $e) {
            $this->logDbFailure($e, $plainKey);
            return $handler->handle($withStatus($request, KeyStatus::UNVERIFIABLE));
        }
        if ($keyRow === null || !self::environmentAllowed($keyRow['environment'], $this->appEnv)) {
            $this->logger?->info('Unknown, revoked or disallowed client key provided', [
                'key_prefix' => substr($plainKey, 0, self::KEY_PREFIX_LENGTH),
                'path'       => $request->getUri()->getPath(),
                'method'     => $method,
            ]);
            return $handler->handle($withStatus($request, KeyStatus::INVALID));
        }

        $clientKey = [
            'id'                => $keyRow['id'],
            'component'         => $keyRow['component'],
            'component_version' => $keyRow['component_version'],
        ];
        $request   = $withStatus($request->withAttribute('client_key', $clientKey), KeyStatus::VALID);

        // 5. No website (a navigation) or a non-public one: the key only.
        if ($site === null || !$site->isPublic) {
            return $handler->handle($request);
        }

        // 6. Public website: find or register the installation. Failing to is no reason to refuse a valid key.
        try {
            $installation = $this->installations->findOrRegister(
                $site,
                $keyRow['id'],
                $keyRow['registration_cap_per_hour'] ?? $this->registrationCap
            );
        } catch (\PDOException $e) {
            $this->logDbFailure($e, $plainKey);
            return $handler->handle($request);
        }
        if ($installation === null) {
            $this->logger?->warning('Client key registration cap reached; serving request under the key without recording the website', [
                'key_prefix' => substr($plainKey, 0, self::KEY_PREFIX_LENGTH),
                'website'    => $site->website,
            ]);
            return $handler->handle($request);
        }

        // The cache may be stale: the database row is authoritative.
        if ($installation['is_blocked']) {
            try {
                $reason = $this->installations->blockReason($site->website);
                $this->blocked->invalidate();
            } catch (\PDOException $e) {
                $this->logDbFailure($e, $plainKey);
                $reason = null;
            }
            throw new ForbiddenException(
                "This website ({$site->website}) is blocked from the Liturgical Calendar API: " . ( $reason ?? 'blocked' )
            );
        }

        if ($this->firstSightingThisMinute($installation['id'], $site->origin, $keyRow['id'])) {
            try {
                $this->installations->touch($installation['id'], $site, $keyRow['id']);
            } catch (\PDOException $e) {
                $this->logDbFailure($e, $plainKey);
            }
        }

        $request  = $request->withAttribute('installation', [
            'id'     => $installation['id'],
            'host'   => $site->website,
            'origin' => $site->origin,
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

    /** Forget that a database failure was logged (tests only). */
    public static function resetLoggedState(): void
    {
        self::$dbFailureLogged = false;
    }

    /** Database failures fail open: log once per process (key prefix only) and serve the request. */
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
