<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Http\Middleware;

use LiturgicalCalendar\Api\Http\Enum\KeyStatus;
use LiturgicalCalendar\Api\Http\Logs\LoggerFactory;
use LiturgicalCalendar\Api\Repositories\ApiKeyRepository;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;

/**
 * API Key Middleware for optional API key authentication.
 *
 * This middleware:
 * 1. Reads the secret key from the X-Api-Key header (the `api_key` query parameter was removed in v6 and is ignored)
 * 2. Validates the key if present
 * 3. Attaches the key's info (`api_key`) and what was concluded about it (`key_status`, see {@see KeyStatus}) to the request
 *
 * Does NOT require API key - just enhances requests that have one. A key that cannot be checked because the database is
 * down is `UNVERIFIABLE`, not `INVALID`, and the request is still passed on.
 * For endpoints that require authentication, use OidcAuthMiddleware instead.
 */
class ApiKeyMiddleware implements MiddlewareInterface
{
    private ApiKeyRepository $apiKeyRepo;
    private ?LoggerInterface $logger;

    /** Whether a database failure has been logged in this process. */
    private static bool $dbFailureLogged = false;

    /**
     * Create API key middleware.
     *
     * @param ApiKeyRepository $apiKeyRepo API key repository
     * @param LoggerInterface|null $logger Optional logger for invalid keys and database failures
     */
    public function __construct(
        ApiKeyRepository $apiKeyRepo,
        ?LoggerInterface $logger = null
    ) {
        $this->apiKeyRepo = $apiKeyRepo;
        $this->logger     = $logger;
    }

    /**
     * The middleware as the request pipeline builds it, with the `api_keys` log channel.
     */
    public static function fromEnv(?ApiKeyRepository $apiKeyRepo = null): self
    {
        return new self(
            $apiKeyRepo ?? new ApiKeyRepository(),
            LoggerFactory::create('api_keys', null, 30, false, true, false)
        );
    }

    /**
     * Process the request and validate API key if present.
     *
     * @param ServerRequestInterface $request Incoming request
     * @param RequestHandlerInterface $handler Next handler
     * @return ResponseInterface Response from next handler
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $apiKey = $request->getHeaderLine('X-Api-Key');

        if ($apiKey === '') {
            // No API key provided - continue without it
            return $handler->handle($request->withAttribute(KeyStatus::ATTRIBUTE, KeyStatus::NONE));
        }

        try {
            $keyInfo = $this->apiKeyRepo->validate($apiKey);
        } catch (\PDOException $e) {
            // A key that cannot be checked is not an invalid key: serve the request, saying so.
            if (!self::$dbFailureLogged) {
                self::$dbFailureLogged = true;
                $this->logger?->warning('API key database lookup failed; the key could not be verified', [
                    'error' => $e->getMessage(),
                ]);
            }
            return $handler->handle($request->withAttribute(KeyStatus::ATTRIBUTE, KeyStatus::UNVERIFIABLE));
        }

        if ($keyInfo === null) {
            // Invalid key - log for abuse detection and continue without authentication
            $this->logger?->info('Invalid API key provided', [
                'path'       => $request->getUri()->getPath(),
                'method'     => $request->getMethod(),
                'ip_address' => $this->getClientIp($request),
            ]);
            return $handler->handle($request->withAttribute(KeyStatus::ATTRIBUTE, KeyStatus::INVALID));
        }

        // PostgreSQL boolean columns surface as the strings 't'/'f' (or native bool depending on the
        // driver), so normalize strictly: only a true value marks the key as a trusted first-party
        // system key — a false-like 'f' must never be treated as system.
        $isSystem = ( $keyInfo['app_is_system'] ?? null ) === true || ( $keyInfo['app_is_system'] ?? null ) === 't';

        // Attach API key info to request
        $request = $request
            ->withAttribute(KeyStatus::ATTRIBUTE, KeyStatus::VALID)
            ->withAttribute('api_key', [
                'id'                  => $keyInfo['id'],
                'application_id'      => $keyInfo['application_id'],
                'app_uuid'            => $keyInfo['app_uuid'],
                'app_name'            => $keyInfo['app_name'],
                'owner_id'            => $keyInfo['zitadel_user_id'],
                'scope'               => $keyInfo['scope'],
                'rate_limit_per_hour' => $keyInfo['rate_limit_per_hour'],
                // First-party "system" applications (is_system=true, set only by the
                // mint-official-key admin script) yield trusted keys that future FGA
                // read-authorization MUST treat as ungated. See ApiKeyMiddleware::isSystem().
                'is_system'           => $isSystem,
            ]);

        return $handler->handle($request);
    }

    /**
     * Get client IP address from request.
     *
     * A value that is not an IP address (a forwarding header saying `unknown`, say) yields null.
     *
     * @param ServerRequestInterface $request The request
     * @return string|null Client IP or null
     */
    private function getClientIp(ServerRequestInterface $request): ?string
    {
        // Check for proxy headers first
        $forwardedFor = $request->getHeaderLine('X-Forwarded-For');
        if (!empty($forwardedFor)) {
            // Take first IP in comma-separated list
            $ips = array_map('trim', explode(',', $forwardedFor));
            return self::validIp($ips[0]);
        }

        $realIp = $request->getHeaderLine('X-Real-IP');
        if (!empty($realIp)) {
            return self::validIp(trim($realIp));
        }

        // Fall back to server params
        $serverParams = $request->getServerParams();
        $remoteAddr   = $serverParams['REMOTE_ADDR'] ?? null;
        return is_string($remoteAddr) ? self::validIp($remoteAddr) : null;
    }

