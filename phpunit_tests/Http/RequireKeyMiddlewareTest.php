<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Http;

use LiturgicalCalendar\Api\Http\Enum\KeyStatus;
use LiturgicalCalendar\Api\Http\Exception\ServiceUnavailableException;
use LiturgicalCalendar\Api\Http\Exception\TooManyRequestsException;
use LiturgicalCalendar\Api\Http\Exception\UnauthorizedException;
use LiturgicalCalendar\Api\Http\Middleware\RequireKeyMiddleware;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

#[CoversClass(RequireKeyMiddleware::class)]
final class RequireKeyMiddlewareTest extends TestCase
{
    private const NO_KEY_TEXT = 'This request needs an API key. Send a project key in the X-Api-Key header, or a client key in the client_key parameter '
        . 'from a web page. Calendar subscriptions (return_type=ICS) need no key.';

    private const NOT_ACCEPTED_TEXT = 'This API key was not accepted: it is unknown, revoked or expired, or it is a client key used outside a web page.';

    private const DASHBOARD = 'https://litcal.example.org/developer';

    private const ENV_VARS = ['REQUIRE_API_KEY', 'API_KEY_REQUIRED_FROM', 'DEVELOPER_DASHBOARD_URL', 'DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASSWORD'];

    /** @var array<string, array{env: mixed, getenv: string|false}> */
    private array $savedEnv = [];

    protected function setUp(): void
    {
        foreach (self::ENV_VARS as $name) {
            $this->savedEnv[$name] = ['env' => $_ENV[$name] ?? null, 'getenv' => getenv($name)];
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->savedEnv as $name => $saved) {
            if ($saved['env'] === null) {
                unset($_ENV[$name]);
            } else {
                $_ENV[$name] = $saved['env'];
            }
            putenv($saved['getenv'] === false ? $name : $name . '=' . $saved['getenv']);
        }
    }

    private function setEnv(string $name, ?string $value): void
    {
        if ($value === null) {
            unset($_ENV[$name]);
            putenv($name);
            return;
        }
        $_ENV[$name] = $value;
        putenv($name . '=' . $value);
    }

