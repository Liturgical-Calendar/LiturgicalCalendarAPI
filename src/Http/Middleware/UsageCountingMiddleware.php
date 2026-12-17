<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Http\Middleware;

use LiturgicalCalendar\Api\Services\Usage\UsageCounters;
use LiturgicalCalendar\Api\Services\Usage\UsageSource;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Counts each answered request (status below 400) by day, caller kind, credential and route, for the public usage
 * statistics. A request refused with an error, one that raises an exception, and a CORS preflight are not counted.
 *
 * The caller kind comes from the attributes the key middlewares set, in this order: an API key (`project`, or
 * `system` when it is the project's own), a client key (`client`), a calendar subscription (`subscription`), else
 * `anonymous`. Only the key's UUID is kept as the credential; nothing identifying the caller is recorded.
 *
 * Must be piped after the key middlewares and the rate limiter.
 */
final class UsageCountingMiddleware implements MiddlewareInterface
{
    /** @var \Closure(): \DateTimeImmutable */
    private \Closure $clock;

    /**
     * @param string                                $route The route name: the first path segment, `calendar` for none, `calendars` for `metadata`.
     * @param (\Closure(): \DateTimeImmutable)|null $clock Time source (default: now, UTC)
     */
    public function __construct(private readonly UsageCounters $counters, private readonly string $route, ?\Closure $clock = null)
    {
        $this->clock = $clock ?? static fn (): \DateTimeImmutable => new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    /** The route name counted for the first path segment as the Router computes it. */
    public static function routeName(?string $firstSegment): string
    {
        return match ($firstSegment) {
            null, '' => 'calendar',
            'metadata' => 'calendars',
            default => $firstSegment,
        };
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);

        if ($response->getStatusCode() < 400 && strtoupper($request->getMethod()) !== 'OPTIONS') {
            [$source, $credentialId] = $this->caller($request);
            $this->counters->add($source, $credentialId, $this->route, ( $this->clock )());
        }

        return $response;
    }

    /** @return array{UsageSource, string} */
    private function caller(ServerRequestInterface $request): array
    {
        $apiKey = $request->getAttribute('api_key');
        if (is_array($apiKey) && is_string($apiKey['id'] ?? null)) {
            return [( $apiKey['is_system'] ?? false ) === true ? UsageSource::SYSTEM : UsageSource::PROJECT, $apiKey['id']];
        }

        $clientKey = $request->getAttribute('client_key');
        if (is_array($clientKey) && is_string($clientKey['id'] ?? null)) {
            return [UsageSource::CLIENT, $clientKey['id']];
        }

        if ($request->getAttribute('subscription') === true) {
            return [UsageSource::SUBSCRIPTION, ''];
        }

        return [UsageSource::ANONYMOUS, ''];
    }
}
