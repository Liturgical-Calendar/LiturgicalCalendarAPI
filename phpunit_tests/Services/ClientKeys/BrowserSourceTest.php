<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Services\ClientKeys;

use LiturgicalCalendar\Api\Services\ClientKeys\BrowserSource;
use LiturgicalCalendar\Api\Services\ClientKeys\SiteOrigin;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BrowserSourceTest extends TestCase
{
    /**
     * @return iterable<string, array{array<string, string>, bool, ?string}>
     */
    public static function cases(): iterable
    {
        yield 'public origin' => [['Origin' => 'https://www.parish.org', 'Sec-Fetch-Site' => 'cross-site'], true, 'parish.org'];
        yield 'null origin' => [['Origin' => 'null', 'Sec-Fetch-Site' => 'same-origin', 'Sec-Fetch-Mode' => 'cors'], false, null];
        yield 'same-origin' => [['Sec-Fetch-Site' => 'same-origin', 'Sec-Fetch-Mode' => 'cors'], true, 'litcal.example.org'];
        yield 'navigation' => [['Sec-Fetch-Site' => 'cross-site', 'Sec-Fetch-Mode' => 'navigate'], true, null];
        yield 'cross-site no-cors' => [['Sec-Fetch-Site' => 'cross-site', 'Sec-Fetch-Mode' => 'no-cors'], false, null];
        yield 'own referer, no fetch headers' => [['Referer' => 'https://litcal.example.org/x'], true, 'litcal.example.org'];
        yield 'other referer, no fetch headers' => [['Referer' => 'https://other.org/x'], false, null];
        yield 'fetch headers beat referer' => [
            ['Sec-Fetch-Site' => 'cross-site', 'Sec-Fetch-Mode' => 'cors', 'Referer' => 'https://litcal.example.org/x'],
            false,
            null,
        ];
        yield 'nothing' => [[], false, null];
    }

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('cases')]
    public function testSource(array $headers, bool $isBrowser, ?string $website): void
    {
        $request = new ServerRequest('GET', 'http://localhost/calendar', $headers);
        $source  = BrowserSource::of($request, SiteOrigin::fromHeader('https://litcal.example.org'));

        self::assertSame($isBrowser, $source->isBrowser);
        self::assertSame($website, $source->site?->website);
    }

    public function testSameOriginWithoutAConfiguredOwnSiteHasNoSite(): void
    {
        $request = new ServerRequest('GET', 'http://localhost/calendar', ['Sec-Fetch-Site' => 'same-origin']);
        $source  = BrowserSource::of($request, null);

        self::assertTrue($source->isBrowser);
        self::assertNull($source->site);
    }
}
