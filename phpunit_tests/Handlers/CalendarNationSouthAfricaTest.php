<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\LitGrade;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use PHPUnit\Framework\Attributes\DataProvider;
use LiturgicalCalendar\Tests\Support\MessageTexts;

/**
 * Pins the national calendar of Southern Africa against the Order of the Celebration of the Mass and the Liturgy of Hours
 * for the 2026-2027 Liturgical Year, published by the Southern African Catholic Bishops' Conference (SACBC): the movable
 * feasts on p. 4, the proper calendar on pp. 29-30, the transferred solemnities and holy days on pp. 33-34, and
 * the feast of the Eternal High Priest on p. 180.
 *
 * The Ascension and the Assumption are on a Sunday by the indult of 12 November 2015 (Prot. 291/15, Notitiae 2015 p. 334).
 * Bl Benedict Daswa was granted as an optional memorial on 3 December 2015 (Prot. 681/15, Notitiae 2015 p. 334).
 * The Ascension was a holy day of obligation until that indult (SACBC, Complementary Norms to the Code, April 2006, quoted in
 * the Statutes for the Clergy of the Archdiocese of Johannesburg, 5.4.3.2).
 * 15 August replaced 1 January as a holy day of obligation on 22 September 2006 (Prot. 275/06/L, Notitiae 2007 p. 40).
 */
final class CalendarNationSouthAfricaTest extends AbstractHandlerTestCase
{
    /** @var array<string,mixed> */
    private array $savedServer = [];

    protected function setUp(): void
    {
        parent::setUp();
        // Router::isLocalhost() bypasses the engine cache, so these assertions always see a freshly computed calendar.
        $this->savedServer      = $_SERVER;
        $_SERVER['SERVER_NAME'] = 'localhost';
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->savedServer;
        parent::tearDown();
    }

    /**
     * @return array<string,array<string,mixed>> The liturgical events of the calendar, by event_key.
     */
    private function eventsOf(int $year): array
    {
        $handler = new CalendarHandler(['nation', 'ZA', (string) $year]);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
        $response = $handler->handle(
            $this->requestFor('GET', "/calendar/nation/ZA/{$year}", ['Accept' => 'application/json'])
        );
        self::assertSame(200, $response->getStatusCode());

        $decoded = $this->decodeJsonBody($response);
        self::assertIsArray($decoded['litcal'] ?? null);

        /** @var array<string,array<string,mixed>> $events */
        $events = array_column($decoded['litcal'], null, 'event_key');
        return $events;
    }

    private static function dateOf(mixed $event): string
    {
        self::assertIsArray($event);
        self::assertIsString($event['date'] ?? null);
        return substr($event['date'], 0, 10);
    }

    /**
     * The proper calendar as the Ordo prints it. A celebration with no rank printed is an optional memorial.
     *
     * The liturgical year is one in which the celebration is not impeded.
     *
     * @return array<string,array{int,string,LitGrade}>
     */
    public static function properCalendar(): array
    {
        return [
            'StAdrianOfCanterbury'    => [2027, '2027-01-09', LitGrade::MEMORIAL_OPT],
            'BlCyprianMichaelTansi'   => [2027, '2027-01-20', LitGrade::MEMORIAL_OPT],
            'BlBenedictDaswa'         => [2027, '2027-02-01', LitGrade::MEMORIAL],
            'StAlexanderOfAlexandria' => [2028, '2028-02-26', LitGrade::MEMORIAL_OPT],
            'StBenedictTheAfrican'    => [2035, '2035-04-04', LitGrade::MEMORIAL_OPT],
            'StZenoOfVerona'          => [2027, '2027-04-12', LitGrade::MEMORIAL_OPT],
            'StMarcellinusOfEmbrun'   => [2027, '2027-04-20', LitGrade::MEMORIAL_OPT],
            'StPiusV'                 => [2027, '2027-04-28', LitGrade::MEMORIAL_OPT],
            'OurLadyMotherOfAfrica'   => [2027, '2027-04-30', LitGrade::FEAST],
            'MaryHelpOfChristians'    => [2027, '2027-05-24', LitGrade::MEMORIAL],
            'BlJosephGerard'          => [2027, '2027-05-29', LitGrade::MEMORIAL_OPT],
            'StOnuphrius'             => [2028, '2028-06-12', LitGrade::MEMORIAL_OPT],
            'StVictorIPope'           => [2027, '2027-07-28', LitGrade::MEMORIAL_OPT],
            'StJustinDeJacobis'       => [2027, '2027-07-30', LitGrade::MEMORIAL_OPT],
            'BlIsidoreBakanja'        => [2027, '2027-08-12', LitGrade::MEMORIAL_OPT],
            'Assumption'              => [2027, '2027-08-15', LitGrade::SOLEMNITY],
            'BlVictoriaRasoamanarivo' => [2027, '2027-08-18', LitGrade::MEMORIAL_OPT],
            'StsMauriceCompanions'    => [2027, '2027-09-22', LitGrade::MEMORIAL_OPT],
            'StDanielComboni'         => [2028, '2028-10-10', LitGrade::MEMORIAL],
            'BlsDaudiOkeloJildoIrwa'  => [2027, '2027-10-20', LitGrade::MEMORIAL_OPT],
            'AllSaintsOfAfrica'       => [2027, '2027-11-06', LitGrade::MEMORIAL],
            'BlClementineAnuarite'    => [2027, '2026-12-01', LitGrade::MEMORIAL_OPT],
        ];
    }

