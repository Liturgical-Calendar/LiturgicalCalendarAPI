<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Http;

use LiturgicalCalendar\Api\Database\Connection;
use LiturgicalCalendar\Api\Enum\Rite;
use LiturgicalCalendar\Api\Http\Enum\KeyStatus;
use LiturgicalCalendar\Api\Http\Logs\LoggerFactory;
use LiturgicalCalendar\Api\Http\Middleware\ApiKeyMiddleware;
use LiturgicalCalendar\Api\Http\Middleware\ApiKeyRateLimitMiddleware;
use LiturgicalCalendar\Api\Http\Middleware\CachedBlockedWebsiteMiddleware;
use LiturgicalCalendar\Api\Http\Middleware\ClientKeyMiddleware;
use LiturgicalCalendar\Api\Http\Middleware\ErrorHandlingMiddleware;
use LiturgicalCalendar\Api\Http\Middleware\RequireKeyMiddleware;
use LiturgicalCalendar\Api\Http\Middleware\UsageCountingMiddleware;
use LiturgicalCalendar\Api\Http\Middleware\AuthorizationMiddleware;
use LiturgicalCalendar\Api\Http\Middleware\OpenFgaAuthorizationMiddleware;
use LiturgicalCalendar\Api\Http\Server\MiddlewarePipeline;
use LiturgicalCalendar\Api\Repositories\ClientKeyRepository;
use LiturgicalCalendar\Api\Repositories\InstallationRepository;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Api\Services\ClientKeys\SiteOrigin;
use Monolog\Handler\TestHandler;
use Monolog\LogRecord;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use ReflectionClass;
use ReflectionMethod;

/**
 * Covers the temporale / decrees / missals branches in the private
 * Router::configureAuthorizationPipeline() method.
 *
 * We use reflection to:
 *   1. Instantiate Router without its constructor side-effects.
 *   2. Call the private method directly.
 *   3. Inspect the MiddlewarePipeline's internal middleware queue.
 *
 * Environment variables are set before each test and restored after so
 * that other tests are not polluted.
 */
#[CoversClass(Router::class)]
final class RouterPipelineTest extends TestCase
{
    /** @var array<string, string|false> */
    private array $savedEnv = [];

    /** Whether Router::$apiFilePath was initialized before our setUp(). */
    private bool $apiFilePathWasSet = false;

    private const ENV_VARS = [
        'ZITADEL_ISSUER'    => 'https://issuer.example',
        'ZITADEL_CLIENT_ID' => 'test-client-id',
        'OPENFGA_API_URL'   => 'http://fga.example',
        'OPENFGA_STORE_ID'  => '01ABC',
        'OPENFGA_MODEL_ID'  => '01DEF',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        // Save current values (getenv returns false when unset)
        foreach (array_keys(self::ENV_VARS) as $name) {
            $this->savedEnv[$name] = getenv($name);
        }

        // Inject fake values so isConfigured() / isOidcConfigured() return true
        // and fromEnv() constructs without throwing (just builds a Guzzle client object)
        foreach (self::ENV_VARS as $name => $value) {
            putenv("{$name}={$value}");
            $_ENV[$name] = $value;
        }

        // Router::$apiFilePath is a public static typed property set by the
        // Router constructor. configureAuthorizationPipeline() for the 'tests'
        // route instantiates TestScopeResolver(), which calls
        // JsonData::TESTS_FOLDER->path() → Router::$apiFilePath. We must
        // initialize it here so those tests don't throw on uninitialized static.
        $this->apiFilePathWasSet = isset(Router::$apiFilePath);
        if (!$this->apiFilePathWasSet) {
            Router::$apiFilePath = sys_get_temp_dir() . DIRECTORY_SEPARATOR;
        }

        // The pipelines built here must not touch the application's Redis: its blocked-website cache, rebuilt from the
        // test database, and its usage counters. Without Redis the key middlewares ask Postgres directly, and nothing
        // is counted. Restored by restoreKeyEnv().
        $this->setKeyEnv('REDIS_HOST', null);
        $this->setKeyEnv('REDIS_SOCKET', null);
    }

    protected function tearDown(): void
    {
        $this->restoreKeyEnv();

        foreach ($this->savedEnv as $name => $previous) {
            if ($previous === false) {
                putenv($name);             // unset the env var
                unset($_ENV[$name]);
            } else {
                putenv("{$name}={$previous}");
                $_ENV[$name] = $previous;
            }
        }

        // Router::$apiFilePath is a typed static property: PHP does not allow
        // unsetting typed statics, so we cannot restore it to the uninitialized
        // state if it was unset before setUp. Tests that need the real API file
        // path will set it themselves; none of the tests in this class depend on
        // the exact value, only on the property being initialized.

        parent::tearDown();
    }

    // ── helpers ──────────────────────────────────────────────────────────────

    /**
     * Build a Router instance without calling the constructor.
     *
     * @param \Psr\Http\Message\ServerRequestInterface|null $request
     *   When supplied, pre-initializes the private $request property so that
     *   configureAuthorizationPipeline() branches that call
     *   `$this->request->withAttribute()` do not throw on uninitialized property.
     */
    private function routerWithoutConstructor(
        ?\Psr\Http\Message\ServerRequestInterface $request = null
    ): Router {
        $rc     = new ReflectionClass(Router::class);
        $router = $rc->newInstanceWithoutConstructor();

        if ($request !== null) {
            $prop = $rc->getProperty('request');
            $prop->setValue($router, $request);
        }

        return $router;
    }

