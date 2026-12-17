<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Http\Middleware;

use LiturgicalCalendar\Api\Database\Connection;
use LiturgicalCalendar\Api\Http\Enum\KeyStatus;
use LiturgicalCalendar\Api\Http\Exception\ServiceUnavailableException;
use LiturgicalCalendar\Api\Http\Exception\UnauthorizedException;
use LiturgicalCalendar\Api\Router;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Requires a key on data requests when `REQUIRE_API_KEY` is on (#707).
 *
 * Decides on the {@see KeyStatus} the key middlewares recorded, so it must be piped after them and before the rate
 * limiter: a refused request must not use up the caller's allowance, nor be counted.
 *
 * With the switch on, a request is refused with `401` when its key is missing or was not accepted, except:
 * - a valid key, or one the database could not check (`UNVERIFIABLE`: an outage must not take every consumer down);
 * - a calendar subscription (the `subscription` attribute), where a missing or invalid key is ignored;
 * - `GET` and `HEAD` on `/schemas` without a key (JSON Schema tools fetch these addresses directly), though an invalid key is
 *   refused;
 * - `PUT`, `PATCH` and `DELETE` without a key on the routes the sign-in gate covers ({@see Router::SIGN_IN_WRITE_ROUTES}):
 *   the sign-in and permission checks that follow decide. A keyless write anywhere else follows the rules above;
 * - `OPTIONS` preflights.
 * With the switch on and no database configured, every request but a preflight is `503`: keys cannot be checked, and a
 * misconfigured release must be noticed rather than launch open.
 *
 * With the switch off every request passes. If `API_KEY_REQUIRED_FROM` is set, the answers to requests the switch would
 * refuse carry `Deprecation` and `Sunset` headers with that date.
 */
final class RequireKeyMiddleware implements MiddlewareInterface
{
    public const MISCONFIGURED = 'misconfigured';

    private const NO_KEY = 'This request needs an API key. Send a project key in the X-Api-Key header, or a client key in the client_key parameter '
        . 'from a web page. Calendar subscriptions (return_type=ICS) need no key.';

    private const NOT_ACCEPTED = 'This API key was not accepted: it is unknown, revoked or expired, or it is a client key used outside a web page.';

    /**
     * @param bool                    $required           Whether the switch is on
     * @param bool                    $databaseConfigured Whether a database is configured to check keys against
     * @param \DateTimeImmutable|null $requiredFrom       When the switch will be turned on, announced while it is off
     * @param string                  $route              The first path segment (`''` for the bare root)
     * @param string|null             $dashboardUrl       Where to get a key, quoted in refusals
     */
    public function __construct(
        private readonly bool $required,
        private readonly bool $databaseConfigured,
        private readonly ?\DateTimeImmutable $requiredFrom,
        private readonly string $route,
        private readonly ?string $dashboardUrl = null
    ) {
    }

    /** The middleware from `REQUIRE_API_KEY`, `API_KEY_REQUIRED_FROM`, `DEVELOPER_DASHBOARD_URL` and the database settings. */
    public static function fromEnv(string $route): self
    {
        $dashboardUrl = trim(self::env('DEVELOPER_DASHBOARD_URL') ?? '');

        return new self(
            self::requiredSetting() === true,
            Connection::isConfigured(),
            self::parseDate(self::env('API_KEY_REQUIRED_FROM')),
            $route,
            $dashboardUrl === '' ? null : $dashboardUrl
        );
    }

    /**
     * The switch as configured: `true`, `false`, or `misconfigured` for a value that is neither (which means off).
     * `true`, `1`, `yes` and `on` are on; unset, empty, `false`, `0`, `no` and `off` are off; case and surrounding spaces
     * are ignored.
     *
     * @return bool|'misconfigured'
     */
    public static function requiredSetting(): bool|string
    {
        $value = strtolower(trim(self::env('REQUIRE_API_KEY') ?? ''));

        return match ($value) {
            'true', '1', 'yes', 'on' => true,
            '', 'false', '0', 'no', 'off' => false,
            default                  => self::MISCONFIGURED,
        };
    }

    /**
     * `API_KEY_REQUIRED_FROM` as `YYYY-MM-DD`, null when unset, or `misconfigured` when it is not such a date (and is
     * then ignored).
     */
    public static function requiredFromSetting(): ?string
    {
        $raw = self::env('API_KEY_REQUIRED_FROM');
        if ($raw === null || trim($raw) === '') {
            return null;
        }
        $date = self::parseDate($raw);

        return $date === null ? self::MISCONFIGURED : $date->format('Y-m-d');
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $method = strtoupper($request->getMethod());
        if ($method === 'OPTIONS') {
            return $handler->handle($request);
        }

        if ($this->required && !$this->databaseConfigured) {
            throw new ServiceUnavailableException(
                'REQUIRE_API_KEY is on, but no database is configured (DB_HOST, DB_NAME, DB_USER or DB_PASSWORD is not set), so API keys cannot be checked.'
            );
        }

        $refusal = $this->refusal($request, $request->getMethod());
        if ($refusal === null) {
            return $handler->handle($request);
        }

        if ($this->required) {
            throw new UnauthorizedException(
                $this->dashboardUrl === null ? $refusal : $refusal . ' Get a key at ' . $this->dashboardUrl
            );
        }

        $response = $handler->handle($request);
        if ($this->requiredFrom === null) {
            return $response;
        }

        // RFC 9745 (`@` and Unix seconds) and RFC 8594 (an HTTP date): the date keys will be required from.
        return $response
            ->withHeader('Deprecation', '@' . $this->requiredFrom->getTimestamp())
            ->withHeader('Sunset', gmdate('D, d M Y H:i:s', $this->requiredFrom->getTimestamp()) . ' GMT');
    }

    /** The refusal text when the switch would refuse this request, null when it would pass. */
    private function refusal(ServerRequestInterface $request, string $method): ?string
    {
        $status = KeyStatus::of($request);

        return match (true) {
            $status === KeyStatus::VALID, $status === KeyStatus::UNVERIFIABLE => null,
            // Subscriptions need no key, and a bad one is ignored rather than breaking somebody's calendar.
            $request->getAttribute('subscription') === true => null,
            $status === KeyStatus::INVALID => self::NOT_ACCEPTED,
            // Signed-in writes carry a user instead: the sign-in and permission checks that follow decide. Exactly the
            // Router's gate: the same case-sensitive methods, on the same routes.
            in_array($method, ['PUT', 'PATCH', 'DELETE'], true) && in_array($this->route, Router::SIGN_IN_WRITE_ROUTES, true) => null,
            // JSON Schema tools fetch these addresses directly; only reads are open.
            $this->route === 'schemas' && in_array($method, ['GET', 'HEAD'], true) => null,
            default => self::NO_KEY,
        };
    }

    /** `YYYY-MM-DD` at 00:00 UTC; null when empty or not a real date in that form. */
    private static function parseDate(?string $raw): ?\DateTimeImmutable
    {
        $raw = trim($raw ?? '');
        if ($raw === '') {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $raw, new \DateTimeZone('UTC'));

        // The round trip rejects what createFromFormat() would roll over, such as 2027-02-30.
        return $date !== false && $date->format('Y-m-d') === $raw ? $date : null;
    }

    private static function env(string $name): ?string
    {
        $value = getenv($name);
        if ($value === false) {
            $value = $_ENV[$name] ?? null;
        }

        return is_string($value) ? $value : null;
    }
}
