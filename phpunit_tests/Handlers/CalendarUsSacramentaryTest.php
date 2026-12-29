<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use LiturgicalCalendar\Api\Services\EngineCache\EngineCache;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Before the 2011 Roman Missal, US calendars take the US proper of the Sacramentary in force: the 1974 edition from
 * 4 February 1974, the 1985 revision from 1 March 1985 until 27 November 2011 (#1331).
 */
#[CoversClass(CalendarHandler::class)]
final class CalendarUsSacramentaryTest extends AbstractHandlerTestCase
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

    public function testNoUsProperBeforeThe1974Edition(): void
    {
        $y1973 = $this->us(1973);
        foreach (['StIsidoreFarmer', 'StPeterClaver', 'StFrancesXCabrini'] as $eventKey) {
            self::assertFalse(self::has($y1973, $eventKey, 1973), $eventKey);
        }
    }

    public function testThe1974EditionStartsOnFourthFebruary1974(): void
    {
        $y1974 = $this->us(1974);
        self::assertFalse(self::has($y1974, 'StElizabethSeton', 1974), '4 January 1974 is before 4 February 1974');
        self::assertSame('[ US ] Saint Isidore', self::nameOf($y1974, 'StIsidoreFarmer', 1974));
        self::assertSame('[ US ] Blessed Elizabeth Ann Seton', self::nameOf($this->us(1975), 'StElizabethSeton', 1975));
    }

    public function testThe1985EditionTakesOverOnFirstMarch1985(): void
    {
        self::assertSame('[ US ] Blessed Elizabeth Ann Seton', self::nameOf($this->us(1985), 'StElizabethSeton', 1985));
        self::assertFalse(self::has($this->us(1984), 'KateriTekakwitha', 1984));
        $y1986 = $this->us(1986);
        // 14 July 1985 is a Sunday
        self::assertStringStartsWith('1986-07-14', self::dateOf($y1986, 'KateriTekakwitha', 1986));
        self::assertSame('[ US ] Saint Elizabeth Ann Seton, Religious', self::nameOf($y1986, 'StElizabethSeton', 1986));
    }

    public function testOurLadyOfGuadalupeIsAUsMemorialUntilTheAmericasFeast(): void
    {
        $y1998 = self::occurrences($this->us(1998), 'OurLadyOfGuadalupe', 1998);
        self::assertCount(1, $y1998);
        self::assertStringStartsWith('1998-12-12', (string) $y1998[0]['date']);
        // A national memorial in Advent may be reduced, never raised
        self::assertLessThan(4, $y1998[0]['grade']);
        $y2000 = self::occurrences($this->us(2000), 'OurLadyOfGuadalupe', 2000);
        self::assertCount(1, $y2000);
        self::assertSame(4, $y2000[0]['grade']);
    }

    public function testIndependenceDaySharesFourthJulyWithStElizabethOfPortugal(): void
    {
        $y1990 = $this->us(1990);
        self::assertStringStartsWith('1990-07-04', self::dateOf($y1990, 'IndependenceDay', 1990));
        self::assertStringStartsWith('1990-07-04', self::dateOf($y1990, 'StElizabethPortugal', 1990));
    }

    public function testStPaulOfTheCrossMovesToTwentiethOctoberFrom2012(): void
    {
        // Both Sacramentaries keep him on 19 October, where the US memorial of Sts Isaac Jogues and John de Brébeuf
        // takes the day from the optional memorial: he is not moved to 20 October before 2012
        $y2010 = $this->us(2010);
        self::assertStringStartsWith('2010-10-19', self::dateOf($y2010, 'StsJeanBrebeuf', 2010));
        self::assertFalse(self::has($y2010, 'StPaulCross', 2010));
        self::assertStringStartsWith('2012-10-20', self::dateOf($this->us(2012), 'StPaulCross', 2012));
    }

    public function testStCamillusMovesToEighteenthJulyFrom2012(): void
    {
        self::assertStringStartsWith('1980-07-14', self::dateOf($this->us(1980), 'StCamillusDeLellis', 1980));
        self::assertStringStartsWith('2012-07-18', self::dateOf($this->us(2012), 'StCamillusDeLellis', 2012));
    }

    public function testABostonCalendarOf1990HasTheUsProper(): void
    {
        $boston = $this->litcal('/calendar/diocese/boston_us/1990?year_type=CIVIL', ['diocese', 'boston_us', '1990'], ['Accept-Language' => 'en-US']);
        self::assertStringStartsWith('1990-11-13', self::dateOf($boston, 'StFrancesXCabrini', 1990));
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function us(int $year): array
    {
        return $this->litcal("/calendar/nation/US/{$year}?year_type=CIVIL", ['nation', 'US', (string) $year], ['Accept-Language' => 'en-US']);
    }

    /**
     * @param list<array<string,mixed>> $events
     */
    private static function nameOf(array $events, string $eventKey, int $year): string
    {
        $found = self::occurrences($events, $eventKey, $year);
        self::assertNotSame([], $found, "No {$eventKey} in {$year}");
        self::assertIsString($found[0]['name']);
        return $found[0]['name'];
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
