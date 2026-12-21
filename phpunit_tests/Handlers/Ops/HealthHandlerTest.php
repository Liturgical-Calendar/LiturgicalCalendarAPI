<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers\Ops;

use LiturgicalCalendar\Api\Handlers\Ops\HealthHandler;
use LiturgicalCalendar\Api\Http\Exception\MethodNotAllowedException;
use LiturgicalCalendar\Tests\Handlers\AbstractHandlerTestCase;
use LiturgicalCalendar\Tests\Support\EnvIsolationTrait;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(HealthHandler::class)]
final class HealthHandlerTest extends AbstractHandlerTestCase
{
    use EnvIsolationTrait;

    /**
     * The endpoint hits openfga_outbox; we want the test DB so the count
     * branch in buildOutboxStats() is exercised.
     */
    protected static bool $requiresDatabase = true;

    public function testGetReturns200WithExpectedShape(): void
    {
        $response = ( new HealthHandler() )->handle(
            $this->requestFor('GET', '/health', [], [])
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/json; charset=utf-8', $response->getHeaderLine('Content-Type'));

        $body = $this->decodeJsonBody($response);
        self::assertSame('ok', $body['status']);
        self::assertSame('reachable', $body['database']);

        self::assertArrayHasKey('openfga_outbox', $body);
        $outbox = $body['openfga_outbox'];
        self::assertSame(0, $outbox['pending']);
        self::assertSame(0, $outbox['retrying']);
        self::assertSame(0, $outbox['succeeded']);
        self::assertSame(0, $outbox['failed_terminal']);
        self::assertSame(0, $outbox['oldest_pending_age_seconds']);
        self::assertArrayHasKey('consumer', $outbox);

        $consumer = $outbox['consumer'];
        self::assertArrayHasKey('redis_reachable', $consumer);
        self::assertIsBool($consumer['redis_reachable']);
        self::assertSame('litcal:reconcile-stream', $consumer['stream_name']);
        self::assertSame('reconciler', $consumer['group_name']);
        self::assertIsInt($consumer['pending_entries']);
        self::assertIsInt($consumer['oldest_pel_idle_seconds']);
    }

    public function testGetReportsWhetherRequestsCanBeCounted(): void
    {
        $body = $this->decodeJsonBody(( new HealthHandler() )->handle($this->requestFor('GET', '/health', [], [])));

        self::assertArrayHasKey('api_keys', $body);
        self::assertIsArray($body['api_keys']);
        self::assertContains($body['api_keys']['counting'] ?? null, ['ok', 'unavailable']);
        self::assertSame('ok', $body['status'], 'counting never changes the top-level status');
    }

    public function testCountingStatusProbesTheStore(): void
    {
        $store = new \LiturgicalCalendar\Tests\Support\InMemoryKeyValueStore();
        self::assertSame('ok', HealthHandler::countingStatusFor($store));

        $store->failCommand('exists');
        self::assertSame('unavailable', HealthHandler::countingStatusFor($store), 'a store that refuses commands cannot count');
        self::assertSame('unavailable', HealthHandler::countingStatusFor(null));
    }

    /**
     * `api_keys.required` and `required_from` say how the switch is configured, `misconfigured` for an unreadable value
     * (which leaves the switch off and the date ignored); an unreadable switch makes the status degraded, nothing else changes it.
     */
    public function testGetReportsTheKeyRequirement(): void
    {
        $cases = [
            [null, null, false, null],
            ['true', '2027-03-17', true, '2027-03-17'],
            [' Yes ', '', true, null],
            ['0', null, false, null],
            ['maybe', 'soon', 'misconfigured', 'misconfigured'],
            ['false', '2027-02-30', false, 'misconfigured'],
        ];

        foreach ($cases as [$switch, $date, $required, $requiredFrom]) {
            $body = $this->withKeyEnv(
                ['REQUIRE_API_KEY' => $switch, 'API_KEY_REQUIRED_FROM' => $date],
                fn (): array => $this->decodeJsonBody(( new HealthHandler() )->handle($this->requestFor('GET', '/health', [], [])))
            );

            $label = var_export([$switch, $date], true);
            self::assertIsArray($body['api_keys'] ?? null, $label);
            self::assertArrayHasKey('required', $body['api_keys'], $label);
            self::assertArrayHasKey('required_from', $body['api_keys'], $label);
            self::assertSame($required, $body['api_keys']['required'], $label);
            self::assertSame($requiredFrom, $body['api_keys']['required_from'], $label);
            self::assertSame($required === 'misconfigured' ? 'degraded' : 'ok', $body['status'], 'only an unreadable switch changes the top-level status');
        }
    }

    /**
     * The switch on with no database configured refuses every data request with 503, so /health, the deploy check, must
     * fail too rather than report a deployment that serves nothing as healthy. Off, no database stays a healthy state.
     */
    public function testSwitchOnWithoutADatabaseIsDegraded(): void
    {
        $dbVars = ['DB_HOST' => null, 'DB_PORT' => null, 'DB_NAME' => null, 'DB_USER' => null, 'DB_PASSWORD' => null];

        $on = $this->withKeyEnv(
            ['REQUIRE_API_KEY' => 'true'] + $dbVars,
            fn () => ( new HealthHandler() )->handle($this->requestFor('GET', '/health', [], []))
        );
        self::assertSame(503, $on->getStatusCode());
        $body = $this->decodeJsonBody($on);
        self::assertSame('degraded', $body['status']);
        self::assertSame('not_configured', $body['database']);
        self::assertTrue($body['api_keys']['required']);

        $off = $this->withKeyEnv(
            ['REQUIRE_API_KEY' => 'false'] + $dbVars,
            fn () => ( new HealthHandler() )->handle($this->requestFor('GET', '/health', [], []))
        );
        self::assertSame(200, $off->getStatusCode());
        self::assertSame('ok', $this->decodeJsonBody($off)['status']);
    }

    public function testMisconfiguredSwitchIsDegraded(): void
    {
        $response = $this->withKeyEnv(
            ['REQUIRE_API_KEY' => 'maybe'],
            fn () => ( new HealthHandler() )->handle($this->requestFor('GET', '/health', [], []))
        );
        self::assertSame(503, $response->getStatusCode());
        $body = $this->decodeJsonBody($response);
        self::assertSame('degraded', $body['status']);
        self::assertSame('misconfigured', $body['api_keys']['required']);
    }

    /**
     * Run `$fn` with the given variables set (null: unset) in `$_ENV` and the process environment, restoring both after.
     *
     * @template T
     * @param array<string, ?string> $vars
     * @param callable(): T          $fn
     * @return T
     */
    private function withKeyEnv(array $vars, callable $fn): mixed
    {
        $saved = [];
        foreach ($vars as $name => $value) {
            $saved[$name] = ['env' => $_ENV[$name] ?? null, 'getenv' => getenv($name)];
            if ($value === null) {
                unset($_ENV[$name]);
                putenv($name);
            } else {
                $_ENV[$name] = $value;
                putenv($name . '=' . $value);
            }
        }
        try {
            return $fn();
        } finally {
            foreach ($saved as $name => $previous) {
                if ($previous['env'] === null) {
                    unset($_ENV[$name]);
                } else {
                    $_ENV[$name] = $previous['env'];
                }
                putenv($previous['getenv'] === false ? $name : $name . '=' . $previous['getenv']);
            }
        }
    }

    /**
     * Both source-data blocks must actually reach the HTTP response.
     *
     * `Health::buildSourceDataWriteModeStatus()` and `buildSourceDataPublisherStatus()` have
     * their own unit tests, but those exercise the builders, not the wiring. A block that is
     * built and never surfaced is worse than one that is missing: the operator procedure for
     * registering the GitHub App ends with "confirm /health reports the publisher configured",
     * which would silently have nothing to confirm.
     */
    public function testGetSurfacesBothSourceDataBlocks(): void
    {
        $response = ( new HealthHandler() )->handle(
            $this->requestFor('GET', '/health', [], [])
        );

        $body = $this->decodeJsonBody($response);

        foreach (['source_data_writes', 'source_data_publisher'] as $block) {
            self::assertArrayHasKey($block, $body, $block . ' must be reachable over HTTP');
            self::assertIsArray($body[$block]);
            /** @var array<string, mixed> $status */
            $status = $body[$block];
            self::assertArrayHasKey('status', $status);
            self::assertContains($status['status'], ['ok', 'warning'], $block . ' reports an unexpected status');
            self::assertArrayHasKey('message', $status);
            self::assertIsString($status['message']);
            self::assertNotSame('', $status['message'], $block . ' must explain itself, not just flag a state');
        }
    }

    /**
     * The locale_readiness block must reach the HTTP response, and a `warning` in it must
     * NOT change the top-level status or the HTTP code.
     *
     * Both halves matter. A block that is built and never surfaced is worse than a missing
     * one — the promotion procedure ends with "confirm /health reports every official locale
     * ready", which would have nothing to confirm. And the non-escalation is the documented
     * contract for every nested block here (change-request runbook, "Read the nested block,
     * not the top level"): a future change that escalated it would start pulling instances
     * out of load-balancer pools over a content defect.
     */
    public function testGetSurfacesTheLocaleReadinessBlock(): void
    {
        $response = ( new HealthHandler() )->handle(
            $this->requestFor('GET', '/health', [], [])
        );

        $body = $this->decodeJsonBody($response);

        self::assertArrayHasKey('locale_readiness', $body, 'the block must be reachable over HTTP');
        /** @var array<string, mixed> $readiness */
        $readiness = $body['locale_readiness'];

        self::assertContains($readiness['status'], ['ok', 'warning']);
        self::assertIsString($readiness['message']);
        self::assertNotSame('', $readiness['message'], 'the block must explain itself, not just flag a state');
        self::assertIsArray($readiness['official']);
        self::assertNotEmpty($readiness['official']);
        self::assertIsArray($readiness['not_ready']);
        self::assertIsArray($readiness['advisories']);

        // Only the database probe may degrade the endpoint itself.
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('ok', $body['status']);
    }

    /**
     * The translations block tells a deploy whether the worker that answered has the catalogues on disk (#1227): true
     * or false, or null where the process start time cannot be read. A worker still holding the previous release's
     * catalogues is the normal state of a deploy until php-fpm reloads, so it never degrades the endpoint.
     */
    public function testGetSurfacesWhetherThisWorkersCataloguesAreCurrent(): void
    {
        $response = ( new HealthHandler() )->handle(
            $this->requestFor('GET', '/health', [], [])
        );

        $body = $this->decodeJsonBody($response);

        self::assertArrayHasKey('translations', $body);
        /** @var array<string, mixed> $translations */
        $translations = $body['translations'];
        self::assertArrayHasKey('worker_catalogue_current', $translations);
        self::assertContains($translations['worker_catalogue_current'], [true, false, null]);
        // In this test process the catalogues predate the process, so it reports them current.
        if (null !== $translations['worker_catalogue_current']) {
            self::assertTrue($translations['worker_catalogue_current']);
        }
    }

    /**
     * The wider_region_membership block must reach the HTTP response, and a `warning` in it
     * must NOT change the top-level status or the HTTP code — same non-escalation contract as
     * every other nested block here.
     */
    public function testGetSurfacesTheWiderRegionMembershipBlock(): void
    {
        $response = ( new HealthHandler() )->handle(
            $this->requestFor('GET', '/health', [], [])
        );

        $body = $this->decodeJsonBody($response);

        self::assertArrayHasKey('wider_region_membership', $body, 'the block must be reachable over HTTP');
        /** @var array<string, mixed> $membership */
        $membership = $body['wider_region_membership'];

        self::assertContains($membership['status'], ['ok', 'warning']);
        self::assertIsString($membership['message']);
        self::assertNotSame('', $membership['message'], 'the block must explain itself, not just flag a state');
        self::assertIsArray($membership['drift']);

        // Only the database probe may degrade the endpoint itself.
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('ok', $body['status']);
    }

    /**
     * The jobs block must reach the HTTP response, and its warnings (no supervisor runs in a test) must NOT
     * change the top-level status or the HTTP code.
     */
    public function testGetSurfacesTheJobsBlock(): void
    {
        $response = ( new HealthHandler() )->handle(
            $this->requestFor('GET', '/health', [], [])
        );

        $body = $this->decodeJsonBody($response);

        self::assertArrayHasKey('jobs', $body, 'the block must be reachable over HTTP');
        /** @var array<string, mixed> $jobs */
        $jobs = $body['jobs'];
        self::assertContains($jobs['status'], ['ok', 'warning', 'unavailable']);
        self::assertIsString($jobs['message']);
        self::assertIsArray($jobs['supervisor']);
        self::assertIsArray($jobs['jobs']);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('ok', $body['status']);
    }

    public function testGetReturnsNotConfiguredWhenDbEnvAbsent(): void
    {
        // Clear DB_* env vars so Connection::isConfigured() returns false.
        $response = $this->withoutEnv(
            ['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASSWORD'],
            fn() => ( new HealthHandler() )->handle(
                $this->requestFor('GET', '/health', [], [])
            )
        );

        $body = $this->decodeJsonBody($response);
        self::assertSame('ok', $body['status'], 'no DB configured is not a degraded state');
        self::assertSame('not_configured', $body['database']);
        // The outbox block still ships with zero counts (no DB to read).
        self::assertSame(0, $body['openfga_outbox']['pending']);
    }

    public function testPostReturns405(): void
    {
        $this->expectException(MethodNotAllowedException::class);

        ( new HealthHandler() )->handle(
            $this->requestFor('POST', '/health', [], [])
        );
    }
}
