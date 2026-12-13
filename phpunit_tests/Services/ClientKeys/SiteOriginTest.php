<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Services\ClientKeys;

use LiturgicalCalendar\Api\Services\ClientKeys\SiteOrigin;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A browser Origin header, normalised into the website a public client key is recorded against.
 */
#[CoversClass(SiteOrigin::class)]
final class SiteOriginTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function variantsOfParishOrg(): array
    {
        return [
            'mixed case'       => ['https://Parish.ORG'],
            'http'             => ['http://parish.org'],
            'www and port 443' => ['https://www.parish.org:443'],
            'trailing dot'     => ['https://parish.org.'],
            'www and odd port' => ['http://www.parish.org:8080'],
        ];
    }

    #[DataProvider('variantsOfParishOrg')]
    public function testVariantsOfOneSiteShareTheWebsite(string $header): void
    {
        $site = SiteOrigin::fromHeader($header);
        self::assertNotNull($site);
        self::assertSame('parish.org', $site->website);
    }

    public function testOriginKeepsSchemeHostAndNonDefaultPort(): void
    {
        $site = SiteOrigin::fromHeader('http://www.parish.org:8080');
        self::assertNotNull($site);
        self::assertSame('http://www.parish.org:8080', $site->origin);
    }

    public function testDefaultPortsAreDroppedFromTheOrigin(): void
    {
        self::assertSame('https://www.parish.org', SiteOrigin::fromHeader('https://www.parish.org:443')?->origin);
        self::assertSame('http://parish.org', SiteOrigin::fromHeader('http://parish.org:80')?->origin);
    }

    public function testSubdomainsStaySeparate(): void
    {
        self::assertSame('parish.diocese.org', SiteOrigin::fromHeader('https://parish.diocese.org')?->website);
        self::assertSame('www2.parish.org', SiteOrigin::fromHeader('https://www2.parish.org')?->website);
    }

    public function testOnlyOneLeadingWwwIsRemoved(): void
    {
        self::assertSame('www.parish.org', SiteOrigin::fromHeader('https://www.www.parish.org')?->website);
    }

    public function testIdnHostIsPunycoded(): void
    {
        $site = SiteOrigin::fromHeader('https://pàrrocchia.it');
        self::assertNotNull($site);
        self::assertSame(idn_to_ascii('pàrrocchia.it', IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46), $site->website);
        self::assertStringStartsWith('xn--', $site->website);
    }

    /** @return array<string, array{string}> */
    public static function internalOrigins(): array
    {
        return [
            'localhost with port' => ['http://localhost:5173'],
            'single label'        => ['http://wiki'],
            '.local'              => ['https://site.local'],
            '.test'               => ['https://x.test'],
            'home.arpa'           => ['https://router.home.arpa'],
            'home.arpa itself'    => ['https://home.arpa'],
            'private IPv4'        => ['http://192.168.1.4'],
            '10/8'                => ['http://10.0.0.1'],
            'IPv6 loopback'       => ['http://[::1]:3000'],
            'CGNAT'               => ['http://100.64.0.1'],
            'numeric host'        => ['https://2130706433'],
        ];
    }

    #[DataProvider('internalOrigins')]
    public function testInternalHostsAreNotPublic(string $header): void
    {
        $site = SiteOrigin::fromHeader($header);
        self::assertNotNull($site);
        self::assertFalse($site->isPublic);
    }

    /** @return array<string, array{string}> */
    public static function publicOrigins(): array
    {
        return [
            'public IPv4' => ['https://8.8.8.8'],
            'public name' => ['https://parish.org'],
            'public IPv6' => ['https://[2606:2800:21f:cb07:6820:80da:af6b:8b2c]'],
        ];
    }

    #[DataProvider('publicOrigins')]
    public function testPublicHostsArePublic(string $header): void
    {
        self::assertTrue(SiteOrigin::fromHeader($header)?->isPublic);
    }

    public function testIsInternalDirectly(): void
    {
        self::assertTrue(SiteOrigin::isInternal('localhost'));
        self::assertTrue(SiteOrigin::isInternal('nas.home.arpa'));
        self::assertTrue(SiteOrigin::isInternal('[fe80::1]'));
        self::assertTrue(SiteOrigin::isInternal('wiki.local.'));
        self::assertFalse(SiteOrigin::isInternal('example.com'));
        self::assertFalse(SiteOrigin::isInternal('93.184.215.14'));
    }

    /** @return array<string, array{string}> */
    public static function malformed(): array
    {
        return [
            'empty'                 => [''],
            'null origin'           => ['null'],
            'file scheme'           => ['file://x'],
            'path'                  => ['https://a.org/path'],
            'query'                 => ['https://a.org?x=1'],
            'userinfo'              => ['https://u@a.org'],
            'extension scheme'      => ['chrome-extension://abc'],
            'no scheme'             => ['a.org'],
            'no host'               => ['https://'],
            'empty label'           => ['https://a..org'],
            'bad characters'        => ['https://a b.org'],
            'whole origin too long' => ['https://' . str_repeat('a', 63) . '.' . str_repeat('b', 63) . '.' . str_repeat('c', 63) . '.' . str_repeat('d', 63) . '.org'],
        ];
    }

    #[DataProvider('malformed')]
    public function testRejectsMalformed(string $header): void
    {
        self::assertNull(SiteOrigin::fromHeader($header));
    }

    public function testRejectsAnOriginOver255Characters(): void
    {
        $header = 'https://' . str_repeat('a', 250) . '.org';
        self::assertGreaterThan(255, strlen($header));
        self::assertNull(SiteOrigin::fromHeader($header));
    }

    public function testAcceptsAnOriginOfExactly255Characters(): void
    {
        $host   = str_repeat('a', 60) . '.' . str_repeat('b', 60) . '.' . str_repeat('c', 60) . '.' . str_repeat('d', 60) . '.org';
        $header = 'https://' . $host;
        self::assertSame(255, strlen($header));
        self::assertNotNull(SiteOrigin::fromHeader($header));
    }
}
