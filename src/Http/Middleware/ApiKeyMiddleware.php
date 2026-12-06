<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Http\Middleware;

use LiturgicalCalendar\Api\Http\Logs\LoggerFactory;
use LiturgicalCalendar\Api\Repositories\ApiKeyRepository;
use LiturgicalCalendar\Api\Repositories\AuditLogRepository;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;

/**
 * API Key Middleware for optional API key authentication.
 *
 * This middleware:
 * 1. Checks for API key in X-Api-Key header or api_key query parameter
 * 2. Validates the key if present
 * 3. Attaches API key info to request attributes
 * 4. Logs usage for analytics
 *
 * Does NOT require API key - just enhances requests that have one.
 * For endpoints that require authentication, use OidcAuthMiddleware instead.
 */
class ApiKeyMiddleware implements MiddlewareInterface
{
    private ApiKeyRepository $apiKeyRepo;
    private ?AuditLogRepository $auditRepo;
    private ?LoggerInterface $logger;

    /** Whether a failed usage audit has been logged in this process. */
    private static bool $auditFailureLogged = false;

    /**
     * Create API key middleware.
     *
     * @param ApiKeyRepository $apiKeyRepo API key repository
     * @param AuditLogRepository|null $auditRepo Optional audit log repository
     * @param LoggerInterface|null $logger Optional logger for deprecation warnings
     */
    public function __construct(
        ApiKeyRepository $apiKeyRepo,
        ?AuditLogRepository $auditRepo = null,
        ?LoggerInterface $logger = null
    ) {
        $this->apiKeyRepo = $apiKeyRepo;
        $this->auditRepo  = $auditRepo;
        $this->logger     = $logger;
    }

    /**
     * The middleware as the request pipeline builds it, with the `api_keys` log channel,
     * so a failing usage audit is reported (once per process) rather than swallowed.
     */
    public static function fromEnv(
        ?ApiKeyRepository $apiKeyRepo = null,
        ?AuditLogRepository $auditRepo = null
    ): self {
        return new self(
            $apiKeyRepo ?? new ApiKeyRepository(),
            $auditRepo ?? new AuditLogRepository(),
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
        $apiKey = $this->extractApiKey($request);

        if ($apiKey === null) {
            // No API key provided - continue without it
            return $handler->handle($request);
        }

        $keyInfo = $this->apiKeyRepo->validate($apiKey);

        if ($keyInfo === null) {
            // Invalid key - log for abuse detection and continue without authentication
            $this->logger?->info('Invalid API key provided', [
                'path'       => $request->getUri()->getPath(),
                'method'     => $request->getMethod(),
                'ip_address' => $this->getClientIp($request),
            ]);
            return $handler->handle($request);
        }

        // PostgreSQL boolean columns surface as the strings 't'/'f' (or native bool depending on the
        // driver), so normalize strictly: only a true value marks the key as a trusted first-party
        // system key — a false-like 'f' must never be treated as system.
        $isSystem = ( $keyInfo['app_is_system'] ?? null ) === true || ( $keyInfo['app_is_system'] ?? null ) === 't';

        // Attach API key info to request
        $request = $request->withAttribute('api_key', [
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

        // Log API key usage (validate required fields exist)
        if (
            $this->auditRepo !== null
            && isset($keyInfo['id'], $keyInfo['application_id'], $keyInfo['app_uuid'], $keyInfo['app_name'], $keyInfo['zitadel_user_id'], $keyInfo['scope'], $keyInfo['rate_limit_per_hour'])
            && is_string($keyInfo['id'])
            && is_string($keyInfo['application_id'])
            && is_string($keyInfo['app_uuid'])
            && is_string($keyInfo['app_name'])
            && is_string($keyInfo['zitadel_user_id'])
            && is_string($keyInfo['scope'])
            && is_int($keyInfo['rate_limit_per_hour'])
        ) {
            $this->logUsage($request, [
                'id'                  => $keyInfo['id'],
                'application_id'      => $keyInfo['application_id'],
                'app_uuid'            => $keyInfo['app_uuid'],
                'app_name'            => $keyInfo['app_name'],
                'zitadel_user_id'     => $keyInfo['zitadel_user_id'],
                'scope'               => $keyInfo['scope'],
                'rate_limit_per_hour' => $keyInfo['rate_limit_per_hour'],
            ]);
        }

        return $handler->handle($request);
    }

    /**
     * Extract API key from request.
     *
     * Checks X-Api-Key header first, then api_key query parameter.
     *
     * @param ServerRequestInterface $request The request
     * @return string|null API key or null if not found
     */
    private function extractApiKey(ServerRequestInterface $request): ?string
    {
        // 1. Check X-Api-Key header (preferred)
        $headerKey = $request->getHeaderLine('X-Api-Key');
        if (!empty($headerKey)) {
            return $headerKey;
        }

        // 2. Check query parameter (fallback - deprecated)
        $queryParams = $request->getQueryParams();
        if (isset($queryParams['api_key']) && is_string($queryParams['api_key']) && !empty($queryParams['api_key'])) {
            // Log deprecation warning - query parameter API keys are less secure
            // as they may appear in server logs, browser history, and referrer headers
            if ($this->logger !== null) {
                $this->logger->warning(
                    'API key provided via query parameter (deprecated). ' .
                    'Use X-Api-Key header instead for improved security.',
                    [
                        'path'       => $request->getUri()->getPath(),
                        'method'     => $request->getMethod(),
                        'ip_address' => $this->getClientIp($request),
                    ]
                );
            }
            return $queryParams['api_key'];
        }

        return null;
    }

    /**
     * Log API key usage for analytics.
     *
     * @param ServerRequestInterface $request The request
     * @param array{id: string, application_id: string, app_uuid: string, app_name: string, zitadel_user_id: string, scope: string, rate_limit_per_hour: int} $keyInfo API key info
     */
    private function logUsage(ServerRequestInterface $request, array $keyInfo): void
    {
        if ($this->auditRepo === null) {
            return;
        }

        $ipAddress = $this->getClientIp($request);
        $userAgent = $request->getHeaderLine('User-Agent');

        // Usage auditing is analytics: it must never stop the request. A failed INSERT is logged once per process.
        try {
            $this->auditRepo->log(
                $keyInfo['zitadel_user_id'],
                'api_request',
                'api_key',
                (string) $keyInfo['id'],
                [
                    'method'   => $request->getMethod(),
                    'path'     => $request->getUri()->getPath(),
                    'app_name' => $keyInfo['app_name'],
                ],
                $ipAddress,
                $userAgent !== '' ? $userAgent : null,
                true
            );
        } catch (\Throwable $e) {
            if (!self::$auditFailureLogged) {
                self::$auditFailureLogged = true;
                $this->logger?->error('API key usage audit failed; requests are served without it', [
                    'exception' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * Get client IP address from request.
     *
     * A value that is not an IP address (a forwarding header saying `unknown`, say) yields null: it is recorded in the
     * INET column `audit_log.ip_address`, which would refuse it.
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
     * Forget that a usage-audit failure was logged (tests only).
     */
    public static function resetLoggedState(): void
    {
        self::$auditFailureLogged = false;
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