    private static function validIp(string $candidate): ?string
    {
        return filter_var($candidate, FILTER_VALIDATE_IP) === false ? null : $candidate;
    }

    /**
     * Forget that a database failure was logged (tests only).
     */
    public static function resetLoggedState(): void
    {
        self::$dbFailureLogged = false;
    }

    /**
     * Check if request has a valid API key.
     *
     * @param ServerRequestInterface $request The request
     * @return bool True if request has valid API key
     */
    public static function hasValidKey(ServerRequestInterface $request): bool
    {
        return $request->getAttribute('api_key') !== null;
    }

    /**
     * Get the rate limit for the current request.
     *
     * Returns the API key's rate limit if authenticated, or default.
     *
     * @param ServerRequestInterface $request The request
     * @param int $default Default rate limit for unauthenticated requests
     * @return int Rate limit per hour
     */
    public static function getRateLimit(ServerRequestInterface $request, int $default = 100): int
    {
        /** @var array{rate_limit_per_hour?: int}|null $apiKey */
        $apiKey = $request->getAttribute('api_key');

        if (is_array($apiKey) && isset($apiKey['rate_limit_per_hour'])) {
            return $apiKey['rate_limit_per_hour'];
        }

        return $default;
    }

    /**
     * Get the API key scope for the current request.
     *
     * @param ServerRequestInterface $request The request
     * @return string|null Scope ('read' or 'write') or null if no API key
     */
    public static function getScope(ServerRequestInterface $request): ?string
    {
        /** @var array{scope?: string}|null $apiKey */
        $apiKey = $request->getAttribute('api_key');

        if (is_array($apiKey) && isset($apiKey['scope'])) {
            return $apiKey['scope'];
        }

        return null;
    }

    /**
     * Whether the current request is authenticated with a first-party "system" API key.
     *
     * System keys belong to an application flagged is_system=true, which is set ONLY by the
     * mint-official-key admin script — never by the user-facing application or access-request
     * flows. They are trusted first-party principals: when API read access is eventually gated
     * by OpenFGA, the FGA read-authorization middleware MUST bypass the per-resource check when
     * this returns true, and enforce it otherwise. Returns false for unauthenticated requests or
     * ordinary (non-system) keys.
     *
     * @param ServerRequestInterface $request The request
     * @return bool True if a valid system API key is present
     */
    public static function isSystem(ServerRequestInterface $request): bool
    {
        /** @var array{is_system?: bool}|null $apiKey */
        $apiKey = $request->getAttribute('api_key');

        return is_array($apiKey) && ( $apiKey['is_system'] ?? null ) === true;
    }
}
