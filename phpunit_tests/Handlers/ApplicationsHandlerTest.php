<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Handlers\ApplicationsHandler;
use LiturgicalCalendar\Api\Http\Exception\ForbiddenException;
use LiturgicalCalendar\Api\Http\Exception\MethodNotAllowedException;
use LiturgicalCalendar\Api\Http\Exception\UnauthorizedException;
use LiturgicalCalendar\Api\Http\Exception\ValidationException;
use LiturgicalCalendar\Api\Repositories\ApiKeyRepository;
use LiturgicalCalendar\Api\Repositories\ApplicationRepository;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ApplicationsHandler::class)]
final class ApplicationsHandlerTest extends AbstractHandlerTestCase
{
    protected static bool $requiresDatabase = true;

    /** `API_KEY_DEFAULT_RATE_LIMIT` as the environment had it, so a developer's `.env` cannot move the cap under test. */
    private mixed $savedDefaultRateLimit = null;

    /** The same, as getenv() had it. */
    private string|false $savedProcessDefaultRateLimit = false;

    protected function setUp(): void
    {
        // Saved first: tearDown() restores it even when the parent skips the test.
        $this->savedDefaultRateLimit        = $_ENV['API_KEY_DEFAULT_RATE_LIMIT'] ?? null;
        $this->savedProcessDefaultRateLimit = getenv('API_KEY_DEFAULT_RATE_LIMIT');
        parent::setUp();
        // Unset in both places means the built-in 1000, which the cap tests below expect.
        unset($_ENV['API_KEY_DEFAULT_RATE_LIMIT']);
        putenv('API_KEY_DEFAULT_RATE_LIMIT');
    }

    protected function tearDown(): void
    {
        // tearDown() runs after a failed assertion too.
        if ($this->savedDefaultRateLimit === null) {
            unset($_ENV['API_KEY_DEFAULT_RATE_LIMIT']);
        } else {
            $_ENV['API_KEY_DEFAULT_RATE_LIMIT'] = $this->savedDefaultRateLimit;
        }
        putenv(
            $this->savedProcessDefaultRateLimit === false
                ? 'API_KEY_DEFAULT_RATE_LIMIT'
                : 'API_KEY_DEFAULT_RATE_LIMIT=' . $this->savedProcessDefaultRateLimit
        );
        parent::tearDown();
    }

    private function devUser(string $sub = 'dev-user-1'): array
    {
        return ['sub' => $sub, 'roles' => ['developer']];
    }

    public function testOptionsPreflightSucceeds(): void
    {
        $response = ( new ApplicationsHandler() )->handle(
            $this->requestFor('OPTIONS', '/applications', [
                'Origin'                        => 'https://app.example.test',
                'Access-Control-Request-Method' => 'GET',
            ])
        );
        self::assertSame(204, $response->getStatusCode());
    }

    public function testPutIsMethodNotAllowed(): void
    {
        $this->expectException(MethodNotAllowedException::class);
        ( new ApplicationsHandler() )->handle(
            $this->requestFor('PUT', '/applications', [])
                ->withAttribute('oidc_user', $this->devUser())
        );
    }

    public function testMissingOidcUserIsUnauthorized(): void
    {
        $this->expectException(UnauthorizedException::class);
        ( new ApplicationsHandler() )->handle($this->requestFor('GET', '/applications'));
    }

    public function testNonDeveloperIsForbidden(): void
    {
        $this->expectException(ForbiddenException::class);
        ( new ApplicationsHandler() )->handle(
            $this->requestFor('GET', '/applications')
                ->withAttribute('oidc_user', ['sub' => 'viewer', 'roles' => ['viewer']])
        );
    }

    public function testListReturnsOnlyUsersOwnApplications(): void
    {
        $repo = new ApplicationRepository(self::$pdo);
        $repo->create('dev-user-1', 'Mine');
        $repo->create('other-user', 'Theirs');

        $response = ( new ApplicationsHandler() )->handle(
            $this->requestFor('GET', '/applications')
                ->withAttribute('oidc_user', $this->devUser())
        );

        self::assertSame(200, $response->getStatusCode());
        $body = $this->decodeJsonBody($response);
        self::assertSame(1, $body['total']);
        self::assertSame('Mine', $body['applications'][0]['name']);
        self::assertArrayHasKey('uuid', $body['applications'][0]);
        self::assertSame(0, $body['applications'][0]['key_count']);
    }

