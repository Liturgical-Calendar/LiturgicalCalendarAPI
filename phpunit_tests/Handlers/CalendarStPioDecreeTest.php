<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use LiturgicalCalendar\Api\Services\EngineCache\EngineCache;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * John Paul II inscribed St Pius of Pietrelcina in the General Roman Calendar as an obligatory memorial on 23 September
 * (Prot. N. 887/02/L, 26 June 2002), before the 2008 edition of the Missal printed him (#1331).
 */
#[CoversClass(CalendarHandler::class)]
final class CalendarStPioDecreeTest extends AbstractHandlerTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::purgeEngineCache();
    }

    protected function tearDown(): void
    {
        self::purgeEngineCache();
        parent::tearDown();
    }

    public function testStPioIsAbsentIn2001(): void
    {
        self::assertFalse(self::has($this->general(2001), 'StPioPietrelcina', 2001));
    }

    public function testStPioIsAMemorialOn23September2002(): void
    {
        $found = self::occurrences($this->general(2002), 'StPioPietrelcina', 2002);
        self::assertCount(1, $found);
        self::assertSame('2002-09-23', substr((string) $found[0]['date'], 0, 10));
        self::assertSame(3, $found[0]['grade']);
    }

    public function testStPioIsInThe2008CalendarOnce(): void
    {
        $found = self::occurrences($this->general(2008), 'StPioPietrelcina', 2008);
        self::assertCount(1, $found);
        self::assertSame('2008-09-23', substr((string) $found[0]['date'], 0, 10));
    }

    public function testStPioIsInThe2009CalendarOnce(): void
    {
        self::assertCount(1, self::occurrences($this->general(2009), 'StPioPietrelcina', 2009));
    }

    public function testTheUsCalendarOf2005HasStPioOnce(): void
    {
        $us = $this->litcal('/calendar/nation/US/2005?year_type=CIVIL', ['nation', 'US', '2005']);
        self::assertCount(1, self::occurrences($us, 'StPioPietrelcina', 2005));
    }

    public function testTheDecreedStPioHasReadings(): void
    {
        $found = self::occurrences($this->general(2005), 'StPioPietrelcina', 2005);
        self::assertCount(1, $found);
        self::assertIsArray($found[0]['readings'] ?? null);
        self::assertSame('Galatians 2:19-20', $found[0]['readings']['first_reading'] ?? null);
    }

    /** @return list<array<string,mixed>> */
    private function general(int $year): array
    {
        return $this->litcal("/calendar/{$year}?year_type=CIVIL", [(string) $year]);
    }

    /**
     * @param list<string> $pathParams
     * @param array<string,string> $headers
     * @return array<string,mixed>
     */
    private function body(string $uri, array $pathParams, array $headers = []): array
    {
        $handler = new CalendarHandler($pathParams);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON, ReturnTypeParam::YAML, ReturnTypeParam::XML, ReturnTypeParam::ICS]);
        $response = $handler->handle($this->requestFor('GET', $uri, ['Accept' => 'application/json', 'Accept-Language' => 'en'] + $headers));
        self::assertSame(200, $response->getStatusCode(), $uri);
        return $this->decodeJsonBody($response);
    }

    /**
     * @param list<string> $pathParams
     * @param array<string,string> $headers
     * @return list<array<string,mixed>>
     */
    private function litcal(string $uri, array $pathParams, array $headers = []): array
    {
        /** @var list<array<string,mixed>> $litcal */
        $litcal = $this->body($uri, $pathParams, $headers)['litcal'];
        return $litcal;
    }

    /**
     * @param list<array<string,mixed>> $events
     * @return list<array<string,mixed>>
     */
    private static function occurrences(array $events, string $eventKey, int $year): array
    {
        return array_values(array_filter(
            $events,
            static fn (array $event): bool => $event['event_key'] === $eventKey && is_string($event['date']) && str_starts_with($event['date'], (string) $year)
        ));
    }

    /**
     * @param list<array<string,mixed>> $events
     */
    private static function has(array $events, string $eventKey, int $year): bool
    {
        return self::occurrences($events, $eventKey, $year) !== [];
    }

    /**
     * @param list<array<string,mixed>> $events
     */
    private static function dateOf(array $events, string $eventKey, int $year): string
    {
        $found = self::occurrences($events, $eventKey, $year);
        self::assertNotSame([], $found, "No {$eventKey} in {$year}");
        self::assertIsString($found[0]['date']);
        return $found[0]['date'];
    }

    private static function purgeEngineCache(): void
    {
        foreach (glob(EngineCache::DIRECTORY . '/v*/[0-9a-f]*.json') ?: [] as $cached) {
            unlink($cached);
        }
    }
}