    #[DataProvider('properCalendar')]
    public function testProperCalendarOfTheOrdo(int $year, string $date, LitGrade $grade): void
    {
        $key    = (string) $this->dataName();
        $events = $this->eventsOf($year);
        self::assertArrayHasKey($key, $events);
        self::assertSame($date, self::dateOf($events[$key]));
        self::assertSame($grade->value, $events[$key]['grade']);
    }

    /**
     * @return array<string,array{string,string}>
     */
    public static function movableFeasts(): array
    {
        return [
            'Epiphany'       => ['Epiphany', '2027-01-03'],
            'Baptism'        => ['BaptismLord', '2027-01-10'],
            'Ash Wednesday'  => ['AshWednesday', '2027-02-10'],
            'Easter'         => ['Easter', '2027-03-28'],
            'Ascension'      => ['Ascension', '2027-05-09'],
            'Pentecost'      => ['Pentecost', '2027-05-16'],
            'Trinity'        => ['Trinity', '2027-05-23'],
            'Corpus Christi' => ['CorpusChristi', '2027-05-30'],
            'Sacred Heart'   => ['SacredHeart', '2027-06-04'],
            'Christ King'    => ['ChristKing', '2027-11-21'],
        ];
    }

    #[DataProvider('movableFeasts')]
    public function testMovableFeastsOfTheOrdo(string $key, string $date): void
    {
        $events = $this->eventsOf(2027);
        self::assertArrayHasKey($key, $events);
        self::assertSame($date, self::dateOf($events[$key]));
    }

    /**
     * @return array<string,array{int,string,string}>
     */
    public static function transferredSolemnities(): array
    {
        return [
            'Ascension, before the indult of 12 November 2015'  => [2015, 'Ascension', '2015-05-14'],
            'Ascension, the first year of the indult'           => [2016, 'Ascension', '2016-05-08'],
            'Assumption, before the indult of 12 November 2015' => [2015, 'Assumption', '2015-08-15'],
            'Assumption, the first year of the indult'          => [2016, 'Assumption', '2016-08-21'],
            'Assumption, from a Saturday'                       => [2026, 'Assumption', '2026-08-16'],
            'Assumption, already on a Sunday'                   => [2027, 'Assumption', '2027-08-15'],
            'All Saints, already on a Sunday'                   => [2026, 'AllSaints', '2026-11-01'],
            'All Saints, from a Monday'                         => [2027, 'AllSaints', '2027-11-07'],
        ];
    }

    #[DataProvider('transferredSolemnities')]
    public function testSolemnitiesTransferredToTheSundayAfter(int $year, string $key, string $date): void
    {
        $events = $this->eventsOf($year);
        self::assertArrayHasKey($key, $events);
        self::assertSame($date, self::dateOf($events[$key]));
    }

    public function testTheTransferredAssumptionIsThePatronalFeast(): void
    {
        $events = $this->eventsOf(2026);
        self::assertSame(
            'The Assumption of the Blessed Virgin Mary, Patronal Feast of Southern Africa',
            $events['Assumption']['name'] ?? null
        );
    }

    /**
     * @return array<string,array{int,string}>
     */
    public static function eternalHighPriest(): array
    {
        return [
            'the first year after the circular letter of 2012' => [2013, '2013-05-30'],
            'meets the Visitation'                             => [2018, '2018-05-31'],
            'the Ordo, p. 180'                                 => [2027, '2027-05-27'],
        ];
    }

