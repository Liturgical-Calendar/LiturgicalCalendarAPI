<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Services\ClientKeys;

use Psr\Http\Message\ServerRequestInterface;

/**
 * Whether a request looks like it came from a browser, and from which website.
 *
 * A usable `Origin` decides. Without one, the browser's own `Sec-Fetch-*` headers do: `same-origin` is the API's own
 * site, a `navigate` is a person following a link (no site), and anything else is not accepted. Browsers that send no
 * `Sec-Fetch-*` headers at all fall back to `Referer`, accepted only when it names the API's own site. A program can
 * forge any of these; the limits per IP still hold.
 */
final readonly class BrowserSource
{
    private function __construct(
        public ?SiteOrigin $site,
        public bool $isBrowser
    ) {
    }

    public static function of(ServerRequestInterface $request, ?SiteOrigin $ownSite): self
    {
        if ($request->hasHeader('Origin')) {
            $site = SiteOrigin::fromHeader($request->getHeaderLine('Origin'));
            return new self($site, $site !== null);
        }

        $fetchSite = strtolower($request->getHeaderLine('Sec-Fetch-Site'));
        $fetchMode = strtolower($request->getHeaderLine('Sec-Fetch-Mode'));

        if ($fetchSite !== '' || $fetchMode !== '') {
            if ($fetchSite === 'same-origin') {
                return new self($ownSite, true);
            }
            return new self(null, $fetchMode === 'navigate');
        }

        $referer = $request->getHeaderLine('Referer');
        if ($ownSite !== null && $referer !== '') {
            $parts = parse_url($referer);
            if ($parts !== false && isset($parts['scheme'], $parts['host'])) {
                $origin  = strtolower($parts['scheme']) . '://' . $parts['host'] . ( isset($parts['port']) ? ':' . $parts['port'] : '' );
                $referer = SiteOrigin::fromHeader($origin);
                if ($referer !== null && $referer->website === $ownSite->website) {
                    return new self($ownSite, true);
                }
            }
        }

        return new self(null, false);
    }
}