    /**
     * Build a MiddlewarePipeline with a no-op default handler.
     */
    private function emptyPipeline(): MiddlewarePipeline
    {
        $noop = new class () implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response(200);
            }
        };

        return new MiddlewarePipeline($noop);
    }

    /**
     * Call the private configureAuthorizationPipeline method via reflection.
     *
     * $rite and $testsRite mirror configureAuthorizationPipeline()'s own defaults
     * (Rite::ROMAN / null) so every existing 4-argument call site is unaffected;
     * only tests that care about the 'tests' route's tri-state rite need to pass
     * $testsRite explicitly.
     *
     * @param array<int, string> $pathParts
     */
    private function callConfigurePipeline(
        Router $router,
        MiddlewarePipeline $pipeline,
        string $route,
        array $pathParts,
        Rite $rite = Rite::ROMAN,
        ?Rite $testsRite = null
    ): void {
        $method = new ReflectionMethod(Router::class, 'configureAuthorizationPipeline');
        $method->invoke($router, $pipeline, $route, $pathParts, $rite, $testsRite);
    }

    /**
     * Extract the private middlewareQueue from a MiddlewarePipeline.
     *
     * @return list<object>
     */
    private function getQueue(MiddlewarePipeline $pipeline): array
    {
        $prop = ( new ReflectionClass(MiddlewarePipeline::class) )->getProperty('middlewareQueue');
        /** @var list<object> */
        return $prop->getValue($pipeline);
    }

    /**
     * Extract a named private property from an object via reflection.
     */
    private function getPrivateProp(object $obj, string $propName): mixed
    {
        $prop = ( new ReflectionClass($obj) )->getProperty($propName);
        return $prop->getValue($obj);
    }

    // ── tests: temporale ─────────────────────────────────────────────────────

    public function testTemporaleAddsCalendarEditorMiddleware(): void
    {
        $router   = $this->routerWithoutConstructor();
        $pipeline = $this->emptyPipeline();

        $this->callConfigurePipeline($router, $pipeline, 'temporale', []);

        $queue = $this->getQueue($pipeline);
        $types = array_map('get_class', $queue);

        self::assertContains(AuthorizationMiddleware::class, $types, 'Expected AuthorizationMiddleware in pipeline');
    }

    public function testTemporaleAddsOpenFgaMiddlewareForRiteCalendar(): void
    {
        $router   = $this->routerWithoutConstructor();
        $pipeline = $this->emptyPipeline();

        $this->callConfigurePipeline($router, $pipeline, 'temporale', []);

        $queue = $this->getQueue($pipeline);
        $fgaMw = null;
        foreach ($queue as $mw) {
            if ($mw instanceof OpenFgaAuthorizationMiddleware) {
                $fgaMw = $mw;
                break;
            }
        }

        self::assertNotNull($fgaMw, 'Expected OpenFgaAuthorizationMiddleware in pipeline for temporale');
        self::assertSame('rite_calendar', $this->getPrivateProp($fgaMw, 'objectType'));
        self::assertSame('roman/temporale', $this->getPrivateProp($fgaMw, 'fixedObjectId'));
    }

    /**
     * The rite parameter reaches the object id: the Router passes the `$rite` it was given to
     * forRiteCalendar() rather than hardcoding Rite::ROMAN, which is the whole point of the tier
     * (#955). Note that /temporale carries no rite segment today — extractRiteSegment() does not
     * list it — so in production the value is always Rite::default(); this drives the private
     * method directly to pin the wiring against a future rite-segmented route. Ambrosian
     * `temporale` is grantable although no write route consumes it yet — see
     * RiteCalendarObjectIds::FIXED_IDS.
     */
    public function testTemporalePassesTheGivenRiteIntoTheObjectId(): void
    {
        $router   = $this->routerWithoutConstructor();
        $pipeline = $this->emptyPipeline();

        $this->callConfigurePipeline($router, $pipeline, 'temporale', [], Rite::AMBROSIAN);

        $queue = $this->getQueue($pipeline);
        $fgaMw = null;
        foreach ($queue as $mw) {
            if ($mw instanceof OpenFgaAuthorizationMiddleware) {
                $fgaMw = $mw;
                break;
            }
        }

        self::assertNotNull($fgaMw, 'Expected OpenFgaAuthorizationMiddleware in pipeline for temporale');
        self::assertSame('rite_calendar', $this->getPrivateProp($fgaMw, 'objectType'));
        self::assertSame('ambrosian/temporale', $this->getPrivateProp($fgaMw, 'fixedObjectId'));
    }

    // ── tests: decrees ───────────────────────────────────────────────────────

    public function testDecreesAddsCalendarEditorMiddleware(): void
    {
        $router   = $this->routerWithoutConstructor();
        $pipeline = $this->emptyPipeline();

        $this->callConfigurePipeline($router, $pipeline, 'decrees', []);

        $queue = $this->getQueue($pipeline);
        $types = array_map('get_class', $queue);

        self::assertContains(AuthorizationMiddleware::class, $types, 'Expected AuthorizationMiddleware in pipeline');
    }

    public function testDecreesAddsOpenFgaMiddlewareForRiteCalendar(): void
    {
        $router   = $this->routerWithoutConstructor();
        $pipeline = $this->emptyPipeline();

        $this->callConfigurePipeline($router, $pipeline, 'decrees', []);

        $queue = $this->getQueue($pipeline);
        $fgaMw = null;
        foreach ($queue as $mw) {
            if ($mw instanceof OpenFgaAuthorizationMiddleware) {
                $fgaMw = $mw;
                break;
            }
        }

        self::assertNotNull($fgaMw, 'Expected OpenFgaAuthorizationMiddleware in pipeline for decrees');
        self::assertSame('rite_calendar', $this->getPrivateProp($fgaMw, 'objectType'));
        self::assertSame('roman/decrees', $this->getPrivateProp($fgaMw, 'fixedObjectId'));
    }

    // ── tests: missals ───────────────────────────────────────────────────────

    public function testMissalsAddsCalendarEditorMiddleware(): void
    {
        $router   = $this->routerWithoutConstructor();
        $pipeline = $this->emptyPipeline();

        // Pass an editio typica missal ID as the first path part
        $this->callConfigurePipeline($router, $pipeline, 'missals', ['EDITIO_TYPICA_2002']);

        $queue = $this->getQueue($pipeline);
        $types = array_map('get_class', $queue);

        self::assertContains(AuthorizationMiddleware::class, $types, 'Expected AuthorizationMiddleware in pipeline');
    }

    public function testMissalsAddsOpenFgaMiddlewareForEditioTypicaMissal(): void
    {
        $router   = $this->routerWithoutConstructor();
        $pipeline = $this->emptyPipeline();

        // EDITIO_TYPICA_2002 is an editio typica missal → rite_calendar object type, with a
        // rite-qualified id (issue #955). Missal ids are unique across rites, so the qualifier
        // disambiguates nothing here; it is carried so one rule covers the whole tier.
        $this->callConfigurePipeline($router, $pipeline, 'missals', ['EDITIO_TYPICA_2002']);

        $queue = $this->getQueue($pipeline);
        $fgaMw = null;
        foreach ($queue as $mw) {
            if ($mw instanceof OpenFgaAuthorizationMiddleware) {
                $fgaMw = $mw;
                break;
            }
        }

        self::assertNotNull($fgaMw, 'Expected OpenFgaAuthorizationMiddleware in pipeline for missals');
        self::assertSame('rite_calendar', $this->getPrivateProp($fgaMw, 'objectType'));
        self::assertSame('roman/EDITIO_TYPICA_2002', $this->getPrivateProp($fgaMw, 'fixedObjectId'));
    }

    // ── tests: /tests route ─────────────────────────────────────────────────

    public function testTestsRouteAddsTestEditorMiddleware(): void
    {
        $router   = $this->routerWithoutConstructor(new ServerRequest('PATCH', '/tests/roman/some-test'));
        $pipeline = $this->emptyPipeline();

        $this->callConfigurePipeline($router, $pipeline, 'tests', ['some-test']);

        $queue = $this->getQueue($pipeline);
        $types = array_map('get_class', $queue);

        self::assertContains(AuthorizationMiddleware::class, $types, 'Expected AuthorizationMiddleware in pipeline');
    }

    public function testTestsRouteAddsOpenFgaMiddlewareWithObjectResolver(): void
    {
        $router   = $this->routerWithoutConstructor(new ServerRequest('PATCH', '/tests/roman/some-test'));
        $pipeline = $this->emptyPipeline();

        $this->callConfigurePipeline($router, $pipeline, 'tests', ['some-test']);

        $queue = $this->getQueue($pipeline);
        $fgaMw = null;
        foreach ($queue as $mw) {
            if ($mw instanceof OpenFgaAuthorizationMiddleware) {
                $fgaMw = $mw;
                break;
            }
        }

        self::assertNotNull($fgaMw, 'Expected OpenFgaAuthorizationMiddleware in pipeline for /tests write');

        // forTestScopes() uses empty-string sentinels for objectType/resourceIdAttribute
        // because objectResolver is the real source of [type, id] at request time.
        self::assertSame('', $this->getPrivateProp($fgaMw, 'objectType'));
        self::assertNotNull(
            $this->getPrivateProp($fgaMw, 'objectResolver'),
            'objectResolver must be set by forTestScopes()'
        );
    }

    /**
     * The 'tests' branch sets both 'test_id' and 'test_rite' request attributes
     * before piping the FGA middleware. Deleting either the withAttribute() call
     * for 'test_rite' or dropping $testsRite at the route()-level call site would
     * leave this assertion (and only this assertion) failing — it is the one test
     * that observes the resulting request rather than just the pipeline queue.
     */
    public function testTestsRouteSetsTestRiteAttributeOnRequest(): void
    {
        $router   = $this->routerWithoutConstructor(new ServerRequest('PATCH', '/tests/ambrosian/some-test'));
        $pipeline = $this->emptyPipeline();

        $this->callConfigurePipeline($router, $pipeline, 'tests', ['some-test'], Rite::ROMAN, Rite::AMBROSIAN);

        $request = $this->getPrivateProp($router, 'request');
        self::assertInstanceOf(ServerRequestInterface::class, $request);
        self::assertSame('some-test', $request->getAttribute('test_id'));
        self::assertSame('ambrosian', $request->getAttribute('test_rite'));
    }

    /**
     * Issue #790: a PATCH that re-scopes a test must be authorized against BOTH the
     * stored scope (forTestScopes()) and the payload-derived target scope
     * (forTestScopePayloadTarget()). Piping only the first leaves the union check inert —
     * this test protects the wiring in configureAuthorizationPipeline() itself, which the
     * factory-level unit tests in OpenFgaAuthorizationMiddlewareTest cannot see since they
     * construct middleware instances directly rather than going through the Router.
     */
    public function testTestsRouteAddsBothFgaMiddlewareInstancesForTheUnionCheck(): void
    {
        $router   = $this->routerWithoutConstructor(new ServerRequest('PATCH', '/tests/roman/some-test'));
        $pipeline = $this->emptyPipeline();

        $this->callConfigurePipeline($router, $pipeline, 'tests', ['some-test']);

        $queue  = $this->getQueue($pipeline);
        $fgaMws = array_values(array_filter(
            $queue,
            static fn (object $mw): bool => $mw instanceof OpenFgaAuthorizationMiddleware
        ));

        self::assertCount(2, $fgaMws, 'Expected both forTestScopes() and forTestScopePayloadTarget() in the pipeline');

        // forTestScopePayloadTarget()'s relation map only defines PATCH, distinguishing it
        // from forTestScopes() (which also maps PUT and DELETE) — see each factory's
        // relationMap argument.
        self::assertSame(
            ['PATCH' => 'editor'],
            $this->getPrivateProp($fgaMws[1], 'relationMap'),
            'Second FGA middleware in the pipeline must be forTestScopePayloadTarget()'
        );
    }

    public function testTestsRouteWithoutPathPartSkipsFga(): void
    {
        // Without a path part (no test id) the fine-grained FGA middleware must not
        // be added — there is nothing to resolve a scope from.
        $router   = $this->routerWithoutConstructor();
        $pipeline = $this->emptyPipeline();

        $this->callConfigurePipeline($router, $pipeline, 'tests', []);

        $queue = $this->getQueue($pipeline);

        foreach ($queue as $mw) {
            self::assertNotInstanceOf(
                OpenFgaAuthorizationMiddleware::class,
                $mw,
                'No FGA middleware should be added when the test id is absent'
            );
        }
    }

    public function testMissalsWithoutIdUsesCalendarEditorAndSkipsFga(): void
    {
        $router   = $this->routerWithoutConstructor();
        $pipeline = $this->emptyPipeline();

        // Collection-level writes are no longer routed (PUT moved to /missals/{missal_id});
        // an id-less write is still role-gated but only ever reaches the handler's 405.
        $this->callConfigurePipeline($router, $pipeline, 'missals', []);

        $queue = $this->getQueue($pipeline);

        $authMw = null;
        foreach ($queue as $mw) {
            if ($mw instanceof AuthorizationMiddleware) {
                $authMw = $mw;
                break;
            }
        }
        self::assertNotNull($authMw, 'Expected an AuthorizationMiddleware for an id-less missals write');
        self::assertSame('calendar_editor', $this->getPrivateProp($authMw, 'requiredRole'));

        foreach ($queue as $mw) {
            self::assertNotInstanceOf(
                OpenFgaAuthorizationMiddleware::class,
                $mw,
                'No fine-grained FGA middleware should be added when the missal id is absent'
            );
        }
    }

    // ── keys: the requirement, and the branches without a database ───────────

    /** Of the form ClientKeyRepository::isWellFormed() accepts. */
    private const WELL_FORMED_CLIENT_KEY = 'litclient_live_0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef';

    private const MALFORMED_CLIENT_KEY = 'litclient_live_0123456789abcdef';

    /** @var array<string, array{env: mixed, getenv: string|false}> */
    private array $keyEnvSaved = [];

    private ?string $rateLimitDir = null;

    private function setKeyEnv(string $name, ?string $value): void
    {
        if (!array_key_exists($name, $this->keyEnvSaved)) {
            $this->keyEnvSaved[$name] = ['env' => $_ENV[$name] ?? null, 'getenv' => getenv($name)];
        }
        if ($value === null) {
            unset($_ENV[$name]);
            putenv($name);
            return;
        }
        $_ENV[$name] = $value;
        putenv($name . '=' . $value);
    }

    private function restoreKeyEnv(): void
    {
        foreach ($this->keyEnvSaved as $name => $saved) {
            if ($saved['env'] === null) {
                unset($_ENV[$name]);
            } else {
                $_ENV[$name] = $saved['env'];
            }
            putenv($saved['getenv'] === false ? $name : $name . '=' . $saved['getenv']);
        }
        $this->keyEnvSaved = [];
        if ($this->rateLimitDir !== null) {
            // RateLimiter nests its files in a subdirectory: remove the whole generated tree, and only that.
            if (is_dir($this->rateLimitDir) && str_starts_with(basename($this->rateLimitDir), 'litcal-router-pipeline-')) {
                $items = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($this->rateLimitDir, \FilesystemIterator::SKIP_DOTS),
                    \RecursiveIteratorIterator::CHILD_FIRST
                );
                foreach ($items as $item) {
                    $item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
                }
                rmdir($this->rateLimitDir);
            }
            $this->rateLimitDir = null;
        }
        Connection::close();
        self::resetKeyLogFlags();
    }

    private static function resetKeyLogFlags(): void
    {
        Router::resetKeyDatabaseFailureLogged();
        ClientKeyMiddleware::resetLoggedState();
        ApiKeyMiddleware::resetLoggedState();
    }

    /** A rate limit of its own for the test, in a fresh folder. */
    private function rateLimit(int $perHour): void
    {
        $this->rateLimitDir = sys_get_temp_dir() . '/litcal-router-pipeline-' . bin2hex(random_bytes(6));
        mkdir($this->rateLimitDir);
        $this->setKeyEnv('RATE_LIMIT_STORAGE_PATH', $this->rateLimitDir);
        $this->setKeyEnv('UNAUTHENTICATED_RATE_LIMIT', (string) $perHour);
    }

    /** Configured, but nothing listens: the key repositories fail to connect while the pipeline is built. */
    private function unreachableDatabase(): void
    {
        $this->setKeyEnv('DB_HOST', '127.0.0.1');
        $this->setKeyEnv('DB_PORT', '1');
        $this->setKeyEnv('DB_NAME', 'unreachable');
        $this->setKeyEnv('DB_USER', 'unreachable');
        $this->setKeyEnv('DB_PASSWORD', 'unreachable');
        Connection::close();
    }

    private function noDatabase(): void
    {
        foreach (['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASSWORD'] as $name) {
            $this->setKeyEnv($name, null);
        }
        Connection::close();
    }

    private function requireDatabase(): void
    {
        try {
            Connection::getInstance()->query('SELECT 1');
        } catch (\Throwable) {
            $this->markTestSkipped('The test database is not reachable');
        }
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, mixed>  $query
     */
    private static function publicRequest(string $method = 'GET', array $headers = [], array $query = [], string $ip = ''): ServerRequestInterface
    {
        $ip = $ip !== '' ? $ip : '203.0.113.' . random_int(1, 250);

        return ( new ServerRequest($method, 'http://localhost/calendar', $headers, null, '1.1', ['REMOTE_ADDR' => $ip]) )
            ->withQueryParams($query)
            ->withAttribute('subscription', false);
    }

    /**
     * Pipe what the Router pipes for a public route behind ErrorHandlingMiddleware, as the Router does, and handle the
     * request.
     *
     * @return array{response: ResponseInterface, queue: list<object>, seen: ?ServerRequestInterface}
     */
    private function runPublicRoute(ServerRequestInterface $request, string $route = 'calendar'): array
    {
        $router = $this->routerWithoutConstructor($request);
        $seen   = new class implements RequestHandlerInterface {
            public ?ServerRequestInterface $request = null;

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->request = $request;
                return new Response(200);
            }
        };

        $pipeline = new MiddlewarePipeline($seen);
        // Without the process-wide handlers, which only a real request needs.
        $pipeline->pipe(new ErrorHandlingMiddleware(new Psr17Factory(), false, ['https://listed.example'], null, true, false));
        ( new ReflectionMethod(Router::class, 'pipePublicRouteMiddlewares') )->invoke($router, $pipeline, $route);
        $routerRequest = ( new ReflectionClass(Router::class) )->getProperty('request')->getValue($router);
        self::assertInstanceOf(ServerRequestInterface::class, $routerRequest);
        // Read before handling: the pipeline consumes its queue as it runs.
        $queue = array_slice($this->getQueue($pipeline), 1);
        // As the Router does, the announcement goes on the final response, after error handling.
        $response = ( new ReflectionMethod(Router::class, 'withKeyAnnouncement') )->invoke($router, $pipeline->handle($routerRequest));
        self::assertInstanceOf(ResponseInterface::class, $response);

        return ['response' => $response, 'queue' => $queue, 'seen' => $seen->request];
    }

    /**
     * @param list<object> $queue
     * @return list<string>
     */
    private static function types(array $queue): array
    {
        return array_map(static fn (object $mw): string => $mw::class, $queue);
    }

    /** @return array<string, mixed> */
    private static function problem(ResponseInterface $response): array
    {
        $body = json_decode((string) $response->getBody(), true);
        self::assertIsArray($body);
        /** @var array<string, mixed> $body */
        return $body;
    }

    /**
     * The key repositories connect in their constructors, outside ErrorHandlingMiddleware: with the database
     * unreachable the request must still be served (under the anonymous limit), not fail with a 500. The status set in
     * their place is the one the middlewares would have set: `UNVERIFIABLE` only for a key they would have looked up.
     */
    public function testUnreachableDatabaseGivesTheVerdictTheMiddlewaresWould(): void
    {
        $this->unreachableDatabase();
        $this->rateLimit(1000);
        // Off, so that every verdict reaches the handler to be read, whatever the environment sets.
        $this->setKeyEnv('REQUIRE_API_KEY', 'false');
        $clientKey = ['client_key' => self::WELL_FORMED_CLIENT_KEY];
        $origin    = ['Origin' => 'https://parish.example.org'];

        $cases = [
            'secret key'                         => [self::publicRequest('GET', ['X-Api-Key' => 'litcal_test_x']), KeyStatus::UNVERIFIABLE],
            'secret key, empty'                  => [self::publicRequest('GET', ['X-Api-Key' => '']), KeyStatus::NONE],
            'client key, GET from a page'        => [self::publicRequest('GET', $origin, $clientKey), KeyStatus::UNVERIFIABLE],
            'client key, HEAD from a page'       => [self::publicRequest('HEAD', $origin, $clientKey), KeyStatus::UNVERIFIABLE],
            'client key, POST from a page'       => [self::publicRequest('POST', $origin, $clientKey), KeyStatus::UNVERIFIABLE],
            'client key, navigation'             => [self::publicRequest('GET', ['Sec-Fetch-Mode' => 'navigate', 'Sec-Fetch-Site' => 'none'], $clientKey), KeyStatus::UNVERIFIABLE],
            'client key, PUT'                    => [self::publicRequest('PUT', $origin, $clientKey), KeyStatus::NONE],
            'client key, not a browser'          => [self::publicRequest('GET', [], $clientKey), KeyStatus::INVALID],
            'client key, malformed, from a page' => [self::publicRequest('GET', $origin, ['client_key' => self::MALFORMED_CLIENT_KEY]), KeyStatus::INVALID],
            'client key, wrong environment tag'  => [self::publicRequest('GET', $origin, ['client_key' => 'litclient_prod_' . str_repeat('ab', 32)]), KeyStatus::INVALID],
            'client key, empty'                  => [self::publicRequest('GET', $origin, ['client_key' => '']), KeyStatus::NONE],
            'client key, an array'               => [self::publicRequest('GET', $origin, ['client_key' => ['x']]), KeyStatus::NONE],
            'secret key wins over a client key'  => [self::publicRequest('GET', ['X-Api-Key' => 'litcal_test_x'], $clientKey), KeyStatus::UNVERIFIABLE],
            'no key'                             => [self::publicRequest(), KeyStatus::NONE],
        ];

        foreach ($cases as $label => [$request, $expected]) {
            $run = $this->runPublicRoute($request);

            self::assertSame(
                [CachedBlockedWebsiteMiddleware::class, RequireKeyMiddleware::class, ApiKeyRateLimitMiddleware::class, UsageCountingMiddleware::class],
                self::types($run['queue']),
                'Only cached website blocking, the requirement, IP rate limiting and usage counting are kept'
            );
            self::assertSame(200, $run['response']->getStatusCode(), $label);
            self::assertNotNull($run['seen'], $label);
            self::assertSame($expected, KeyStatus::of($run['seen']), $label);
        }
    }

    public function testUnreachableDatabaseIsLoggedOncePerProcess(): void
    {
        $this->unreachableDatabase();
        $this->rateLimit(1000);
        self::resetKeyLogFlags();

        $logger  = LoggerFactory::create('api_keys', null, 30, false, true, false);
        $records = new TestHandler();
        $logger->pushHandler($records);
        try {
            $count = static fn (): int => count(array_filter(
                $records->getRecords(),
                static fn (LogRecord $r): bool => str_contains($r->message, 'API key database unreachable')
            ));

            $this->runPublicRoute(self::publicRequest('GET', [], ['client_key' => 'litclient_live_x']));
            $this->runPublicRoute(self::publicRequest('GET', ['X-Api-Key' => 'litcal_test_x']));
            $this->runPublicRoute(self::publicRequest());
            self::assertSame(1, $count(), 'Logged once, not once per request');

            Router::resetKeyDatabaseFailureLogged();
            $this->runPublicRoute(self::publicRequest());
            self::assertSame(2, $count(), 'Logged again once the flag is reset');
        } finally {
            $logger->popHandler();
        }
    }

    public function testUnreachableDatabaseWithTheSwitchOnRefusesOnlyRequestsWithoutAKey(): void
    {
        $this->unreachableDatabase();
        $this->rateLimit(1000);
        $this->setKeyEnv('REQUIRE_API_KEY', 'true');
        $origin = ['Origin' => 'https://parish.example.org'];

        self::assertSame(401, $this->runPublicRoute(self::publicRequest())['response']->getStatusCode());
        self::assertSame(
            200,
            $this->runPublicRoute(self::publicRequest('GET', ['X-Api-Key' => 'litcal_test_x']))['response']->getStatusCode(),
            'A key that cannot be checked is not an invalid key'
        );
        self::assertSame(
            200,
            $this->runPublicRoute(self::publicRequest('GET', $origin, ['client_key' => self::WELL_FORMED_CLIENT_KEY]))['response']->getStatusCode(),
            'A well-formed client key from a page cannot be checked either'
        );

        $malformed = $this->runPublicRoute(self::publicRequest('GET', $origin, ['client_key' => self::MALFORMED_CLIENT_KEY]))['response'];
        self::assertSame(401, $malformed->getStatusCode(), 'A malformed client key is invalid without asking the database');
        self::assertStringStartsWith('This API key was not accepted', (string) ( self::problem($malformed)['detail'] ?? '' ));
    }

    /**
     * A test client key is refused in production by its form alone, so both fallbacks (database unreachable, and no
     * database configured) mark it `INVALID`; a live key stays `UNVERIFIABLE`, and outside production so does a test key.
     */
    public function testTestKeyInProductionIsInvalidWithoutTheDatabase(): void
    {
        $this->rateLimit(1000);
        $this->setKeyEnv('REQUIRE_API_KEY', 'false');
        $origin  = ['Origin' => 'https://parish.example.org'];
        $testKey = 'litclient_test_' . str_repeat('ab', 32);

        foreach (['unreachable' => fn () => $this->unreachableDatabase(), 'not configured' => fn () => $this->noDatabase()] as $db => $setUpDatabase) {
            $setUpDatabase();
            foreach ([['production', $testKey, KeyStatus::INVALID], ['production', self::WELL_FORMED_CLIENT_KEY, KeyStatus::UNVERIFIABLE], ['development', $testKey, KeyStatus::UNVERIFIABLE]] as [$appEnv, $key, $expected]) {
                $this->setKeyEnv('APP_ENV', $appEnv);
                $run = $this->runPublicRoute(self::publicRequest('GET', $origin, ['client_key' => $key]));
                self::assertNotNull($run['seen'], $db);
                self::assertSame($expected, KeyStatus::of($run['seen']), $db . ', ' . $appEnv . ', ' . substr($key, 0, 15));
            }
        }

        // With the switch on during an outage, the test key is refused in production.
        $this->unreachableDatabase();
        $this->setKeyEnv('REQUIRE_API_KEY', 'true');
        $this->setKeyEnv('APP_ENV', 'production');
        $refused = $this->runPublicRoute(self::publicRequest('GET', $origin, ['client_key' => $testKey]))['response'];
        self::assertSame(401, $refused->getStatusCode());
        self::assertStringStartsWith('This API key was not accepted', (string) ( self::problem($refused)['detail'] ?? '' ));
        self::assertSame(200, $this->runPublicRoute(self::publicRequest('GET', $origin, ['client_key' => self::WELL_FORMED_CLIENT_KEY]))['response']->getStatusCode());
    }

    /**
     * Switched off with a date set, a request the switch would refuse announces the date even when the answer is a
     * 429 generated by the error handling after the limiter refused it; an accepted request does not.
     */
    public function testA429ForARequestTheSwitchWouldRefuseAnnouncesTheDate(): void
    {
        $this->unreachableDatabase();
        $this->rateLimit(1);
        $this->setKeyEnv('REQUIRE_API_KEY', 'false');
        $this->setKeyEnv('API_KEY_REQUIRED_FROM', '2027-03-17');
        $ip = '203.0.113.78';

        $first = $this->runPublicRoute(self::publicRequest('GET', [], [], $ip))['response'];
        self::assertSame(200, $first->getStatusCode());
        self::assertSame('@1805241600', $first->getHeaderLine('Deprecation'));

        $limited = $this->runPublicRoute(self::publicRequest('GET', [], [], $ip))['response'];
        self::assertSame(429, $limited->getStatusCode());
        self::assertSame('@1805241600', $limited->getHeaderLine('Deprecation'));
        self::assertSame('Wed, 17 Mar 2027 00:00:00 GMT', $limited->getHeaderLine('Sunset'));

        $keyed = self::publicRequest('GET', ['X-Api-Key' => 'litcal_test_x'], [], '203.0.113.79');
        self::assertSame(200, $this->runPublicRoute($keyed)['response']->getStatusCode());
        $keyedLimited = $this->runPublicRoute($keyed)['response'];
        self::assertSame(429, $keyedLimited->getStatusCode());
        self::assertFalse($keyedLimited->hasHeader('Deprecation'), 'A key the switch would accept is not told about it');
        self::assertFalse($keyedLimited->hasHeader('Sunset'));
    }

    public function testWithoutADatabaseTheSwitchAnswers503NamingDbHost(): void
    {
        $this->noDatabase();
        $this->rateLimit(1000);
        $this->setKeyEnv('REQUIRE_API_KEY', 'true');

        $run = $this->runPublicRoute(self::publicRequest('GET', ['X-Api-Key' => 'litcal_test_x']));
        self::assertSame(
            [RequireKeyMiddleware::class, ApiKeyRateLimitMiddleware::class, UsageCountingMiddleware::class],
            self::types($run['queue'])
        );
        self::assertSame(503, $run['response']->getStatusCode());
        self::assertSame('application/problem+json', $run['response']->getHeaderLine('Content-Type'));
        self::assertStringContainsString('DB_HOST', (string) ( self::problem($run['response'])['detail'] ?? '' ));

        self::assertSame(200, $this->runPublicRoute(self::publicRequest('OPTIONS'))['response']->getStatusCode(), 'Preflights pass');

        $this->setKeyEnv('REQUIRE_API_KEY', 'false');
        self::assertSame(200, $this->runPublicRoute(self::publicRequest())['response']->getStatusCode(), 'Switched off: served as before');
    }

    public function testRefusalIsProblemJsonReadableFromAnyPage(): void
    {
        $this->unreachableDatabase();
        $this->rateLimit(1000);
        $this->setKeyEnv('REQUIRE_API_KEY', 'true');

        foreach ([['Origin' => 'https://unlisted.example.org'], []] as $headers) {
            $response = $this->runPublicRoute(self::publicRequest('GET', $headers))['response'];

            self::assertSame(401, $response->getStatusCode());
            self::assertSame('application/problem+json', $response->getHeaderLine('Content-Type'));
            self::assertSame('*', $response->getHeaderLine('Access-Control-Allow-Origin'));
            self::assertFalse($response->hasHeader('Access-Control-Allow-Credentials'));
            self::assertStringStartsWith('This request needs an API key.', (string) ( self::problem($response)['detail'] ?? '' ));
        }
    }

    public function testRefusalDoesNotUseUpTheLimitAndIsNotCounted(): void
    {
        $this->unreachableDatabase();
        $this->rateLimit(1);
        $this->setKeyEnv('REQUIRE_API_KEY', 'true');
        $ip = '203.0.113.77';

        for ($i = 0; $i < 3; $i++) {
            $run = $this->runPublicRoute(self::publicRequest('GET', [], [], $ip));
            self::assertSame(401, $run['response']->getStatusCode(), 'Refused, never 429: refusals are not charged');
        }

        $keyed = self::publicRequest('GET', ['X-Api-Key' => 'litcal_test_x'], [], $ip);
        self::assertSame(200, $this->runPublicRoute($keyed)['response']->getStatusCode(), 'The one request allowed is still there');
        self::assertSame(429, $this->runPublicRoute($keyed)['response']->getStatusCode(), 'and is now used up');

        // Counting comes after the requirement, so a refusal never reaches it.
        $types = self::types($run['queue']);
        self::assertLessThan(array_search(UsageCountingMiddleware::class, $types, true), array_search(RequireKeyMiddleware::class, $types, true));
    }

    public function testRequirementSitsBetweenTheClientKeyAndTheLimiter(): void
    {
        $this->requireDatabase();
        $this->rateLimit(1000);

        $run = $this->runPublicRoute(self::publicRequest());

        self::assertSame(
            [
                ApiKeyMiddleware::class,
                ClientKeyMiddleware::class,
                RequireKeyMiddleware::class,
                ApiKeyRateLimitMiddleware::class,
                UsageCountingMiddleware::class,
            ],
            self::types($run['queue'])
        );
    }

    /**
     * With proxy headers trusted a caller can claim to be the loopback address, which the limiter exempts: it still
     * needs a key.
     */
    public function testClaimingToBeLoopbackDoesNotDispenseWithTheKey(): void
    {
        $this->requireDatabase();
        $this->rateLimit(1000);
        $this->setKeyEnv('REQUIRE_API_KEY', 'true');
        $this->setKeyEnv('TRUST_PROXY_HEADERS', 'true');

        $forwarded = self::publicRequest('GET', ['X-Forwarded-For' => '127.0.0.1'], [], '203.0.113.9');
        self::assertSame(401, $this->runPublicRoute($forwarded)['response']->getStatusCode());

        $loopback = self::publicRequest('GET', [], [], '127.0.0.1');
        self::assertSame(401, $this->runPublicRoute($loopback)['response']->getStatusCode());
    }

    /**
     * With keys required, a public read carrying a valid client key and an invalid project key is refused, and the
     * refusal is decided before the client key could register the website: no installation, no allowance used.
     */
    public function testARefusedRequestRegistersNoWebsite(): void
    {
        $this->requireDatabase();
        $this->rateLimit(1000);
        $this->setKeyEnv('REQUIRE_API_KEY', 'true');
        // The fixture is a test key, which production refuses by its form: pin the environment it is valid in.
        $this->setKeyEnv('APP_ENV', 'development');

        $host    = 'refused-pipeline-' . bin2hex(random_bytes(6)) . '.example.com';
        $db      = Connection::getInstance();
        $created = ( new ClientKeyRepository() )->generate('router-pipeline-test', '1.0.0', 'test', null, 'phpunit');
        $keyId   = (string) $created['record']['id'];
        $count   = static function () use ($db, $keyId): int {
            $stmt = $db->prepare('SELECT COUNT(*) FROM installations WHERE first_client_key_id = ?');
            $stmt->execute([$keyId]);
            return (int) $stmt->fetchColumn();
        };

        try {
            $request  = self::publicRequest('GET', ['Origin' => 'https://' . $host, 'X-Api-Key' => 'litcal_test_not-a-key'], ['client_key' => $created['key']]);
            $response = $this->runPublicRoute($request)['response'];

            self::assertSame(401, $response->getStatusCode());
            self::assertStringStartsWith('This API key was not accepted', (string) ( self::problem($response)['detail'] ?? '' ));
            self::assertSame(0, $count(), 'No website registered, so none of the hourly registration allowance is used');
            $stmt = $db->prepare('SELECT COUNT(*) FROM installations WHERE host = ?');
            $stmt->execute([$host]);
            self::assertSame(0, (int) $stmt->fetchColumn());

            // The same client key without the bad project key is served and registers the website.
            $served = self::publicRequest('GET', ['Origin' => 'https://' . $host], ['client_key' => $created['key']]);
            self::assertSame(200, $this->runPublicRoute($served)['response']->getStatusCode());
            self::assertSame(1, $count());
        } finally {
            $db->prepare('DELETE FROM installations WHERE first_client_key_id = ?')->execute([$keyId]);
            $db->prepare('DELETE FROM client_keys WHERE id = ?')->execute([$keyId]);
        }
    }

    public function testBlockedWebsiteStillGets403OnASubscription(): void
    {
        $this->requireDatabase();
        $this->rateLimit(1000);
        $this->setKeyEnv('REQUIRE_API_KEY', 'true');

        // Hosts of this run only: an existing row would be returned without being ours to block or to delete.
        $run            = bin2hex(random_bytes(6));
        $host           = 'blocked-pipeline-' . $run . '.example.com';
        $db             = Connection::getInstance();
        $repo           = new InstallationRepository($db);
        $created        = ( new ClientKeyRepository() )->generate('router-pipeline-test', '1.0.0', 'test', null, 'phpunit');
        $keyId          = (string) $created['record']['id'];
        $origin         = SiteOrigin::fromHeader('https://' . $host);
        $installationId = null;
        self::assertNotNull($origin);

        try {
            $installation = $repo->findOrRegister($origin, $keyId, 1000);
            self::assertNotNull($installation);
            self::assertTrue($installation['created'], 'The fixture must be a website this run registered');
            $installationId = $installation['id'];
            // Without Redis (see setUp()) the block is read from the database: there is no cache to invalidate.
            $repo->block($installationId, 'phpunit', 'pipeline-test-block');

            $subscription = static fn (string $from): ServerRequestInterface => self::publicRequest('GET', ['Origin' => $from], ['return_type' => 'ICS'])
                ->withAttribute('subscription', true);

            $blocked = $this->runPublicRoute($subscription('https://' . $host))['response'];
            self::assertSame(403, $blocked->getStatusCode());
            self::assertStringContainsString('pipeline-test-block', (string) ( self::problem($blocked)['detail'] ?? '' ));

            self::assertSame(
                200,
                $this->runPublicRoute($subscription('https://unblocked-pipeline-' . $run . '.example.com'))['response']->getStatusCode(),
                'The same subscription from a website that is not blocked needs no key'
            );
        } finally {
            if ($installationId !== null) {
                $db->prepare('DELETE FROM installations WHERE id = ?')->execute([$installationId]);
            }
            $db->prepare('DELETE FROM client_keys WHERE id = ?')->execute([$keyId]);
        }
    }
}
