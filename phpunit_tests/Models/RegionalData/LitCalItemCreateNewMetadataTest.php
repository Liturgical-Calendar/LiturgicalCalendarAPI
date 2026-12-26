<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Models\RegionalData;

use LiturgicalCalendar\Api\Models\RegionalData\NationalData\LitCalItemCreateNewMetadata;
use LiturgicalCalendar\Api\Models\RegionalData\NationalData\LitCalItemMakePatronMetadata;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A national or wider region row that creates a celebration keeps the document and the decree it rests on, so that
 * the message reporting the celebration can name them.
 */
#[CoversClass(LitCalItemCreateNewMetadata::class)]
#[CoversClass(LitCalItemMakePatronMetadata::class)]
final class LitCalItemCreateNewMetadataTest extends TestCase
{
    private const BASE   = ['since_year' => 1999, 'until_year' => 2008];
    private const URL    = 'https://www.vatican.va/content/john-paul-ii/%s/homilies/test.html';
    private const DECREE = ['authority' => 'dicastery', 'protocol' => '803/99/L'];

    public function testTheSourceIsALinkToTheDocumentInTheBestLanguage(): void
    {
        $fromObject = LitCalItemCreateNewMetadata::fromObject((object) ( self::BASE + ['url' => self::URL, 'url_lang_map' => (object) ['en' => 'en', 'es' => 'es'], 'decree' => (object) self::DECREE] ));
        $fromArray  = LitCalItemCreateNewMetadata::fromArray(self::BASE + ['url' => self::URL, 'url_lang_map' => ['en' => 'en', 'es' => 'es'], 'decree' => self::DECREE]);
        foreach ([$fromObject, $fromArray] as $metadata) {
            self::assertStringContainsString('href="https://www.vatican.va/content/john-paul-ii/es/homilies/test.html"', (string) $metadata->source('es'));
        }
    }

    public function testAPercentEncodedUrlKeepsItsEscapesBesideTheLanguage(): void
    {
        $metadata = LitCalItemCreateNewMetadata::fromArray(self::BASE + ['url' => 'https://example.test/%s/doc%20name.pdf', 'url_lang_map' => ['en' => 'en']]);
        self::assertStringContainsString('href="https://example.test/en/doc%20name.pdf"', (string) $metadata->source('en'));
    }

    /** @return array<string, array{string}> */
    public static function urlsThatAreNotHttps(): array
    {
        return [
            'javascript' => ['javascript:alert(1)'],
            'data'       => ['data:text/html,x'],
            'http'       => ['http://example.test/doc.html'],
            'no host'    => ['https://'],
            'a space'    => ['https:// '],
            'a query'    => ['https://?x'],
        ];
    }

    #[DataProvider('urlsThatAreNotHttps')]
    public function testAUrlThatIsNotHttpsIsRefused(string $url): void
    {
        $this->expectException(\ValueError::class);
        LitCalItemCreateNewMetadata::fromObject((object) ( self::BASE + ['url' => $url] ));
    }

    #[DataProvider('urlsThatAreNotHttps')]
    public function testAMakePatronUrlThatIsNotHttpsIsRefused(string $url): void
    {
        $this->expectException(\ValueError::class);
        LitCalItemMakePatronMetadata::fromArray(['since_year' => 1999, 'url' => $url]);
    }

    public function testWithoutADocumentTheSourceIsTheDecree(): void
    {
        $fromObject = LitCalItemCreateNewMetadata::fromObject((object) ( self::BASE + ['decree' => (object) self::DECREE] ));
        $fromArray  = LitCalItemCreateNewMetadata::fromArray(self::BASE + ['decree' => self::DECREE]);
        foreach ([$fromObject, $fromArray] as $metadata) {
            self::assertNull($metadata->url);
            self::assertSame('a decree of the Apostolic See (Prot. N. 803/99/L)', $metadata->source('en'));
        }
    }

    public function testWithNeitherThereIsNoSource(): void
    {
        self::assertNull(LitCalItemCreateNewMetadata::fromArray(self::BASE)->source('en'));
        self::assertNull(LitCalItemCreateNewMetadata::fromObject((object) self::BASE)->source('en'));
    }
}
