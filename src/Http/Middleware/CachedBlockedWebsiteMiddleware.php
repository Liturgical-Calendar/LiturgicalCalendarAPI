<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Http\Middleware;

use LiturgicalCalendar\Api\Http\Exception\ForbiddenException;
use LiturgicalCalendar\Api\Services\ClientKeys\BlockedHostCache;
use LiturgicalCalendar\Api\Services\ClientKeys\BrowserSource;
use LiturgicalCalendar\Api\Services\ClientKeys\KeyValueStore;
use LiturgicalCalendar\Api\Services\ClientKeys\SiteOrigin;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Keeps blocked websites out while the database is down. {@see ClientKeyMiddleware} cannot be built then, so this
 * stands in for its first step only: the website a browser request comes from is looked up in the blocked-website
 * cache in Redis, and refused exactly as that middleware refuses it. A cold or unreadable cache, or no Redis, serves the
 * request: reads stay available during a database outage.
 */
final class CachedBlockedWebsiteMiddleware implements MiddlewareInterface
{
    public function __construct(private readonly ?KeyValueStore $store, private readonly ?SiteOrigin $ownSite)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $site = BrowserSource::of($request, $this->ownSite)->site;

        if ($site !== null && $site->isPublic && strtoupper($request->getMethod()) !== 'OPTIONS') {
            $reason = BlockedHostCache::cachedReason($this->store, $site->website);
            if ($reason !== null) {
                throw new ForbiddenException(
                    "This website ({$site->website}) is blocked from the Liturgical Calendar API: {$reason}"
                );
            }
        }

        return $handler->handle($request);
    }
}
