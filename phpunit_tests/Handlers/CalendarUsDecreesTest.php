<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Services\EngineCache\EngineCache;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Before and between the US Sacramentaries, the US calendar is the General Roman Calendar plus the decrees of the
 * Holy See in force, and its names follow history (#1331).
 */
#[CoversClass(CalendarHandler::class)]
final class CalendarUsDecreesTest extends AbstractHandlerTestCase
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

    public function testThe1971CalendarIsNotInForceIn1971(): void
    {
        $y1971 = $this->us(1971);
        foreach (['StElizabethSeton', 'StJohnNeumann', 'StPeterClaver', 'StFrancesXCabrini', 'OurLadyOfGuadalupe'] as $eventKey) {
            self::assertFalse(self::has($y1971, $eventKey, 1971), $eventKey);
        }
        foreach (self::occurrences($y1971, 'StIsidoreFarmer', 1971) as $isidore) {
            self::assertStringStartsNotWith('1971-05-15', (string) $isidore['date']);
        }
    }

    public function testThe1971CalendarIsInForceIn1972(): void
    {
        $y1972 = $this->us(1972);
        self::assertStringStartsWith('1972-01-05', self::dateOf($y1972, 'StJohnNeumann', 1972));
        self::assertSame(['1972-05-15', 2], self::dayAndGrade($y1972, 'StIsidoreFarmer', 1972));
        self::assertSame(['1972-09-09', 3], self::dayAndGrade($y1972, 'StPeterClaver', 1972));
        self::assertSame(['1972-11-13', 3], self::dayAndGrade($y1972, 'StFrancesXCabrini', 1972));
        self::assertStringStartsWith('1972-12-12', self::dateOf($y1972, 'OurLadyOfGuadalupe', 1972));
        self::assertSame('Blessed Elizabeth Ann Seton', self::nameOf($y1972, 'StElizabethSeton', 1972));
        self::assertFalse(self::has($y1972, 'IndependenceDay', 1972));
    }

    public function testSetonIsOn4January1974BeforeThe1974Edition(): void
    {
        $found = self::occurrences($this->us(1974), 'StElizabethSeton', 1974);
        self::assertCount(1, $found);
        self::assertStringStartsWith('1974-01-04', (string) $found[0]['date']);
    }

    public function testSetonIsSaintFrom1976(): void
    {
        self::assertSame('[ US ] Blessed Elizabeth Ann Seton', self::nameOf($this->us(1975), 'StElizabethSeton', 1975));
        // 4 January 1976 is a Sunday
        self::assertFalse(self::has($this->us(1976), 'StElizabethSeton', 1976));
        self::assertSame('Saint Elizabeth Ann Seton, Religious', self::nameOf($this->us(1977), 'StElizabethSeton', 1977));
        self::assertSame('[ US ] Saint Elizabeth Ann Seton, Religious', self::nameOf($this->us(1986), 'StElizabethSeton', 1986));
    }

    public function testNeumannIsSaintFrom1978(): void
    {
        self::assertSame('[ US ] Blessed John Neumann, Bishop', self::nameOf($this->us(1977), 'StJohnNeumann', 1977));
        self::assertSame('Saint John Neumann, Bishop', self::nameOf($this->us(1978), 'StJohnNeumann', 1978));
    }

    public function testThe1982DecreeIsInForceFrom1983(): void
    {
        $y1982 = $this->us(1982);
        foreach (['KateriTekakwitha', 'MarieDurocher', 'StAndreBessette'] as $eventKey) {
            self::assertFalse(self::has($y1982, $eventKey, 1982), $eventKey);
        }
        $y1983 = $this->us(1983);
        self::assertSame(['1983-07-14', 3], self::dayAndGrade($y1983, 'KateriTekakwitha', 1983));
        self::assertSame('Blessed Kateri Tekakwitha, Virgin', self::nameOf($y1983, 'KateriTekakwitha', 1983));
        self::assertSame(['1983-10-06', 2], self::dayAndGrade($y1983, 'MarieDurocher', 1983));
        self::assertSame(['1983-01-06', 2], self::dayAndGrade($y1983, 'StAndreBessette', 1983));
    }

    public function testThe1982CelebrationsAreEachOnceIn1984(): void
    {
        $y1984 = $this->us(1984);
        self::assertSame(['1984-01-06', 2], self::dayAndGrade($y1984, 'StAndreBessette', 1984));
        self::assertSame(['1984-07-14', 3], self::dayAndGrade($y1984, 'KateriTekakwitha', 1984));
        self::assertSame(['1984-10-06', 2], self::dayAndGrade($y1984, 'MarieDurocher', 1984));
    }

    public function testThe1985EditionNamesTheCelebrationsAfterFirstMarch1985(): void
    {
        // 6 January 1985 is a Sunday; the others fall after the 1985 edition comes into force on 1 March 1985
        $y1986 = $this->us(1986);
        self::assertSame('[ US ] Blessed Kateri Tekakwitha, Virgin', self::nameOf($y1986, 'KateriTekakwitha', 1986));
        self::assertSame('[ US ] Saint Isidore', self::nameOf($this->us(1974), 'StIsidoreFarmer', 1974));
    }

    public function testGuadalupeIsAFeastFrom1988(): void
    {
        self::assertSame(['1987-12-12', 3], self::dayAndGrade($this->us(1987), 'OurLadyOfGuadalupe', 1987));
        self::assertSame(['1988-12-12', 4], self::dayAndGrade($this->us(1988), 'OurLadyOfGuadalupe', 1988));
        self::assertSame(['1998-12-12', 4], self::dayAndGrade($this->us(1998), 'OurLadyOfGuadalupe', 1998));
    }

    public function testBrebeufIsAUsMemorialFrom1972(): void
    {
        self::assertSame(2, self::dayAndGrade($this->us(1971), 'StsJeanBrebeuf', 1971)[1]);
        self::assertSame(3, self::dayAndGrade($this->us(1972), 'StsJeanBrebeuf', 1972)[1]);
    }

    public function testThe1989DecreeIsInForceFrom1989(): void
    {
        $y1989 = $this->us(1989);
        // 3 March 1989 is in Lent, where an optional memorial is kept only as a commemoration
        self::assertSame(['1989-03-03', 1], self::dayAndGrade($y1989, 'StKatharineDrexel', 1989));
        self::assertSame(['2000-03-03', 2], self::dayAndGrade($this->us(2000), 'StKatharineDrexel', 2000));
        self::assertSame('Blessed Katharine Drexel, Virgin', self::nameOf($y1989, 'StKatharineDrexel', 1989));
        self::assertSame(['1989-11-18', 2], self::dayAndGrade($y1989, 'StRoseDuchesne', 1989));
        self::assertStringStartsWith('1989-08-18', self::dateOf($y1989, 'StJaneFrancesDeChantal', 1989));
        self::assertCount(1, self::occurrences($y1989, 'StJaneFrancesDeChantal', 1989));
    }

    public function testSerraOn28August1989GivesWayToStAugustine(): void
    {
        $y1989 = $this->us(1989);
        self::assertFalse(self::has($y1989, 'JuniperoSerra', 1989));
        self::assertStringStartsWith('1989-08-28', self::dateOf($y1989, 'StAugustineHippo', 1989));
    }

    public function testSerraIsOn1JulyFrom1990(): void
    {
        // 1 July 1990 is a Sunday
        self::assertFalse(self::has($this->us(1990), 'JuniperoSerra', 1990));
        self::assertSame(['1991-07-01', 2], self::dayAndGrade($this->us(1991), 'JuniperoSerra', 1991));
    }

    public function testDrexelIsSaintFrom2001(): void
    {
        self::assertSame('Blessed Katharine Drexel, Virgin', self::nameOf($this->us(2000), 'StKatharineDrexel', 2000));
        self::assertSame('Saint Katharine Drexel, Virgin', self::nameOf($this->us(2001), 'StKatharineDrexel', 2001));
    }

    public function testChantalStaysOn18AugustIn2004(): void
    {
        $found = self::occurrences($this->us(2004), 'StJaneFrancesDeChantal', 2004);
        self::assertCount(1, $found);
        self::assertStringStartsWith('2004-08-18', (string) $found[0]['date']);
    }

    public function testChantalIsOn12AugustIn2011(): void
    {
        $found = self::occurrences($this->us(2011), 'StJaneFrancesDeChantal', 2011);
        self::assertCount(1, $found);
        self::assertStringStartsWith('2011-08-12', (string) $found[0]['date']);
    }

    public function testThe1990DecreeIsInForceFrom1991(): void
    {
        $y1990 = $this->us(1990);
        foreach (['MiguelPro', 'JuanDiego'] as $eventKey) {
            self::assertFalse(self::has($y1990, $eventKey, 1990), $eventKey);
        }
        foreach (self::occurrences($y1990, 'StPaulCross', 1990) as $paul) {
            self::assertStringStartsNotWith('1990-10-20', (string) $paul['date']);
        }
        $y1991 = $this->us(1991);
        self::assertSame(['1991-11-23', 2], self::dayAndGrade($y1991, 'MiguelPro', 1991));
        self::assertSame('Blessed Miguel Agustín Pro, Priest and Martyr', self::nameOf($y1991, 'MiguelPro', 1991));
        // 8 December 1991 is a Sunday, so the Immaculate Conception takes 9 December; and 20 October 1991 is a Sunday
        self::assertFalse(self::has($y1991, 'JuanDiego', 1991));
        $y1992 = $this->us(1992);
        self::assertSame(['1992-12-09', 2], self::dayAndGrade($y1992, 'JuanDiego', 1992));
        self::assertSame('Blessed Juan Diego', self::nameOf($y1992, 'JuanDiego', 1992));
        self::assertStringStartsWith('1992-10-20', self::dateOf($y1992, 'StPaulCross', 1992));
    }

    public function testJuanDiegoIsSaintFrom2002(): void
    {
        // 8 December 2002 is a Sunday, so the Immaculate Conception takes 9 December
        self::assertFalse(self::has($this->us(2002), 'JuanDiego', 2002));
        self::assertSame('Saint Juan Diego Cuauhtlatoatzin', self::nameOf($this->us(2003), 'JuanDiego', 2003));
    }

    public function testJuanDiegoComesFromTheGeneralCalendarIn2008(): void
    {
        $found = self::occurrences($this->us(2008), 'JuanDiego', 2008);
        self::assertCount(1, $found);
        self::assertSame('Saint Juan Diego Cuauhtlatoatzin', $found[0]['name']);
    }

    public function testDamienIsOn15AprilIn2000(): void
    {
        // A Lenten Saturday: only the date is checked
        self::assertStringStartsWith('2000-04-15', self::dateOf($this->us(2000), 'StDamienVeuster', 2000));
    }

    public function testDamienIsOn10MayFrom2001(): void
    {
        $y2001 = $this->us(2001);
        self::assertSame(['2001-05-10', 2], self::dayAndGrade($y2001, 'StDamienVeuster', 2001));
        self::assertSame('Blessed Damien de Veuster, Priest', self::nameOf($y2001, 'StDamienVeuster', 2001));
        self::assertSame('Saint Damien de Veuster, Priest', self::nameOf($this->us(2010), 'StDamienVeuster', 2010));
    }

    public function testBessetteIsSaintIn2011(): void
    {
        self::assertSame('[ US ] Blessed André Bessette, Religious', self::nameOf($this->us(2010), 'StAndreBessette', 2010));
        self::assertSame('Saint André Bessette, Religious', self::nameOf($this->us(2011), 'StAndreBessette', 2011));
    }

    public function testCamillusMovesTo18JulyIn2011(): void
    {
        $y2010 = $this->us(2010);
        foreach (self::occurrences($y2010, 'StCamillusDeLellis', 2010) as $camillus) {
            self::assertStringStartsNotWith('2010-07-18', (string) $camillus['date']);
        }
        self::assertStringStartsWith('2010-07-14', self::dateOf($y2010, 'KateriTekakwitha', 2010));
        self::assertStringStartsWith('2011-07-18', self::dateOf($this->us(2011), 'StCamillusDeLellis', 2011));
    }

    public function testThereIsNoDayOfPenanceIn2002(): void
    {
        self::assertFalse(self::has($this->us(2002), 'PrayerUnborn', 2002));
    }

    public function testTheDayOfPenanceAndStVincentShare22JanuaryIn2003(): void
    {
        $y2003 = $this->us(2003);
        self::assertSame(['2003-01-22', 2], self::dayAndGrade($y2003, 'PrayerUnborn', 2003));
        self::assertSame(['2003-01-22', 2], self::dayAndGrade($y2003, 'StVincentDeacon', 2003));
        $penance = self::occurrences($y2003, 'PrayerUnborn', 2003)[0];
        self::assertSame('Day of penance for violations to the dignity of the human person committed through acts of abortion', $penance['name']);
        self::assertSame(['purple'], $penance['color']);
    }

    public function testTheDayOfPenanceMovesFromASundayIn2006(): void
    {
        self::assertSame(['2006-01-23', 2], self::dayAndGrade($this->us(2006), 'PrayerUnborn', 2006));
    }

    public function testIn2011StVincentIsStillOn22January(): void
    {
        $y2011 = $this->us(2011);
        self::assertSame(['2011-01-22', 2], self::dayAndGrade($y2011, 'PrayerUnborn', 2011));
        self::assertStringStartsWith('2011-01-22', self::dateOf($y2011, 'StVincentDeacon', 2011));
    }

    public function testFrom2012TheDayOfPrayerHasItsCurrentName(): void
    {
        $y2012 = $this->us(2012);
        self::assertSame('[ USA ] Day of Prayer for the Legal Protection of Unborn Children', self::nameOf($y2012, 'PrayerUnborn', 2012));
        self::assertCount(1, self::occurrences($y2012, 'PrayerUnborn', 2012));
        // 22 January 2012 is a Sunday, so St Vincent is checked in 2013
        self::assertStringStartsWith('2013-01-23', self::dateOf($this->us(2013), 'StVincentDeacon', 2013));
    }

    public function testThanksgivingCitesItsDecree(): void
    {
        self::assertTrue(self::has($this->us(1970), 'ThanksgivingDay', 1970));
        $us = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/jsondata/sourcedata/rite/roman/calendars/nations/US/US.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($us);
        self::assertIsArray($us['litcal']);
        $dates = [];
        foreach ($us['litcal'] as $row) {
            self::assertIsArray($row);
            self::assertIsArray($row['liturgical_event']);
            self::assertIsArray($row['metadata']);
            if ('ThanksgivingDay' === $row['liturgical_event']['event_key']) {
                self::assertIsArray($row['metadata']['decree'] ?? null);
                $dates[] = $row['metadata']['decree']['date'] ?? null;
            }
        }
        self::assertSame(['1969-06-01'], $dates);
    }

    public function testNoCelebrationIsDoubledInTheYearsAnEditionTakesEffect(): void
    {
        $root = dirname(__DIR__, 2) . '/jsondata/sourcedata/rite/roman/';
        $keys = [];
        foreach (['calendars/nations/US/US.json', 'missals/propriumdesanctis_US_1974/propriumdesanctis_US_1974.json', 'missals/propriumdesanctis_US_1985/propriumdesanctis_US_1985.json', 'missals/propriumdesanctis_US_2011/propriumdesanctis_US_2011.json'] as $file) {
            $data = json_decode((string) file_get_contents($root . $file), true, 512, JSON_THROW_ON_ERROR);
            self::assertIsArray($data);
            $rows = $data['litcal'] ?? $data;
            self::assertIsArray($rows);
            foreach ($rows as $row) {
                self::assertIsArray($row);
                $event = $row['liturgical_event'] ?? $row;
                self::assertIsArray($event);
                self::assertIsString($event['event_key']);
                $keys[$event['event_key']] = true;
            }
        }
        foreach ([1974, 1985, 2011] as $year) {
            $events = $this->us($year);
            foreach (array_keys($keys) as $eventKey) {
                self::assertLessThanOrEqual(1, count(self::occurrences($events, $eventKey, $year)), "{$eventKey} in {$year}");
            }
        }
    }

    /**
     * @param list<array<string,mixed>> $events
     * @return array{0:string,1:mixed}
     */
    private static function dayAndGrade(array $events, string $eventKey, int $year): array
    {
        $found = self::occurrences($events, $eventKey, $year);
        self::assertCount(1, $found, "{$eventKey} in {$year}");
        return [substr((string) $found[0]['date'], 0, 10), $found[0]['grade']];
    }

    private static function purgeEngineCache(): void
    {
        foreach (glob(EngineCache::DIRECTORY . '/v*/[0-9a-f]*.json') ?: [] as $cached) {
            unlink($cached);
        }
    }
}