    public function testCreateRequiresName(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('name is required');

        ( new ApplicationsHandler() )->handle(
            $this->requestFor('POST', '/applications', [], ['description' => 'no name'])
                ->withAttribute('oidc_user', $this->devUser())
        );
    }

    public function testCreateHappyPath(): void
    {
        $response = ( new ApplicationsHandler() )->handle(
            $this->requestFor('POST', '/applications', [], [
                'name'        => 'My App',
                'description' => 'desc',
                'website'     => 'https://example.test',
            ])->withAttribute('oidc_user', $this->devUser())
        );

        self::assertSame(201, $response->getStatusCode());
        $body = $this->decodeJsonBody($response);
        self::assertSame('My App', $body['application']['name']);
        self::assertSame('pending', $body['application']['status']);
    }

    public function testGetApplicationByUuidRequiresOwnership(): void
    {
        $repo = new ApplicationRepository(self::$pdo);
        $row  = $repo->create('other-user', 'Theirs');
        /** @var string $id */
        $id = $row['id'];

        // Handler differentiates "not yours" from "doesn't exist" by emitting
        // ForbiddenException when the row is found but owned by someone else.
        $this->expectException(ForbiddenException::class);
        ( new ApplicationsHandler() )->handle(
            $this->requestFor('GET', '/applications/' . $id)
                ->withAttribute('oidc_user', $this->devUser())
        );
    }

    public function testInvalidPathIsValidationError(): void
    {
        $this->expectException(ValidationException::class);
        ( new ApplicationsHandler() )->handle(
            $this->requestFor('GET', '/no-applications-here')
                ->withAttribute('oidc_user', $this->devUser())
        );
    }

    public function testListApiKeysForOwnedApprovedApp(): void
    {
        $appRepo = new ApplicationRepository(self::$pdo);
        $row     = $appRepo->create('dev-user-1', 'X');
        /** @var string $appId */
        $appId = $row['id'];
        $appRepo->approveApplication($appId, 'admin');

        $keyRepo = new ApiKeyRepository(self::$pdo);
        $keyRepo->generate($appId, 'k1');

        $response = ( new ApplicationsHandler() )->handle(
            $this->requestFor('GET', '/applications/' . $appId . '/keys')
                ->withAttribute('oidc_user', $this->devUser())
        );

        self::assertSame(200, $response->getStatusCode());
        $body = $this->decodeJsonBody($response);
        self::assertCount(1, $body['keys']);
        self::assertSame('k1', $body['keys'][0]['name']);
    }

    private function approvedAppId(): string
    {
        $appRepo = new ApplicationRepository(self::$pdo);
        $row     = $appRepo->create('dev-user-1', 'X');
        /** @var string $appId */
        $appId = $row['id'];
        $appRepo->approveApplication($appId, 'admin');

        return $appId;
    }

    /**
     * @param array<string, mixed> $body
     */
    private function createKey(string $appId, array $body): \Psr\Http\Message\ResponseInterface
    {
        return ( new ApplicationsHandler() )->handle(
            $this->requestFor('POST', '/applications/' . $appId . '/keys', [], $body)
                ->withAttribute('oidc_user', $this->devUser())
        );
    }

    public function testNewKeyWithoutALimitGets1000(): void
    {
        $response = $this->createKey($this->approvedAppId(), ['name' => 'k']);

        self::assertSame(201, $response->getStatusCode());
        self::assertSame(1000, $this->decodeJsonBody($response)['record']['rate_limit_per_hour']);
    }

    public function testDeveloperMayChooseUpToTheCap(): void
    {
        $response = $this->createKey($this->approvedAppId(), ['name' => 'k', 'rate_limit' => 1000]);

        self::assertSame(201, $response->getStatusCode());
        self::assertSame(1000, $this->decodeJsonBody($response)['record']['rate_limit_per_hour']);
    }

    /** The operator's ceiling holds when the worker exposes it only to getenv(). */
    public function testCapSetOnlyInTheProcessEnvironmentIsEnforced(): void
    {
        putenv('API_KEY_DEFAULT_RATE_LIMIT=250');

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('rate_limit may be at most 250; ask an administrator for more');
        $this->createKey($this->approvedAppId(), ['name' => 'k', 'rate_limit' => 1000]);
    }

    public function testDeveloperCannotExceedTheCap(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('rate_limit may be at most 1000; ask an administrator for more');
        $this->createKey($this->approvedAppId(), ['name' => 'k', 'rate_limit' => 1001]);
    }
}
