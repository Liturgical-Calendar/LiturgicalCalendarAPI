<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use LiturgicalCalendar\Api\Services\EngineCache\EngineCache;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Each Missal edition applies from the day its decree puts it in force, checked by each celebration's own date, not
 * from 1 January of its year (#1325).
 */
#[CoversClass(CalendarHandler::class)]
final class CalendarMissalInForceTest extends AbstractHandlerTestCase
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

    public function testThe2002AdditionsStartOnCorpusChristi2000(): void
    {
        $y2000 = $this->litcal('/calendar/2000?year_type=CIVIL', ['2000']);
        self::assertFalse(self::has($y2000, 'StAdalbert', 2000), 'St Adalbert (23 April) is before 22 June 2000');
        self::assertTrue(self::has($y2000, 'StMaximilianKolbe', 2000), 'St Maximilian Kolbe (14 August) is after 22 June 2000');

        $y1999 = $this->litcal('/calendar/1999?year_type=CIVIL', ['1999']);
        self::assertFalse(self::has($y1999, 'StAdalbert', 1999));
        self::assertFalse(self::has($y1999, 'StMaximilianKolbe', 1999));

        self::assertTrue(self::has($this->litcal('/calendar/2001?year_type=CIVIL', ['2001']), 'StAdalbert', 2001));
    }

    public function testStJaneFrancesMovesInTheYearThe2002EditionStarts(): void
    {
        self::assertSame('2000-08-12', substr(self::dateOf($this->litcal('/calendar/2000?year_type=CIVIL', ['2000']), 'StJaneFrancesDeChantal', 2000), 0, 10));
        $y1999 = $this->litcal('/calendar/1999?year_type=CIVIL', ['1999']);
        // 12 December 1999 is a Sunday: she is absent, and she must not be on 12 August either
        self::assertFalse(self::has($y1999, 'StJaneFrancesDeChantal', 1999));
    }

    public function testThe2008ReprintStartsOnTheFirstOfNovember2008(): void
    {
        $y2008 = $this->litcal('/calendar/2008?year_type=CIVIL', ['2008']);
        // St Pius of Pietrelcina (23 September) is before 1 November 2008: the 2002 decree keeps him, once (#1331)
        self::assertCount(1, self::occurrences($y2008, 'StPioPietrelcina', 2008));
        self::assertTrue(self::has($y2008, 'JuanDiego', 2008), 'St Juan Diego (9 December) is after 1 November 2008');
    }

    public function testLiturgicalYear2009HasTheAdventAdditionsOf2008(): void
    {
        $events = $this->litcal('/calendar/2009?year_type=LITURGICAL', ['2009']);
        self::assertSame('2008-12-09', substr(self::dateOf($events, 'JuanDiego', 2008), 0, 10));
    }

    public function testTheAddedMessageGivesTheDay(): void
    {
        $messages = $this->body('/calendar/2000?year_type=CIVIL', ['2000'])['messages'];
        self::assertIsArray($messages);
        $texts = [];
        foreach ($messages as $message) {
            self::assertIsArray($message);
            self::assertIsArray($message['event_keys']);
            if (in_array('StMaximilianKolbe', $message['event_keys'], true) && $message['kind'] === 'added') {
                self::assertIsString($message['text']);
                $texts[] = $message['text'];
            }
        }
        self::assertCount(1, $texts, 'one message reports St Maximilian Kolbe added');
        self::assertStringContainsString('June 22, 2000', $texts[0]);
        self::assertStringNotContainsString('since the year 2002', $texts[0]);
    }

    public function testTheSupersededMessageGivesTheDay(): void
    {
        // 9 July 2000 is a Sunday
        $suppressed = array_values(array_filter(
            self::messages($this->body('/calendar/2000?year_type=CIVIL', ['2000'])),
            static fn (array $m): bool => $m['kind'] === 'suppressed' && in_array('StAugustineZhaoRong', $m['event_keys'], true)
        ));
        self::assertCount(1, $suppressed);
        self::assertStringContainsString('since June 22, 2000', $suppressed[0]['text']);
        self::assertStringNotContainsString('since the year 2002', $suppressed[0]['text']);
    }

    public function testUs2011EntersUseOnTheFirstSundayOfAdvent2011(): void
    {
        $y2011 = $this->litcal('/calendar/nation/US/2011?year_type=CIVIL', ['nation', 'US', '2011']);
        // Before 27 November 2011 St Damien de Veuster (10 May) and Bl. Miguel Pro (23 November) come from the US decree
        // rows, whose names carry no "[ US ]"; from 2012 the 2011 edition gives them (#1331)
        self::assertSame('Saint Damien de Veuster, Priest', self::nameOf($y2011, 'StDamienVeuster', 2011));
        self::assertSame('Blessed Miguel Agustín Pro, Priest and Martyr', self::nameOf($y2011, 'MiguelPro', 2011));

        $y2012 = $this->litcal('/calendar/nation/US/2012?year_type=CIVIL', ['nation', 'US', '2012']);
        self::assertSame('[ US ] Saint Damien de Veuster, Priest', self::nameOf($y2012, 'StDamienVeuster', 2012));
        self::assertSame('[ US ] Blessed Miguel Agustín Pro, Priest and Martyr', self::nameOf($y2012, 'MiguelPro', 2012));
    }

    public function testStElizabethOfPortugalMakesRoomOnlyOnceThe2011EditionIsInForce(): void
    {
        // In 2011 Independence Day is still the 1985 Sacramentary's, which leaves her on 4 July (#1331)
        $y2011 = $this->litcal('/calendar/nation/US/2011?year_type=CIVIL', ['nation', 'US', '2011']);
        self::assertSame('2011-07-04', substr(self::dateOf($y2011, 'IndependenceDay', 2011), 0, 10));
        // the 1985 row has no grade_display; the 2011 row's is 'National Holiday'
        self::assertNull(self::occurrences($y2011, 'IndependenceDay', 2011)[0]['grade_display'] ?? null);
        self::assertSame('2011-07-04', substr(self::dateOf($y2011, 'StElizabethPortugal', 2011), 0, 10));

        $y2012 = $this->litcal('/calendar/nation/US/2012?year_type=CIVIL', ['nation', 'US', '2012']);
        self::assertSame('2012-07-04', substr(self::dateOf($y2012, 'IndependenceDay', 2012), 0, 10));
        self::assertSame('National Holiday', self::occurrences($y2012, 'IndependenceDay', 2012)[0]['grade_display'] ?? null);
        self::assertSame('2012-07-05', substr(self::dateOf($y2012, 'StElizabethPortugal', 2012), 0, 10));
    }

    public function testItaly1983EntersUseOnTheFirstSundayOfAdvent1983(): void
    {
        // No celebration of the edition's own falls between 27 November and 31 December, so the day shows at the year
        // boundary: St Peter Julian Eymard (2 August), absent from the Latin 1970 edition, is not yet there in 1983
        self::assertFalse(self::has($this->litcal('/calendar/nation/IT/1983?year_type=CIVIL', ['nation', 'IT', '1983']), 'StPeterJulianEymard', 1983));
        $y1984 = $this->litcal('/calendar/nation/IT/1984?year_type=CIVIL', ['nation', 'IT', '1984']);
        self::assertStringStartsWith('[ IT ] ', self::nameOf($y1984, 'StPeterJulianEymard', 1984));
    }

    public function testTheDecreedMartyrsComeFromTheMissalOnceItIsInForce(): void
    {
        // The decrees added them (1985, 1988, 1989); the 2002 edition carries them from 22 June 2000, and all three days
        // fall after it, so from 2000 the edition alone reports them
        $keys = ['StAndrewKimTaegon', 'StsLawrenceRuiz', 'StAndrewDungLac'];
        foreach ([1999 => 'cultodivino.va', 2000 => 'press.vatican.va', 2001 => 'press.vatican.va'] as $year => $source) {
            $messages = self::messages($this->body("/calendar/{$year}?year_type=CIVIL", [(string) $year]));
            foreach ($keys as $eventKey) {
                $about = array_values(array_filter($messages, static fn (array $m): bool => in_array($eventKey, $m['event_keys'], true)));
                self::assertCount(1, $about, "one message for {$eventKey} in {$year}");
                self::assertStringContainsString($source, $about[0]['text'], "{$eventKey} in {$year}");
            }
        }
    }

    public function testItalyIn2000TakesEachCelebrationFromOneEdition(): void
    {
        $body  = $this->body('/calendar/nation/IT/2000?year_type=CIVIL', ['nation', 'IT', '2000']);
        $y2000 = $body['litcal'];
        self::assertIsArray($y2000);
        /** @var list<array<string,mixed>> $y2000 */
        // 23 April 2000 is Easter Sunday: before 22 June 2000 the Italian 1983 edition is the one that gives St Adalbert
        $italianAdalbert = array_filter(self::messages($body), static fn (array $m): bool => in_array('StAdalbert', $m['event_keys'], true) && str_starts_with($m['text'], 'IT: '));
        self::assertCount(1, $italianAdalbert, 'the Italian 1983 edition reports St Adalbert superseded');
        foreach (['StAndrewDungLac', 'StPeterJulianEymard'] as $eventKey) {
            self::assertStringStartsNotWith('[ IT ] ', self::nameOf($y2000, $eventKey, 2000), "from 22 June 2000 the Latin 2002 edition gives {$eventKey}");
            self::assertCount(1, self::occurrences($y2000, $eventKey, 2000));
        }
    }

    /**
     * @param array<string,mixed> $body
     * @return list<array{text:string,kind:string,event_keys:list<string>}>
     */
    private static function messages(array $body): array
    {
        self::assertIsArray($body['messages']);
        /** @var list<array{text:string,kind:string,event_keys:list<string>}> $messages */
        $messages = $body['messages'];
        return $messages;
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