    #[DataProvider('eternalHighPriest')]
    public function testEternalHighPriestIsOnTheThursdayBeforeCorpusChristi(int $year, string $date): void
    {
        $events = $this->eventsOf($year);
        self::assertArrayHasKey('JesusChristEternalHighPriest', $events);
        self::assertSame($date, self::dateOf($events['JesusChristEternalHighPriest']));
        self::assertSame(LitGrade::FEAST_LORD->value, $events['JesusChristEternalHighPriest']['grade']);
    }

    /**
     * Ordo p. 180: "The memorial of St Augustine of Canterbury, Bishop, is not celebrated this year."
     */
    public function testEternalHighPriestOfTheOrdoFor2027(): void
    {
        $events = $this->eventsOf(2027);
        self::assertArrayNotHasKey('StAugustineCanterbury', $events);
        $readings = $events['JesusChristEternalHighPriest']['readings'] ?? null;
        self::assertIsArray($readings);
        self::assertSame('Jeremiah 31:31-34', $readings['first_reading'] ?? null);
        self::assertSame('Mark 14:22-25', $readings['gospel'] ?? null);
    }

    public function testEternalHighPriestIsNotCelebratedBeforeTheCircularLetter(): void
    {
        self::assertArrayNotHasKey('JesusChristEternalHighPriest', $this->eventsOf(2012));
    }

    public function testBenedictDaswaIsNotCelebratedBeforeTheGrantOf2015(): void
    {
        self::assertArrayNotHasKey('BlBenedictDaswa', $this->eventsOf(2015));
    }

    /**
     * @return array<string,array{int,LitGrade}>
     */
    public static function benedictDaswa(): array
    {
        return [
            'the first year after the grant of 3 December 2015' => [2016, LitGrade::MEMORIAL_OPT],
            'the first year as a memorial'                      => [2017, LitGrade::MEMORIAL],
        ];
    }

    #[DataProvider('benedictDaswa')]
    public function testBenedictDaswaIsAnOptionalMemorialAndThenAMemorial(int $year, LitGrade $grade): void
    {
        $events = $this->eventsOf($year);
        self::assertArrayHasKey('BlBenedictDaswa', $events);
        self::assertSame("{$year}-02-01", self::dateOf($events['BlBenedictDaswa']));
        self::assertSame($grade->value, $events['BlBenedictDaswa']['grade']);
        self::assertSame('Blessed Benedict Daswa, Martyr', $events['BlBenedictDaswa']['name'] ?? null);
    }

    public function testTheMessageOfStPiusVCitesTheConference(): void
    {
        $handler = new CalendarHandler(['nation', 'ZA', '2027']);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
        $decoded = $this->decodeJsonBody($handler->handle(
            $this->requestFor('GET', '/calendar/nation/ZA/2027', ['Accept' => 'application/json'])
        ));
        self::assertIsArray($decoded['messages'] ?? null);

        $messages = array_values(array_filter(
            MessageTexts::of($decoded['messages']),
            static fn (mixed $message): bool => is_string($message) && str_contains($message, 'Pius V') && str_contains($message, 'to make room for')
        ));
        self::assertCount(1, $messages);
        self::assertStringContainsString("as per a decree of the Bishops' Conference, to make room for '<i>Our Lady, Mother of Africa</i>'", $messages[0]);
    }

    /**
     * The holy days of obligation that are not on a Sunday, by liturgical year: Christmas is the one of the civil year before.
     *
     * @return array<string,array{int,string[]}>
     */
    public static function holyDaysOnWeekdays(): array
    {
        return [
            'before the grant of 22 September 2006'          => [2003, ['Christmas', 'MaryMotherOfGod', 'Ascension']],
            '15 August 2006, five weeks before the grant'    => [2006, ['Ascension']],
            'the first liturgical year after the grant'      => [2007, ['Christmas', 'Ascension', 'Assumption']],
            'the last year with the Assumption on 15 August' => [2015, ['Christmas', 'Ascension', 'Assumption']],
            'the first year with the Assumption on a Sunday' => [2016, ['Christmas']],
            'the Ordo, p. 34'                                => [2027, ['Christmas']],
        ];
    }

    /**
     * @param string[] $expected
     */
    #[DataProvider('holyDaysOnWeekdays')]
    public function testHolyDaysOfObligationBesidesSundays(int $year, array $expected): void
    {
        $days = [];
        foreach ($this->eventsOf($year) as $key => $event) {
            if (( $event['holy_day_of_obligation'] ?? false ) === true && ( new \DateTimeImmutable(self::dateOf($event)) )->format('N') !== '7') {
                $days[] = $key;
            }
        }
        self::assertSame($expected, array_values(array_filter($days, static fn (string $key): bool => !str_ends_with($key, '_vigil'))));
    }
}
