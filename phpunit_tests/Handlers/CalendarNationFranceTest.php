<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\LitGrade;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Pins the national calendar of France against the "Calendrier propre de France" of the French Missal of 2021 (#990).
 *
 * The Missal became obligatory in 2022, which is the first year of the celebrations and changes that it introduced.
 */
final class CalendarNationFranceTest extends AbstractHandlerTestCase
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
        $handler = new CalendarHandler(['nation', 'FR', (string) $year]);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
        $response = $handler->handle(
            $this->requestFor('GET', "/calendar/nation/FR/{$year}", ['Accept' => 'application/json'])
        );
        self::assertSame(200, $response->getStatusCode());

        $decoded = $this->decodeJsonBody($response);
        self::assertIsArray($decoded['litcal'] ?? null);

        /** @var array<string,array<string,mixed>> $events */
        $events = array_column($decoded['litcal'], null, 'event_key');
        return $events;
    }

    /**
     * Every line of the printed page, in a year in which each celebration can be held: 2025 for the days that
     * 2026 gives to a Sunday, and the other way round.
     *
     * @return array<string,array{int,string,string,LitGrade,string}>
     */
    public static function printedPage(): array
    {
        return [
            '3 January'    => [2025, '01-03', 'StGenevieve', LitGrade::MEMORIAL_OPT, 'Sainte Geneviève, vierge'],
            'Epiphany'     => [2025, '01-05', 'Epiphany', LitGrade::HIGHER_SOLEMNITY, "L'Épiphanie du Seigneur"],
            'Baptism'      => [2025, '01-12', 'BaptismLord', LitGrade::FEAST_LORD, 'Baptême du Seigneur'],
            '15 January'   => [2025, '01-15', 'StRemi', LitGrade::MEMORIAL_OPT, 'Saint Remi, évêque'],
            '11 February'  => [2025, '02-11', 'OurLadyOfLourdes', LitGrade::MEMORIAL_OPT, 'Bienheureuse Vierge Marie de Lourdes'],
            '14 February'  => [2025, '02-14', 'StsCyrilMethodius', LitGrade::FEAST, "Saints Cyrille, moine, et Méthode, évêque, patrons de l'Europe"],
            '18 February'  => [2025, '02-18', 'StBernadetteSoubirous', LitGrade::MEMORIAL_OPT, 'Sainte Bernadette Soubirous, vierge'],
            '29 April'     => [2025, '04-29', 'StCatherineSiena', LitGrade::FEAST, "Sainte Catherine de Sienne, vierge et docteur de l'Église, patronne de l'Europe"],
            '9 May'        => [2025, '05-09', 'StLouiseDeMarillac', LitGrade::MEMORIAL_OPT, 'Sainte Louise de Marillac'],
            '19 May'       => [2025, '05-19', 'StYves', LitGrade::MEMORIAL_OPT, 'Saint Yves, prêtre'],
            '30 May'       => [2025, '05-30', 'StJoanOfArc', LitGrade::MEMORIAL, "Sainte Jeanne d'Arc, vierge, patronne secondaire de la France"],
            '2 June'       => [2025, '06-02', 'StsPothinusBlandina', LitGrade::MEMORIAL_OPT, 'Saints Pothin, évêque, Blandine, vierge, et leurs compagnons, martyrs'],
            '4 June'       => [2025, '06-04', 'StClotilde', LitGrade::MEMORIAL_OPT, 'Sainte Clotilde'],
            '11 July'      => [2025, '07-11', 'StBenedict', LitGrade::FEAST, "Saint Benoît, abbé, patron de l'Europe"],
            '23 July'      => [2025, '07-23', 'StBridget', LitGrade::FEAST, "Sainte Brigitte, religieuse, patronne de l'Europe"],
            '4 August'     => [2025, '08-04', 'StJeanVianney', LitGrade::MEMORIAL, 'Saint Jean-Marie Vianney, prêtre'],
            '9 August'     => [2025, '08-09', 'StEdithStein', LitGrade::FEAST, "Sainte Thérèse-Bénédicte de la Croix, vierge et martyre, patronne de l'Europe"],
            '15 August'    => [2025, '08-15', 'Assumption', LitGrade::SOLEMNITY, 'Assomption de la Bienheureuse Vierge Marie, patronne principale de la France'],
            '25 August'    => [2025, '08-25', 'StLouis', LitGrade::MEMORIAL, 'Saint Louis'],
            '26 August, 1' => [2025, '08-26', 'StCaesariusArles', LitGrade::MEMORIAL_OPT, "Saint Césaire d'Arles, évêque"],
            '26 August, 2' => [2025, '08-26', 'StJosephCalasanz', LitGrade::MEMORIAL_OPT, 'Saint Joseph de Calasanz, prêtre'],
            '19 September' => [2025, '09-19', 'OurLadyOfLaSalette', LitGrade::MEMORIAL_OPT, 'Bienheureuse Vierge Marie de La Salette'],
            '1 October'    => [2025, '10-01', 'StThereseChildJesus', LitGrade::MEMORIAL, "Sainte Thérèse de l'Enfant-Jésus, vierge et docteur de l'Église, patronne secondaire de la France"],
            'October'      => [2025, '10-26', 'DedicationUnknown', LitGrade::SOLEMNITY, 'Dédicace des églises consacrées dont on ne connaît pas la date de consécration'],
        ];
    }

    #[DataProvider('printedPage')]
    public function testEachCelebrationOfThePrintedPage(int $year, string $monthDay, string $key, LitGrade $grade, string $name): void
    {
        $events = $this->eventsOf($year);

        self::assertArrayHasKey($key, $events);
        self::assertSame("{$year}-{$monthDay}T00:00:00+00:00", $events[$key]['date']);
        self::assertSame($grade->value, $events[$key]['grade']);
        self::assertSame($name, $events[$key]['name']);
    }

    public function testTheAscensionIsOnThursdayAndCorpusChristiOnSunday(): void
    {
        $events = $this->eventsOf(2026);

        self::assertSame('2026-05-14T00:00:00+00:00', $events['Ascension']['date']);
        self::assertSame('2026-06-07T00:00:00+00:00', $events['CorpusChristi']['date']);
        self::assertTrue($events['Ascension']['holy_day_of_obligation']);
        self::assertArrayNotHasKey('holy_day_of_obligation', $events['ImmaculateConception']);
    }

    /**
     * The list that P. Jounel published when the calendar came into force on 1 January 1971:
     * "Calendrier romain général et calendrier propre à la France", La Maison-Dieu 104 (1970), pp. 188-195.
     *
     * @return array<string,array{string,string,LitGrade}>
     */
    public static function calendarOf1971(): array
    {
        return [
            '3 January'    => ['StGenevieve', '01-03', LitGrade::MEMORIAL_OPT],
            '15 January'   => ['StRemi', '01-15', LitGrade::MEMORIAL_OPT],
            '18 February'  => ['StBernadetteSoubirous', '02-18', LitGrade::MEMORIAL_OPT],
            '19 May'       => ['StYves', '05-19', LitGrade::MEMORIAL_OPT],
            '30 May'       => ['StJoanOfArc', '05-30', LitGrade::MEMORIAL],
            '2 June'       => ['StsPothinusBlandina', '06-02', LitGrade::MEMORIAL_OPT],
            '4 June'       => ['StClotilde', '06-04', LitGrade::MEMORIAL_OPT],
            '15 August'    => ['Assumption', '08-15', LitGrade::SOLEMNITY],
            '25 August, 1' => ['StLouis', '08-25', LitGrade::MEMORIAL_OPT],
            '25 August, 2' => ['StJosephCalasanz', '08-25', LitGrade::MEMORIAL_OPT],
            '26 August'    => ['StCaesariusArles', '08-26', LitGrade::MEMORIAL_OPT],
            '1 October'    => ['StThereseChildJesus', '10-01', LitGrade::MEMORIAL],
            '6 November'   => ['DedicationUnknown', '11-06', LitGrade::SOLEMNITY],
        ];
    }

    #[DataProvider('calendarOf1971')]
    public function testEachCelebrationOfTheCalendarOf1971(string $key, string $monthDay, LitGrade $grade): void
    {
        // In 1971 itself 3 January and 30 May (Pentecost) are Sundays.
        $year   = in_array($key, ['StGenevieve', 'StJoanOfArc'], true) ? 1974 : 1971;
        $events = $this->eventsOf($year);

        self::assertArrayHasKey($key, $events);
        self::assertSame("{$year}-{$monthDay}T00:00:00+00:00", $events[$key]['date']);
        self::assertSame($grade->value, $events[$key]['grade']);
    }

    /**
     * A note of the Congregation for Divine Worship allowed the Sunday before All Saints or 25 October (Notitiae 71, 1972, p. 103).
     */
    public function testTheDedicationIsOnTheSundayBeforeAllSaintsSince1972(): void
    {
        self::assertSame('1972-10-29T00:00:00+00:00', $this->eventsOf(1972)['DedicationUnknown']['date']);
    }

    public function testTheCelebrationsOfTheMissalOf2021StartIn2022(): void
    {
        $before = $this->eventsOf(2020);
        $after  = $this->eventsOf(2022);

        foreach (['StLouiseDeMarillac', 'OurLadyOfLaSalette'] as $key) {
            self::assertArrayNotHasKey($key, $before);
            self::assertArrayHasKey($key, $after);
        }
        self::assertSame(LitGrade::MEMORIAL_OPT->value, $before['StLouis']['grade']);
        self::assertSame('2020-08-25T00:00:00+00:00', $before['StJosephCalasanz']['date']);
        self::assertSame(LitGrade::MEMORIAL->value, $after['StLouis']['grade']);
        self::assertSame('2022-08-26T00:00:00+00:00', $after['StJosephCalasanz']['date']);
    }

    /**
     * The title is given as a change of name. As `makePatron` it would put the memorial back on a Sunday (#1155).
     */
    public function testStThereseGivesWayToASunday(): void
    {
        $events = $this->eventsOf(2028);

        self::assertSame('2028-10-01T00:00:00+00:00', $events['OrdSunday26']['date']);
        self::assertArrayNotHasKey('StThereseChildJesus', $events);
        self::assertArrayNotHasKey('StThereseChildJesus_vigil', $events);
    }

    /**
     * Only churches whose date of consecration is unknown celebrate the dedication, so the Sunday stays available.
     */
    public function testTheDedicationIsListedBesideTheSunday(): void
    {
        $events = $this->eventsOf(2027);

        self::assertSame('2027-10-31T00:00:00+00:00', $events['DedicationUnknown']['date']);
        self::assertSame('2027-10-31T00:00:00+00:00', $events['OrdSunday31']['date']);
    }
}
