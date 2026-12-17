<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Http;

use LiturgicalCalendar\Api\Database\Connection;
use LiturgicalCalendar\Api\Enum\Rite;
use LiturgicalCalendar\Api\Http\Enum\KeyStatus;
use LiturgicalCalendar\Api\Http\Middleware\ApiKeyRateLimitMiddleware;
use LiturgicalCalendar\Api\Http\Middleware\UsageCountingMiddleware;
use LiturgicalCalendar\Api\Http\Middleware\AuthorizationMiddleware;
use LiturgicalCalendar\Api\Http\Middleware\OpenFgaAuthorizationMiddleware;
use LiturgicalCalendar\Api\Http\Server\MiddlewarePipeline;
use LiturgicalCalendar\Api\Router;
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
    }

    protected function tearDown(): void
    {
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

    // ── keys: database down while the pipeline is built ──────────────────────

    /**
     * The key repositories connect in their constructors, outside ErrorHandlingMiddleware: with the database
     * unreachable the request must still be served (under the anonymous limit), not fail with a 500.
     */
    public function testUnreachableDatabaseStillServesReads(): void
    {
        $restoreLimits = $this->isolateRateLimits();
        $saved         = [];
        foreach (['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASSWORD'] as $name) {
            $saved[$name] = $_ENV[$name] ?? null;
        }
        $_ENV['DB_HOST']     = '127.0.0.1';
        $_ENV['DB_PORT']     = '1';
        $_ENV['DB_NAME']     = 'unreachable';
        $_ENV['DB_USER']     = 'unreachable';
        $_ENV['DB_PASSWORD'] = 'unreachable';
        Connection::close();

        try {
            foreach ([['X-Api-Key', 'litcal_test_x', KeyStatus::UNVERIFIABLE], [null, null, KeyStatus::NONE]] as [$header, $value, $expected]) {
                $request = new ServerRequest('GET', 'http://localhost/calendar', [], null, '1.1', ['REMOTE_ADDR' => '203.0.113.' . random_int(1, 250)]);
                if ($header !== null) {
                    $request = $request->withHeader($header, $value);
                }
                $router = $this->routerWithoutConstructor($request);

                $captured = new class implements RequestHandlerInterface {
                    public ?ServerRequestInterface $request = null;

                    public function handle(ServerRequestInterface $request): ResponseInterface
                    {
                        $this->request = $request;
                        return new Response(200);
                    }
                };
                $pipeline = new MiddlewarePipeline($captured);
                ( new ReflectionMethod(Router::class, 'pipeKeyMiddlewares') )->invoke($router, $pipeline, 'calendar');

                $queue = $this->getQueue($pipeline);
                self::assertCount(3, $queue, 'Cached website blocking, IP rate limiting and usage counting are kept');
                self::assertInstanceOf(\LiturgicalCalendar\Api\Http\Middleware\CachedBlockedWebsiteMiddleware::class, $queue[0]);
                self::assertInstanceOf(ApiKeyRateLimitMiddleware::class, $queue[1]);
                self::assertInstanceOf(UsageCountingMiddleware::class, $queue[2]);

                $routerRequest = ( new ReflectionClass(Router::class) )->getProperty('request')->getValue($router);
                self::assertInstanceOf(ServerRequestInterface::class, $routerRequest);
                $response = $pipeline->handle($routerRequest);
                self::assertSame(200, $response->getStatusCode());
                self::assertNotNull($captured->request);
                self::assertSame($expected, KeyStatus::of($captured->request));
            }
        } finally {
            foreach ($saved as $name => $value) {
                if ($value === null) {
                    unset($_ENV[$name]);
                } else {
                    $_ENV[$name] = $value;
                }
            }
            Connection::close();
            $restoreLimits();
        }
    }

    /**
     * Without a database no key can be checked: a request that carries one is `UNVERIFIABLE`, a keyless one `NONE`,
     * and in both cases IP rate limiting and usage counting stay in the pipeline.
     */
    public function testDatabaseFreePathMarksACarriedKeyUnverifiable(): void
    {
        $restoreLimits = $this->isolateRateLimits();

        try {
            $cases = [
                'header key' => [static fn (ServerRequest $r): ServerRequest => $r->withHeader('X-Api-Key', 'litcal_test_x'), KeyStatus::UNVERIFIABLE],
                'client key' => [static fn (ServerRequest $r): ServerRequest => $r->withQueryParams(['client_key' => 'abc']), KeyStatus::UNVERIFIABLE],
                'keyless'    => [static fn (ServerRequest $r): ServerRequest => $r, KeyStatus::NONE],
            ];
            foreach ($cases as $label => [$prepare, $expected]) {
                $request = $prepare(new ServerRequest('GET', 'http://localhost/calendar', [], null, '1.1', ['REMOTE_ADDR' => '203.0.113.' . random_int(1, 250)]));
                $router  = $this->routerWithoutConstructor($request);

                $captured = new class implements RequestHandlerInterface {
                    public ?ServerRequestInterface $request = null;

                    public function handle(ServerRequestInterface $request): ResponseInterface
                    {
                        $this->request = $request;
                        return new Response(200);
                    }
                };
                $pipeline = new MiddlewarePipeline($captured);
                ( new ReflectionMethod(Router::class, 'pipeDatabaseFreeKeyMiddlewares') )->invoke($router, $pipeline, 'calendar');

                $queue = $this->getQueue($pipeline);
                self::assertCount(2, $queue, $label);
                self::assertInstanceOf(ApiKeyRateLimitMiddleware::class, $queue[0]);
                self::assertInstanceOf(UsageCountingMiddleware::class, $queue[1]);

                $routerRequest = ( new ReflectionClass(Router::class) )->getProperty('request')->getValue($router);
                self::assertInstanceOf(ServerRequestInterface::class, $routerRequest);
                self::assertSame(200, $pipeline->handle($routerRequest)->getStatusCode(), $label);
                self::assertNotNull($captured->request);
                self::assertSame($expected, KeyStatus::of($captured->request), $label);
            }
        } finally {
            $restoreLimits();
        }
    }

    /**
     * Give the test its own rate-limit storage and a generous allowance, so earlier runs, other tests and a low
     * configured limit cannot throttle it. Returns the function that restores both `getenv()` and `$_ENV` and removes
     * the directory.
     *
     * @return \Closure(): void
     */
    private function isolateRateLimits(): \Closure
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'litcal-ratelimit-' . bin2hex(random_bytes(8));
        mkdir($dir, 0700, true);

        $previous = [];
        foreach (['RATE_LIMIT_STORAGE_PATH' => $dir, 'UNAUTHENTICATED_RATE_LIMIT' => '1000'] as $name => $value) {
            $previous[$name] = [getenv($name), $_ENV[$name] ?? null];
            putenv("{$name}={$value}");
            $_ENV[$name] = $value;
        }

        return static function () use ($previous, $dir): void {
            foreach ($previous as $name => [$env, $superglobal]) {
                if ($env === false) {
                    putenv($name);
                } else {
                    putenv("{$name}={$env}");
                }
                if ($superglobal === null) {
                    unset($_ENV[$name]);
                } else {
                    $_ENV[$name] = $superglobal;
                }
            }
            // RateLimiter nests its files in a subdirectory: remove the whole generated tree, and only that.
            if (is_dir($dir) && str_starts_with(basename($dir), 'litcal-ratelimit-')) {
                $items = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
                    \RecursiveIteratorIterator::CHILD_FIRST
                );
                foreach ($items as $item) {
                    $item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
                }
                rmdir($dir);
            }
        };
    }
}