    private function handler(): RequestHandlerInterface
    {
        return new class implements RequestHandlerInterface {
            public int $calls = 0;

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->calls++;
                return new Response(200);
            }
        };
    }

    private function request(string $method, string $path, KeyStatus $status, bool $subscription = false): ServerRequestInterface
    {
        return ( new ServerRequest($method, 'http://localhost/' . $path) )
            ->withAttribute(KeyStatus::ATTRIBUTE, $status)
            ->withAttribute('subscription', $subscription);
    }

    private static function middleware(
        bool $required,
        string $route,
        ?\DateTimeImmutable $requiredFrom = null,
        bool $databaseConfigured = true,
        ?string $dashboardUrl = null
    ): RequireKeyMiddleware {
        return new RequireKeyMiddleware($required, $databaseConfigured, $requiredFrom, $route, $dashboardUrl);
    }

    /**
     * The rows of the switch-on table: request, key status, subscription, and the expected refusal (null when it passes).
     *
     * @return array<string, array{string, string, string, KeyStatus, bool, ?string}>
     */
    public static function rows(): array
    {
        return [
            'GET calendar, no key'                 => ['GET', 'calendar', 'calendar', KeyStatus::NONE, false, self::NO_KEY_TEXT],
            'GET calendar, invalid key'            => ['GET', 'calendar', 'calendar', KeyStatus::INVALID, false, self::NOT_ACCEPTED_TEXT],
            'GET calendar, valid key'              => ['GET', 'calendar', 'calendar', KeyStatus::VALID, false, null],
            'GET calendar, unverifiable key'       => ['GET', 'calendar', 'calendar', KeyStatus::UNVERIFIABLE, false, null],
            'GET calendar, subscription, no key'   => ['GET', 'calendar', 'calendar', KeyStatus::NONE, true, null],
            'GET calendar, subscription, invalid'  => ['GET', 'calendar', 'calendar', KeyStatus::INVALID, true, null],
            'GET schemas, no key'                  => ['GET', 'schemas', 'schemas', KeyStatus::NONE, false, null],
            'GET schemas, invalid key'             => ['GET', 'schemas', 'schemas', KeyStatus::INVALID, false, self::NOT_ACCEPTED_TEXT],
            'POST calendar, no key'                => ['POST', 'calendar', 'calendar', KeyStatus::NONE, false, self::NO_KEY_TEXT],
            'PUT data, no key'                     => ['PUT', 'data', 'data', KeyStatus::NONE, false, null],
            'PATCH data, no key'                   => ['PATCH', 'data', 'data', KeyStatus::NONE, false, null],
            'DELETE data, no key'                  => ['DELETE', 'data', 'data', KeyStatus::NONE, false, null],
            'PUT data, invalid key'                => ['PUT', 'data', 'data', KeyStatus::INVALID, false, self::NOT_ACCEPTED_TEXT],
            'OPTIONS calendar, no key'             => ['OPTIONS', 'calendar', 'calendar', KeyStatus::NONE, false, null],
            'HEAD events, no key'                  => ['HEAD', 'events', 'events', KeyStatus::NONE, false, self::NO_KEY_TEXT],
            'GET the bare root (calendar), no key' => ['GET', '', '', KeyStatus::NONE, false, self::NO_KEY_TEXT],
            'put data (lowercase), no key'         => ['put', 'data', 'data', KeyStatus::NONE, false, self::NO_KEY_TEXT],
            'PUT calendar, no key'                 => ['PUT', 'calendar', 'calendar', KeyStatus::NONE, false, self::NO_KEY_TEXT],
            'DELETE schemas, no key'               => ['DELETE', 'schemas', 'schemas', KeyStatus::NONE, false, self::NO_KEY_TEXT],
            'PATCH tests, no key'                  => ['PATCH', 'tests', 'tests', KeyStatus::NONE, false, null],
            'PUT temporale, no key'                => ['PUT', 'temporale', 'temporale', KeyStatus::NONE, false, null],
            'DELETE missals, no key'               => ['DELETE', 'missals', 'missals', KeyStatus::NONE, false, null],
            'PATCH decrees, no key'                => ['PATCH', 'decrees', 'decrees', KeyStatus::NONE, false, null],
        ];
    }

    #[DataProvider('rows')]
    public function testSwitchOn(string $method, string $path, string $route, KeyStatus $status, bool $subscription, ?string $refusal): void
    {
        $handler = $this->handler();
        $request = $this->request($method, $path, $status, $subscription);

        if ($refusal === null) {
            $response = self::middleware(true, $route)->process($request, $handler);
            self::assertSame(200, $response->getStatusCode());
            self::assertSame(1, $handler->calls);
            return;
        }

        try {
            self::middleware(true, $route)->process($request, $handler);
            self::fail('Expected a 401');
        } catch (UnauthorizedException $e) {
            self::assertSame(401, $e->getStatus());
            self::assertSame($refusal, $e->getMessage(), 'Without DEVELOPER_DASHBOARD_URL there is no "Get a key" sentence');
            self::assertSame(0, $handler->calls);
        }
    }

    #[DataProvider('rows')]
    public function testSwitchOffPassesEveryRow(string $method, string $path, string $route, KeyStatus $status, bool $subscription, ?string $refusal): void
    {
        $handler  = $this->handler();
        $response = self::middleware(false, $route)->process($this->request($method, $path, $status, $subscription), $handler);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(1, $handler->calls);
        self::assertFalse($response->hasHeader('Deprecation'), 'No date set: no Deprecation header');
        self::assertFalse($response->hasHeader('Sunset'));
    }

    /**
     * With the switch off and a date set, exactly the answers that the switch would refuse announce it.
     */
    #[DataProvider('rows')]
    public function testSwitchOffWithADateAnnouncesItOnlyWhereItWouldRefuse(
        string $method,
        string $path,
        string $route,
        KeyStatus $status,
        bool $subscription,
        ?string $refusal
    ): void {
        $date     = new \DateTimeImmutable('2027-03-17T00:00:00+00:00');
        $response = self::middleware(false, $route, $date)->process($this->request($method, $path, $status, $subscription), $this->handler());

        self::assertSame(200, $response->getStatusCode());
        if ($refusal === null) {
            self::assertFalse($response->hasHeader('Deprecation'));
            self::assertFalse($response->hasHeader('Sunset'));
            return;
        }
        self::assertSame('@' . $date->getTimestamp(), $response->getHeaderLine('Deprecation'));
        self::assertSame('@1805241600', $response->getHeaderLine('Deprecation'));
        self::assertSame('Wed, 17 Mar 2027 00:00:00 GMT', $response->getHeaderLine('Sunset'));
    }

    public function testRefusalsLinkTheDeveloperDashboardWhenItIsConfigured(): void
    {
        $mw = self::middleware(true, 'calendar', null, true, self::DASHBOARD);

        foreach ([[KeyStatus::NONE, self::NO_KEY_TEXT], [KeyStatus::INVALID, self::NOT_ACCEPTED_TEXT]] as [$status, $text]) {
            try {
                $mw->process($this->request('GET', 'calendar', $status), $this->handler());
                self::fail('Expected a 401');
            } catch (UnauthorizedException $e) {
                self::assertSame($text . ' Get a key at ' . self::DASHBOARD, $e->getMessage());
            }
        }
    }

    /**
     * Switched on with no database to check keys against: a misconfigured release must be noticed, not launch open.
     *
     * @return array<string, array{string, string, KeyStatus, bool}>
     */
    public static function anyRequest(): array
    {
        return [
            'GET calendar, valid'        => ['GET', 'calendar', KeyStatus::VALID, false],
            'GET calendar, no key'       => ['GET', 'calendar', KeyStatus::NONE, false],
            'subscription'               => ['GET', 'calendar', KeyStatus::NONE, true],
            'GET schemas'                => ['GET', 'schemas', KeyStatus::NONE, false],
            'PUT data'                   => ['PUT', 'data', KeyStatus::NONE, false],
            'GET calendar, unverifiable' => ['GET', 'calendar', KeyStatus::UNVERIFIABLE, false],
        ];
    }

    #[DataProvider('anyRequest')]
    public function testSwitchOnWithoutADatabaseAnswers503NamingDbHost(string $method, string $route, KeyStatus $status, bool $subscription): void
    {
        $handler = $this->handler();
        try {
            self::middleware(true, $route, null, false)->process($this->request($method, $route, $status, $subscription), $handler);
            self::fail('Expected a 503');
        } catch (ServiceUnavailableException $e) {
            self::assertSame(503, $e->getStatus());
            self::assertStringContainsString('(DB_HOST, DB_NAME, DB_USER or DB_PASSWORD is not set)', $e->getMessage());
            self::assertSame(0, $handler->calls);
        }
    }

    public function testPreflightPassesWithoutADatabase(): void
    {
        $handler  = $this->handler();
        $response = self::middleware(true, 'calendar', null, false)->process($this->request('OPTIONS', 'calendar', KeyStatus::NONE), $handler);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(1, $handler->calls);
    }

    #[DataProvider('anyRequest')]
    public function testSwitchOffWithoutADatabasePasses(string $method, string $route, KeyStatus $status, bool $subscription): void
    {
        $response = self::middleware(false, $route, null, false)->process($this->request($method, $route, $status, $subscription), $this->handler());

        self::assertSame(200, $response->getStatusCode());
    }

    /**
     * @return array<string, array{?string, bool, bool}> raw value, whether it means on, whether it is misconfigured
     */
    public static function switchValues(): array
    {
        return [
            'true'         => ['true', true, false],
            'TRUE, padded' => [' TRUE ', true, false],
            '1'            => ['1', true, false],
            'yes'          => ['yes', true, false],
            'On'           => ['On', true, false],
            'unset'        => [null, false, false],
            'false'        => ['false', false, false],
            'FALSE'        => ['FALSE', false, false],
            '0'            => ['0', false, false],
            'empty'        => ['', false, false],
            'maybe'        => ['maybe', false, true],
            'off'          => ['off', false, false],
            'No'           => ['No', false, false],
        ];
    }

    #[DataProvider('switchValues')]
    public function testSwitchValues(?string $raw, bool $on, bool $misconfigured): void
    {
        $this->setEnv('REQUIRE_API_KEY', $raw);

        self::assertSame($misconfigured ? 'misconfigured' : $on, RequireKeyMiddleware::requiredSetting());

        // What fromEnv() builds behaves accordingly: on refuses a keyless read, off serves it.
        $mw = RequireKeyMiddleware::fromEnv('calendar');
        try {
            $response = $mw->process($this->request('GET', 'calendar', KeyStatus::NONE), $this->handler());
            self::assertFalse($on, 'The switch is off, so the keyless read is served');
            self::assertSame(200, $response->getStatusCode());
        } catch (UnauthorizedException | ServiceUnavailableException) {
            self::assertTrue($on, 'The switch is on, so the keyless read is refused');
        }
    }

    /**
     * @return array<string, array{?string, ?string}> raw value, what /health reports
     */
    public static function dateValues(): array
    {
        return [
            'unset'           => [null, null],
            'empty'           => ['', null],
            'a date'          => ['2027-03-17', '2027-03-17'],
            'a padded date'   => [' 2027-03-17 ', '2027-03-17'],
            'not a date'      => ['soon', 'misconfigured'],
            'impossible date' => ['2027-02-30', 'misconfigured'],
            'with a time'     => ['2027-03-17T12:00:00Z', 'misconfigured'],
            'day first'       => ['17/03/2027', 'misconfigured'],
        ];
    }

    #[DataProvider('dateValues')]
    public function testRequiredFromValues(?string $raw, ?string $reported): void
    {
        $this->setEnv('API_KEY_REQUIRED_FROM', $raw);
        $this->setEnv('REQUIRE_API_KEY', 'false');

        self::assertSame($reported, RequireKeyMiddleware::requiredFromSetting());

        // A malformed date is ignored: no headers are added.
        $response = RequireKeyMiddleware::fromEnv('calendar')->process($this->request('GET', 'calendar', KeyStatus::NONE), $this->handler());
        if ($reported === null || $reported === 'misconfigured') {
            self::assertFalse($response->hasHeader('Deprecation'));
            self::assertFalse($response->hasHeader('Sunset'));
        } else {
            self::assertSame('@' . ( new \DateTimeImmutable($reported . 'T00:00:00+00:00') )->getTimestamp(), $response->getHeaderLine('Deprecation'));
        }
    }

    public function testFromEnvReadsTheDashboardUrl(): void
    {
        // fromEnv() only asks whether a database is configured, so no connection is needed; without one the switch
        // would answer 503 before the dashboard link is ever written.
        foreach (['DB_HOST' => 'db.invalid', 'DB_NAME' => 'litcal', 'DB_USER' => 'litcal', 'DB_PASSWORD' => 'secret'] as $name => $value) {
            $this->setEnv($name, $value);
        }
        $this->setEnv('REQUIRE_API_KEY', 'true');
        $this->setEnv('DEVELOPER_DASHBOARD_URL', self::DASHBOARD);

        try {
            RequireKeyMiddleware::fromEnv('calendar')->process($this->request('GET', 'calendar', KeyStatus::NONE), $this->handler());
            self::fail('Expected a 401');
        } catch (UnauthorizedException $e) {
            self::assertStringEndsWith('Get a key at ' . self::DASHBOARD, $e->getMessage());
        }
    }

    /**
     * A request the switch would refuse that the limiter then refuses: the 429 is generated outside this middleware, by
     * the error handling, and must still announce the date. The Router passes the final response through
     * withAnnouncement().
     */
    public function testAnErrorGeneratedLaterStillGetsTheAnnouncement(): void
    {
        $date    = new \DateTimeImmutable('2027-03-17T00:00:00+00:00');
        $limiter = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                throw new TooManyRequestsException('Rate limit exceeded.', 60);
            }
        };

        $cases = [
            'no key'          => [KeyStatus::NONE, 'calendar', true],
            'refused key'     => [KeyStatus::INVALID, 'calendar', true],
            'accepted key'    => [KeyStatus::VALID, 'calendar', false],
            'unverifiable'    => [KeyStatus::UNVERIFIABLE, 'calendar', false],
            'exempt /schemas' => [KeyStatus::NONE, 'schemas', false],
        ];
        foreach ($cases as $label => [$status, $route, $announced]) {
            $mw = self::middleware(false, $route, $date);
            try {
                $mw->process($this->request('GET', $route, $status), $limiter);
                self::fail('The limiter throws');
            } catch (TooManyRequestsException) {
                $final = $mw->withAnnouncement(new Response(429));
            }
            self::assertSame($announced ? '@1805241600' : '', $final->getHeaderLine('Deprecation'), $label);
            self::assertSame($announced ? 'Wed, 17 Mar 2027 00:00:00 GMT' : '', $final->getHeaderLine('Sunset'), $label);
        }

        self::assertFalse(self::middleware(false, 'calendar', $date)->withAnnouncement(new Response(500))->hasHeader('Deprecation'), 'Nothing processed, nothing announced');
        $noDate = self::middleware(false, 'calendar');
        try {
            $noDate->process($this->request('GET', 'calendar', KeyStatus::NONE), $limiter);
        } catch (TooManyRequestsException) {
            self::assertFalse($noDate->withAnnouncement(new Response(429))->hasHeader('Deprecation'), 'No date, nothing to announce');
        }
    }
}
