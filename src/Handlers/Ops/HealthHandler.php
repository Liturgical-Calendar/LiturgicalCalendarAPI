<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Handlers\Ops;

use LiturgicalCalendar\Api\Database\Connection;
use LiturgicalCalendar\Api\Handlers\AbstractHandler;
use LiturgicalCalendar\Api\Health;
use LiturgicalCalendar\Api\Http\Enum\RequestMethod;
use LiturgicalCalendar\Api\Http\Middleware\RequireKeyMiddleware;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Api\Services\ClientKeys\KeyValueStore;
use LiturgicalCalendar\Api\Services\ClientKeys\RedisKeyValueStore;
use LiturgicalCalendar\Api\Services\EngineCache\WorkerCatalogue;
use LiturgicalCalendar\Api\Services\Jobs\JobsHealth;
use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * HTTP GET /health
 *
 * Returns a JSON object summarising the operational health of the API,
 * including the openfga_outbox block for observability of the async
 * OpenFGA reconciliation subsystem, a source_data_writes block reporting
 * whether this deployment writes source-data edits to disk or records them
 * as change requests — see {@see \LiturgicalCalendar\Api\Services\SourceData\SourceDataWriteMode}
 * — and a source_data_publisher block reporting whether the phase-2 GitHub App publisher
 * that turns approved change requests into commits can actually run — see
 * {@see \LiturgicalCalendar\Api\Services\SourceData\SourceDataPublisher::isConfigured()},
 * and a locale_readiness block reporting whether every locale this deployment declares
 * officially supported still has the resources that promise requires — see
 * {@see \LiturgicalCalendar\Api\Services\Locale\LocaleReadinessChecker}, and a
 * wider_region_membership block reporting whether every national calendar's declared wider
 * regions actually exist and list that nation back — see
 * {@see \LiturgicalCalendar\Api\Health::buildWiderRegionMembershipStatus()}, and a jobs block
 * reporting whether the job runner's supervisor is running and every background job is running on
 * schedule — see {@see JobsHealth}, and an api_keys block whose `counting` says whether answered requests can be
 * counted (`unavailable` when Redis is not configured, not reachable or refuses commands), and whose `required` and
 * `required_from` report `REQUIRE_API_KEY` and `API_KEY_REQUIRED_FROM` (`misconfigured` for a value that cannot be read)
 * — see {@see RequireKeyMiddleware}.
 *
 * Each of those blocks carries its own nested `status`, and a nested `warning` deliberately
 * does NOT degrade the top-level `status` or the HTTP status code: only an unreachable
 * database does that, or `REQUIRE_API_KEY` switched on with no database configured, which
 * refuses every data request. Monitoring wanting the content-level signals must parse the nested
 * fields.
 *
 * This endpoint is unauthenticated and publicly accessible so that
 * monitoring infrastructure (load-balancers, uptime checks, etc.) can
 * poll it without credentials. It is GET-only — non-GET requests get a
 * 405 from validateRequestMethod().
 */
final class HealthHandler extends AbstractHandler
{
    public function __construct()
    {
        parent::__construct();
        // GET-only; any other verb is a 405. The default allowed-methods
        // list is permissive (all verbs); restrict it here so monitoring
        // clients get a stable contract.
        $this->allowedRequestMethods = [RequestMethod::GET];
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $this->validateRequestMethod($request);

        // Active DB probe: if PG is configured, run a 1-row SELECT to
        // verify we can actually reach it. Without this the endpoint's
        // "database" field would always read "configured" even when PG is
        // down, masking outages from monitoring infrastructure.
        $dbStatus = 'not_configured';
        $overall  = 'ok';
        if (Connection::isConfigured()) {
            try {
                $pdo = Connection::getInstance();
                $pdo->query('SELECT 1');
                $dbStatus = 'reachable';
            } catch (\Throwable) {
                $dbStatus = 'unreachable';
                $overall  = 'degraded';
            }
        }

        // REQUIRE_API_KEY on with no database answers every data request with 503: the deploy check must see it.
        $required = RequireKeyMiddleware::requiredSetting();
        if ($required === true && $dbStatus === 'not_configured') {
            $overall = 'degraded';
        }
        // An unreadable switch leaves the data open by accident: a release that meant to close it must be noticed.
        if ($required === RequireKeyMiddleware::MISCONFIGURED) {
            $overall = 'degraded';
        }

        $outbox = Health::buildOutboxStats();
        $result = [
            'status'                  => $overall,
            'database'                => $dbStatus,
            'openfga_outbox'          => $outbox,
            'source_data_writes'      => Health::buildSourceDataWriteModeStatus(),
            'source_data_publisher'   => Health::buildSourceDataPublisherStatus(),
            'locale_readiness'        => Health::buildLocaleReadinessStatus(),
            'wider_region_membership' => Health::buildWiderRegionMembershipStatus(),
            'jobs'                    => JobsHealth::build(),
            // Whether the worker that answered translates with the catalogues on disk: a deploy polls this after it
            // signals the php-fpm reload (#1227). Never degrades the endpoint: false is every deploy's normal state
            // until the reload.
            'translations'            => [
                'worker_catalogue_current' => WorkerCatalogue::current(Router::$apiFilePath),
            ],
            'api_keys'                => [
                'counting'      => self::countingStatus(),
                'required'      => $required,
                'required_from' => RequireKeyMiddleware::requiredFromSetting(),
            ],
        ];

        $body = json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($body === false) {
            $body = '{"status":"error","message":"Failed to encode health response"}';
        }

        // 503 on degraded so load balancers / uptime checks fail fast.
        $statusCode = $overall === 'ok' ? 200 : 503;

        return new Response(
            $statusCode,
            ['Content-Type' => 'application/json; charset=utf-8'],
            $body
        );
    }

    /** `ok` when Redis, where answered requests are counted, is configured and accepts commands; never affects the overall status. */
    private static function countingStatus(): string
    {
        return self::countingStatusFor(RedisKeyValueStore::lazyFromEnv());
    }

    /**
     * Connecting is not enough: Redis that demands a password refuses every command without one, so the store is
     * asked a cheap question (EXISTS on a key that is never written), within the request store's short timeouts.
     */
    public static function countingStatusFor(?KeyValueStore $store): string
    {
        if ($store === null) {
            return 'unavailable';
        }
        try {
            $store->exists('litcal:health:probe');
        } catch (\Throwable) {
            return 'unavailable';
        }

        return 'ok';
    }
}
