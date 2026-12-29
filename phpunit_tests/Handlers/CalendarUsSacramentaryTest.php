<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Services\EngineCache\EngineCache;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Before the 2011 Roman Missal, US calendars take the US proper of the Sacramentary in force: the 1974 edition from
 * 4 February 1974, the 1985 revision from 1 March 1985 until 27 November 2011 (#1331).
 */
#[CoversClass(CalendarHandler::class)]
final class CalendarUsSacramentaryTest extends AbstractHandlerTestCase
{
    use UsCalendarHelpers;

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
        // In 1973 these come from the 1971 calendar's rows (#1331), not from an edition, whose names carry "[ US ]"
        $y1973 = $this->us(1973);
        // 9 September 1973 is a Sunday, so St Peter Claver is not checked
        foreach (['StIsidoreFarmer', 'StFrancesXCabrini'] as $eventKey) {
            self::assertStringStartsNotWith('[ US ]', self::nameOf($y1973, $eventKey, 1973), $eventKey);
        }
    }

    public function testThe1974EditionStartsOnFourthFebruary1974(): void
    {
        $y1974 = $this->us(1974);
        // 4 January 1974 is before 4 February 1974: the 1971 calendar's row names her (#1331)
        self::assertSame('Blessed Elizabeth Ann Seton', self::nameOf($y1974, 'StElizabethSeton', 1974));
        self::assertSame('[ US ] Saint Isidore', self::nameOf($y1974, 'StIsidoreFarmer', 1974));
        self::assertSame('[ US ] Blessed Elizabeth Ann Seton', self::nameOf($this->us(1975), 'StElizabethSeton', 1975));
    }

    public function testThe1985EditionTakesOverOnFirstMarch1985(): void
    {
        // Canonized in 1975, she is a saint before the 1985 edition names her one (#1331)
        self::assertSame('Saint Elizabeth Ann Seton, Religious', self::nameOf($this->us(1985), 'StElizabethSeton', 1985));
        // Before the 1982 decree (#1331)
        self::assertFalse(self::has($this->us(1982), 'KateriTekakwitha', 1982));
        $y1986 = $this->us(1986);
        // 14 July 1985 is a Sunday
        self::assertStringStartsWith('1986-07-14', self::dateOf($y1986, 'KateriTekakwitha', 1986));
        self::assertSame('[ US ] Saint Elizabeth Ann Seton, Religious', self::nameOf($y1986, 'StElizabethSeton', 1986));
    }

    public function testOurLadyOfGuadalupeIsAUsFeastFrom1988(): void
    {
        $y1998 = self::occurrences($this->us(1998), 'OurLadyOfGuadalupe', 1998);
        self::assertCount(1, $y1998);
        self::assertStringStartsWith('1998-12-12', (string) $y1998[0]['date']);
        // A feast in the US from 1988, by Prot. 1341/87 (#1331)
        self::assertSame(4, $y1998[0]['grade']);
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

    public function testStPaulOfTheCrossMovesToTwentiethOctoberFrom1991(): void
    {
        // Before the decree of 20 December 1990 (Prot. CD 885/90) he stays on 19 October, where the US memorial of
        // Sts Isaac Jogues and John de Brébeuf takes the day from the optional memorial (#1331)
        $y1990 = $this->us(1990);
        self::assertStringStartsWith('1990-10-19', self::dateOf($y1990, 'StsJeanBrebeuf', 1990));
        self::assertFalse(self::has($y1990, 'StPaulCross', 1990));
        // 20 October 1991 is a Sunday
        self::assertStringStartsWith('1992-10-20', self::dateOf($this->us(1992), 'StPaulCross', 1992));
    }

    public function testStCamillusMovesToEighteenthJulyFrom2011(): void
    {
        self::assertStringStartsWith('1980-07-14', self::dateOf($this->us(1980), 'StCamillusDeLellis', 1980));
        self::assertStringStartsWith('2011-07-18', self::dateOf($this->us(2011), 'StCamillusDeLellis', 2011));
    }

    public function testABostonCalendarOf1990HasTheUsProper(): void
    {
        $boston = $this->litcal('/calendar/diocese/boston_us/1990?year_type=CIVIL', ['diocese', 'boston_us', '1990'], ['Accept-Language' => 'en-US']);
        self::assertStringStartsWith('1990-11-13', self::dateOf($boston, 'StFrancesXCabrini', 1990));
    }

    private static function purgeEngineCache(): void
    {
        foreach (glob(EngineCache::DIRECTORY . '/v*/[0-9a-f]*.json') ?: [] as $cached) {
            unlink($cached);
        }
    }
}
