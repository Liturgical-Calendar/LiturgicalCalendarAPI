<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\LitGrade;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Handlers\EventsHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Pins the national calendar of Poland (#1162) against the calendars that the Polish bishops have printed: the one approved
 * on 16 October 1974 (Prot. 2141/74), which is in the Polish Missal of 1986, and the state of 7 October 2023.
 */
final class CalendarNationPolandTest extends AbstractHandlerTestCase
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
    private function eventsOf(int $year, string $nation = 'PL'): array
    {
        $handler = new CalendarHandler(['nation', $nation, (string) $year]);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
        $response = $handler->handle(
            $this->requestFor('GET', "/calendar/nation/{$nation}/{$year}", ['Accept' => 'application/json'])
        );
        self::assertSame(200, $response->getStatusCode());

        $decoded = $this->decodeJsonBody($response);
        self::assertIsArray($decoded['litcal'] ?? null);

        /** @var array<string,array<string,mixed>> $events */
        $events = array_column($decoded['litcal'], null, 'event_key');
        return $events;
    }

    /**
     * The celebrations of the printed calendar of 2023 that differ from the General Roman Calendar.
     *
     * The year is 2023, or the next one in which the celebration is not impeded.
     *
     * @return array<string,array{int,string,LitGrade,string|null}>
     */
    public static function calendarOf2023(): array
    {
        return [
            'StJozefSebastianPelczar'       => [2023, '01-19', LitGrade::MEMORIAL, 'Święty Józef Sebastian Pelczar, biskup'],
            'StVincentPallotti'             => [2024, '01-22', LitGrade::MEMORIAL_OPT, 'Święty Wincenty Pallotti, prezbiter'],
            'StAngelaMerici'                => [2023, '01-27', LitGrade::MEMORIAL_OPT, null],
            'StCasimir'                     => [2023, '03-04', LitGrade::FEAST, null],
            'StAdalbert'                    => [2023, '04-24', LitGrade::SOLEMNITY, 'Święty Wojciech, biskup i męczennik, główny patron Polski'],
            'StGeorge'                      => [2024, '04-24', LitGrade::MEMORIAL_OPT, null],
            'StAthanasius'                  => [2023, '05-02', LitGrade::MEMORIAL, null],
            'OurLadyQueenOfPoland'          => [2023, '05-03', LitGrade::SOLEMNITY, 'Najświętsza Maryja Panna, Królowa Polski, główna patronka Polski'],
            'StFlorian'                     => [2023, '05-04', LitGrade::MEMORIAL, 'Święty Florian, męczennik'],
            'StStanislawKazimierczyk'       => [2023, '05-05', LitGrade::MEMORIAL_OPT, 'Święty Stanisław Kazimierczyk, prezbiter'],
            'StsPhilipJames'                => [2023, '05-06', LitGrade::FEAST, null],
            'StStanislaus'                  => [2023, '05-08', LitGrade::SOLEMNITY, 'Święty Stanisław, biskup i męczennik, główny patron Polski'],
            'StAndrewBobola'                => [2023, '05-16', LitGrade::FEAST, 'Święty Andrzej Bobola, prezbiter i męczennik, patron Polski'],
            'OurLadyHelpOfChristians'       => [2023, '05-24', LitGrade::MEMORIAL, 'Najświętsza Maryja Panna, Wspomożycielka Wiernych'],
            'StPaulVI'                      => [2023, '05-27', LitGrade::MEMORIAL_OPT, 'Święty Paweł VI, papież'],
            'BlStefanWyszynski'             => [2024, '05-28', LitGrade::MEMORIAL_OPT, 'Błogosławiony Stefan Wyszyński, biskup'],
            'MaryMotherChurch'              => [2023, '05-29', LitGrade::FEAST, 'Najświętsza Maryja Panna, Matka Kościoła'],
            'StUrszulaLedochowska'          => [2024, '05-29', LitGrade::MEMORIAL, 'Święta Urszula Ledóchowska, dziewica'],
            'StJohnSarkander'               => [2023, '05-30', LitGrade::MEMORIAL_OPT, 'Święty Jan Sarkander, prezbiter i męczennik'],
            'StZdislava'                    => [2023, '05-30', LitGrade::MEMORIAL_OPT, 'Święta Zdzisława'],
            'StJadwigaQueen'                => [2026, '06-08', LitGrade::MEMORIAL, 'Święta Jadwiga Królowa'],
            'BlAntoniNowowiejskiCompanions' => [2023, '06-12', LitGrade::MEMORIAL_OPT, 'Błogosławieni Antoni Julian Nowowiejski, biskup, i Towarzysze, męczennicy'],
            'BlMichalKozal'                 => [2023, '06-14', LitGrade::MEMORIAL, 'Błogosławiony Michał Kozal, biskup i męczennik'],
            'StAlbertChmielowski'           => [2024, '06-17', LitGrade::MEMORIAL, 'Święty Brat Albert Chmielowski, zakonnik'],
            'StZygmuntGorazdowski'          => [2023, '06-26', LitGrade::MEMORIAL_OPT, 'Święty Zygmunt Gorazdowski, prezbiter'],
            'StOttoBamberg'                 => [2023, '07-01', LitGrade::MEMORIAL_OPT, 'Święty Otton, biskup'],
            'StMariaGoretti'                => [2023, '07-05', LitGrade::MEMORIAL_OPT, null],
            'BlMariaTeresaLedochowska'      => [2023, '07-06', LitGrade::MEMORIAL, 'Błogosławiona Maria Teresa Ledóchowska, dziewica'],
            'StJohnDukla'                   => [2023, '07-08', LitGrade::MEMORIAL, 'Święty Jan z Dukli, prezbiter'],
            'StBrunoQuerfurt'               => [2023, '07-12', LitGrade::MEMORIAL, 'Święty Brunon Bonifacy z Kwerfurtu, biskup i męczennik'],
            'StsAndrewZoerardBenedict'      => [2023, '07-13', LitGrade::MEMORIAL, 'Święci Andrzej Świerad i Benedykt, pustelnicy'],
            'StHenry'                       => [2023, '07-14', LitGrade::MEMORIAL_OPT, null],
            'OurLadyOfMountCarmel'          => [2024, '07-16', LitGrade::MEMORIAL, null],
            'StSzymonLipnica'               => [2023, '07-18', LitGrade::MEMORIAL_OPT, 'Święty Szymon z Lipnicy, prezbiter'],
            'BlCzeslaw'                     => [2023, '07-20', LitGrade::MEMORIAL_OPT, 'Błogosławiony Czesław, prezbiter'],
            'StApollinaris'                 => [2023, '07-21', LitGrade::MEMORIAL_OPT, null],
            'StKinga'                       => [2023, '07-24', LitGrade::MEMORIAL, 'Święta Kinga, dziewica'],
            'StSharbelMakhluf'              => [2023, '07-28', LitGrade::MEMORIAL_OPT, null],
            'StHyacinthPoland'              => [2023, '08-17', LitGrade::MEMORIAL, 'Święty Jacek, prezbiter'],
            'OurLadyOfCzestochowa'          => [2023, '08-26', LitGrade::SOLEMNITY, 'Najświętsza Maryja Panna Częstochowska'],
            'BlMariaStellaCompanions'       => [2023, '09-04', LitGrade::MEMORIAL_OPT, 'Błogosławione Maria Stella i Towarzyszki, dziewice i męczennice'],
            'StMelchiorGrodziecki'          => [2023, '09-07', LitGrade::MEMORIAL_OPT, 'Święty Melchior Grodziecki, prezbiter i męczennik'],
            'StZygmuntFelinski'             => [2024, '09-17', LitGrade::MEMORIAL_OPT, 'Święty Zygmunt Szczęsny Feliński, biskup'],
            'StStanislausKostka'            => [2023, '09-18', LitGrade::FEAST, 'Święty Stanisław Kostka, zakonnik, patron Polski'],
            'StsLawrenceRuiz'               => [2023, '09-26', LitGrade::MEMORIAL_OPT, null],
            'StWenceslaus'                  => [2023, '09-28', LitGrade::MEMORIAL, null],
            'StFaustinaKowalska'            => [2023, '10-05', LitGrade::MEMORIAL, null],
            'StDenis'                       => [2023, '10-09', LitGrade::MEMORIAL_OPT, null],
            'StJohnLeonardi'                => [2023, '10-09', LitGrade::MEMORIAL_OPT, null],
            'BlJanBeyzym'                   => [2023, '10-12', LitGrade::MEMORIAL_OPT, 'Błogosławiony Jan Beyzym, prezbiter'],
            'BlHonoratKozminski'            => [2023, '10-13', LitGrade::MEMORIAL, 'Błogosławiony Honorat Koźmiński, prezbiter'],
            'StMargaretAlacoque'            => [2023, '10-14', LitGrade::MEMORIAL_OPT, null],
            'StHedwig'                      => [2023, '10-16', LitGrade::MEMORIAL, null],
            'StJohnKanty'                   => [2023, '10-20', LitGrade::MEMORIAL, null],
            'StJohnPaulII'                  => [2024, '10-22', LitGrade::MEMORIAL, 'Święty Jan Paweł II, papież'],
            'StJozefBilczewski'             => [2023, '10-23', LitGrade::MEMORIAL_OPT, 'Święty Józef Bilczewski, biskup'],
            'DedicationUnknown'             => [2023, '10-29', LitGrade::SOLEMNITY, 'Rocznica poświęcenia kościoła własnego, którego data poświęcenia jest nieznana'],
            'FirstMartyrsPoland'            => [2023, '11-13', LitGrade::MEMORIAL, 'Święci Benedykt, Jan, Mateusz, Izaak i Krystyn, pierwsi męczennicy Polski'],
            'DedicationStsPeterPaul'        => [2023, '11-16', LitGrade::MEMORIAL_OPT, null],
            'BlKarolinaKozka'               => [2023, '11-18', LitGrade::MEMORIAL, 'Błogosławiona Karolina Kózkówna, dziewica i męczennica'],
            'StRafalKalinowski'             => [2023, '11-20', LitGrade::MEMORIAL, 'Święty Rafał Kalinowski, prezbiter'],
            'StBarbara'                     => [2023, '12-04', LitGrade::MEMORIAL_OPT, 'Święta Barbara, dziewica i męczennica'],
        ];
    }

    #[DataProvider('calendarOf2023')]
    public function testEachCelebrationOfTheCalendarOf2023(int $year, string $monthDay, LitGrade $grade, ?string $name): void
    {
        $key = (string) $this->dataName();
        // The calendar of a year starts with the Advent of the year before
        $events = $this->eventsOf($monthDay > '12-03' ? $year + 1 : $year);

        self::assertArrayHasKey($key, $events);
        self::assertSame("{$year}-{$monthDay}T00:00:00+00:00", $events[$key]['date']);
        self::assertSame($grade->value, $events[$key]['grade']);
        if (null !== $name) {
            self::assertSame($name, $events[$key]['name']);
        }
    }

    /** St Adalbert, transferred from Sunday 23 April 2023, takes the place of the memorials of the 24th. */
    public function testATransferredSolemnityImpedesTheMemorialsOfItsNewDay(): void
    {
        $events = $this->eventsOf(2023);

        self::assertSame('2023-04-24T00:00:00+00:00', $events['StAdalbert']['date']);
        self::assertArrayNotHasKey('StGeorge', $events);
        self::assertArrayNotHasKey('StFidelisSigmaringen', $events);
    }

    /**
     * The national celebrations of the calendar approved in 1974, with those added up to 1976. In 1976 no other date than
     * 16 May, 18 July, 3 October and 10 October is a Sunday.
     */
    public function testTheCalendarOf1974(): void
    {
        $expected = [
            'StAngelaMerici'           => ['01-27', LitGrade::MEMORIAL_OPT],
            'StCasimir'                => ['03-04', LitGrade::FEAST],
            'OurLadyQueenOfPoland'     => ['05-03', LitGrade::SOLEMNITY],
            'StFlorian'                => ['05-04', LitGrade::MEMORIAL],
            'StsPhilipJames'           => ['05-06', LitGrade::FEAST],
            'StStanislaus'             => ['05-08', LitGrade::SOLEMNITY],
            'OurLadyHelpOfChristians'  => ['05-24', LitGrade::MEMORIAL],
            'MaryMotherChurch'         => ['06-07', LitGrade::FEAST],
            'BlBogumil'                => ['06-10', LitGrade::MEMORIAL],
            'BlJolanta'                => ['06-15', LitGrade::MEMORIAL],
            'ImmaculateHeart'          => ['06-26', LitGrade::MEMORIAL],
            'StOttoBamberg'            => ['07-01', LitGrade::MEMORIAL_OPT],
            'StMariaGoretti'           => ['07-05', LitGrade::MEMORIAL_OPT],
            'BlMariaTeresaLedochowska' => ['07-06', LitGrade::MEMORIAL],
            'StBrunoQuerfurt'          => ['07-12', LitGrade::MEMORIAL],
            'StsAndrewZoerardBenedict' => ['07-13', LitGrade::MEMORIAL],
            'StHenry'                  => ['07-14', LitGrade::MEMORIAL_OPT],
            'OurLadyOfMountCarmel'     => ['07-16', LitGrade::MEMORIAL],
            'BlCzeslaw'                => ['07-20', LitGrade::MEMORIAL],
            'StKinga'                  => ['07-24', LitGrade::MEMORIAL],
            'StHyacinthPoland'         => ['08-17', LitGrade::MEMORIAL],
            'OurLadyOfCzestochowa'     => ['08-26', LitGrade::SOLEMNITY],
            'BlBronislawa'             => ['09-01', LitGrade::MEMORIAL],
            'StMelchiorGrodziecki'     => ['09-07', LitGrade::MEMORIAL_OPT],
            'StStanislausKostka'       => ['09-18', LitGrade::FEAST],
            'BlLadislausGielniow'      => ['09-25', LitGrade::MEMORIAL],
            'StWenceslaus'             => ['09-28', LitGrade::MEMORIAL],
            'BlWincentyKadlubek'       => ['10-09', LitGrade::MEMORIAL],
            'StMargaretAlacoque'       => ['10-14', LitGrade::MEMORIAL_OPT],
            'StHedwig'                 => ['10-16', LitGrade::MEMORIAL],
            'StJohnKanty'              => ['10-20', LitGrade::MEMORIAL],
            'BlJakubStrzemie'          => ['10-21', LitGrade::MEMORIAL],
            'DedicationUnknown'        => ['10-31', LitGrade::SOLEMNITY],
            'FirstMartyrsPoland'       => ['11-13', LitGrade::MEMORIAL],
            'DedicationStsPeterPaul'   => ['11-18', LitGrade::MEMORIAL_OPT],
            'BlSalomea'                => ['11-19', LitGrade::MEMORIAL],
        ];
        $events   = $this->eventsOf(1976);

        foreach ($expected as $key => [$monthDay, $grade]) {
            self::assertArrayHasKey($key, $events);
            self::assertSame("1976-{$monthDay}T00:00:00+00:00", $events[$key]['date'], $key);
            self::assertSame($grade->value, $events[$key]['grade'], $key);
        }
    }

    /**
     * The decree of 14 March 2017 (Prot. 510/16, Akta KEP 29, pp. 36-37) left fifteen celebrations to the dioceses
     * and made the memorial of Blessed Ceslaus optional.
     */
    public function testTheDecreeOf2017(): void
    {
        $removed = [
            'BlWincentyLewoniukCompanions',
            'BlJerzyMatulewicz',
            'BlBoleslawaLament',
            'BlBogumil',
            'BlJolanta',
            'BlEdmundBojanowski',
            'BlBronislawa',
            'BlAnielaSalawa',
            'BlLadislausGielniow',
            'BlWincentyKadlubek',
            'BlMariaAngelaTruszkowska',
            'BlJakubStrzemie',
            'BlSalomea',
            'BlMariaSiedliska', 'BlRafalChylinski'
        ];
        // Some of them fall on a Sunday, or are otherwise impeded, in 2015 or in 2016
        $before = $this->eventsOf(2015) + $this->eventsOf(2016);
        $after  = $this->eventsOf(2018) + $this->eventsOf(2019);

        foreach ($removed as $key) {
            self::assertArrayHasKey($key, $before);
            self::assertArrayNotHasKey($key, $after);
        }
        self::assertSame(LitGrade::MEMORIAL->value, $before['BlCzeslaw']['grade']);
        self::assertSame(LitGrade::MEMORIAL_OPT->value, $after['BlCzeslaw']['grade']);
        self::assertSame('2015-01-29T00:00:00+00:00', $before['StAngelaMerici']['date']);
        self::assertSame('2015-10-10T00:00:00+00:00', $before['StDenis']['date']);
        self::assertSame('2018-01-27T00:00:00+00:00', $after['StAngelaMerici']['date']);
        self::assertSame('2018-10-09T00:00:00+00:00', $after['StDenis']['date']);
    }

    /**
     * @return array<string,array{string,int,string}>
     */
    public static function transferredSolemnities(): array
    {
        return [
            '3 May on a Sunday, until 1990 on Saturday'       => ['OurLadyQueenOfPoland', 1987, '05-02'],
            '3 May on a Sunday, from 1991 on Monday'          => ['OurLadyQueenOfPoland', 2009, '05-04'],
            'conceded for 2015 (Prot. 368/14)'                => ['OurLadyQueenOfPoland', 2015, '05-02'],
            'conceded for 2020 (Prot. 211/19)'                => ['OurLadyQueenOfPoland', 2020, '05-02'],
            'conceded for 2026'                               => ['OurLadyQueenOfPoland', 2026, '05-02'],
            '8 May on a Sunday'                               => ['StStanislaus', 2022, '05-09'],
            '8 May on the Ascension, before 1991'             => ['StStanislaus', 1986, '05-09'],
            '8 May on the Ascension'                          => ['StStanislaus', 1997, '05-09'],
            '23 April on a Sunday, until 1990'                => ['StAdalbert', 1989, '04-22'],
            '23 April on a Sunday'                            => ['StAdalbert', 2023, '04-24'],
            '23 April on the Second Sunday of Easter'         => ['StAdalbert', 2017, '04-24'],
            '23 April in the Easter octave'                   => ['StAdalbert', 2019, '04-29'],
            '23 April on Easter Sunday'                       => ['StAdalbert', 2000, '05-01'],
            '23 April on Holy Saturday'                       => ['StAdalbert', 2011, '05-02'],
            '23 April on Good Friday, and 3 May also impeded' => ['StAdalbert', 2038, '05-04'],
        ];
    }

    #[DataProvider('transferredSolemnities')]
    public function testTheSolemnitiesThatAreTransferred(string $key, int $year, string $monthDay): void
    {
        self::assertSame("{$year}-{$monthDay}T00:00:00+00:00", $this->eventsOf($year)[$key]['date']);
    }

    public function testIn2026StAthanasiusIsMovedAndIsOptionalWithStFlorian(): void
    {
        $events = $this->eventsOf(2026);

        foreach (['StAthanasius', 'StFlorian'] as $key) {
            self::assertSame('2026-05-04T00:00:00+00:00', $events[$key]['date']);
            self::assertSame(LitGrade::MEMORIAL_OPT->value, $events[$key]['grade']);
        }
    }

    public function testCorpusChristiIsOnThursdayAndTheAscensionOnSunday(): void
    {
        $events = $this->eventsOf(2023);

        self::assertSame('2023-01-06T00:00:00+00:00', $events['Epiphany']['date']);
        self::assertSame('2023-05-21T00:00:00+00:00', $events['Ascension']['date']);
        self::assertSame('2023-06-01T00:00:00+00:00', $events['JesusChristEternalHighPriest']['date']);
        self::assertSame('2023-06-08T00:00:00+00:00', $events['CorpusChristi']['date']);
    }

    /**
     * 11 April, the day of St Stanislaus in the General Roman Calendar, is a weekday in Poland.
     */
    public function testTheDayThatAMovedMemorialLeavesIsAWeekday(): void
    {
        $onThatDay = array_filter(
            $this->eventsOf(2024),
            static fn (array $event): bool => $event['date'] === '2024-04-11T00:00:00+00:00'
        );

        self::assertSame(['EasterWeekday2Thursday'], array_keys($onThatDay));
    }

    /**
     * When two memorials on the same day become optional, the weekday can be celebrated too: on 17 June 2023, St Brother
     * Albert Chmielowski and the Immaculate Heart of the Blessed Virgin Mary.
     */
    public function testTwoMemorialsThatBecomeOptionalLeaveRoomForTheWeekday(): void
    {
        $events = $this->eventsOf(2023);

        foreach (['StAlbertChmielowski', 'ImmaculateHeart'] as $key) {
            self::assertSame('2023-06-17T00:00:00+00:00', $events[$key]['date']);
            self::assertSame(LitGrade::MEMORIAL_OPT->value, $events[$key]['grade']);
        }
        self::assertSame('2023-06-17T00:00:00+00:00', $events['OrdWeekday10Saturday']['date'] ?? null);
    }

    /**
     * Thanksgiving Day is offered beside the celebration of the day: in 2018 the USCCB calendar prints it in brackets
     * under St Cecilia, who stays an obligatory memorial.
     */
    public function testThanksgivingDayStandsBesideStCecilia(): void
    {
        $events = $this->eventsOf(2018, 'US');

        self::assertSame('2018-11-22T00:00:00+00:00', $events['StCecilia']['date']);
        self::assertSame(LitGrade::MEMORIAL->value, $events['StCecilia']['grade']);
        self::assertSame('2018-11-22T00:00:00+00:00', $events['ThanksgivingDay']['date'] ?? null);
        self::assertTrue($events['ThanksgivingDay']['only_where_applicable'] ?? false);
    }

    /**
     * When 27 May is impeded, as by the feast of Christ the Eternal High Priest in 2021, St Paul VI doesn't go back to 29 May.
     */
    public function testACelebrationMovedToAnImpededDayIsNotKeptOnItsFormerDay(): void
    {
        self::assertArrayNotHasKey('StPaulVI', $this->eventsOf(2021));
    }

    /**
     * In 2019 St Adalbert was on 29 April, the feast of St Catherine of Siena.
     */
    public function testATransferredSolemnityTakesTheDayOfAFeast(): void
    {
        self::assertArrayNotHasKey('StCatherineSiena', $this->eventsOf(2019));
    }

    /** A change of rank can concern an event of the temporale, which the catalog keeps apart (the Immaculate Heart). */
    public function testTheEventsCatalogIsServed(): void
    {
        $response = ( new EventsHandler(['nation', 'PL']) )
            ->handle($this->requestFor('GET', '/events/nation/PL', ['Accept' => 'application/json', 'Accept-Language' => 'pl-PL']));

        self::assertSame(200, $response->getStatusCode());
        $grades = array_column($this->decodeJsonBody($response)['litcal_events'], 'grade', 'event_key');
        self::assertSame(LitGrade::MEMORIAL->value, $grades['ImmaculateHeart']);
        self::assertSame(LitGrade::SOLEMNITY->value, $grades['OurLadyQueenOfPoland']);
    }

    /**
     * From 30 November 2003, the First Sunday of Advent, the Ascension is on Sunday, and three solemnities are no longer
     * holy days of obligation (Prot. 1784/01/L, 4 March 2003).
     */
    public function testTheAscensionAndTheHolyDaysBefore30November2003(): void
    {
        $before = $this->eventsOf(2003);
        self::assertSame('2003-05-29T00:00:00+00:00', $before['Ascension']['date']);
        self::assertArrayHasKey('Easter7', $before);
        foreach (['Ascension', 'ImmaculateConception', 'StJoseph', 'StsPeterPaulAp', 'Epiphany', 'CorpusChristi', 'Assumption'] as $key) {
            self::assertTrue($before[$key]['holy_day_of_obligation'] ?? null, $key);
        }

        $after = $this->eventsOf(2004);
        self::assertSame('2004-05-23T00:00:00+00:00', $after['Ascension']['date']);
        self::assertSame('2003-12-08T00:00:00+00:00', $after['ImmaculateConception']['date']);
        foreach (['ImmaculateConception', 'StJoseph', 'StsPeterPaulAp'] as $key) {
            self::assertNull($after[$key]['holy_day_of_obligation'] ?? null, $key);
        }
        foreach (['Epiphany', 'CorpusChristi', 'Assumption'] as $key) {
            self::assertTrue($after[$key]['holy_day_of_obligation'] ?? null, $key);
        }
    }
}
