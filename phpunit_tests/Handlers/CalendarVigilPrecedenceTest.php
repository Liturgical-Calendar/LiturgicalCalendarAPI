<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use LiturgicalCalendar\Api\Models\Calendar\LiturgicalEventCollection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use LiturgicalCalendar\Tests\Support\MessageTexts;

/**
 * The evening of a day that is itself a celebration, before a Sunday or a Solemnity: which day has the evening Mass,
 * and which has Evening Prayer (#1195).
 *
 * - Evening Prayer goes to the day ranked higher in the Table of Liturgical Days, and to the current day when they rank
 *   alike (GNLY n. 61).
 * - The evening Mass goes to the day of precept, whatever the grades of the two days: "praecedentia semper danda est
 *   celebrationi, quae est de praecepto servanda, independenter a gradu liturgico duarum celebrationum occurrentium"
 *   (Notitiae 20 [1984] 603; register entry N1984-219-p25-1). When neither is of precept, the Mass follows Evening
 *   Prayer (Notitiae 10 [1974] 223, n. 2; register entry N1974-093-094-p76-1).
 *
 * The seven cases are those the Congregation resolved for the liturgical year 1984-1985 (Notitiae 20 [1984] 604-605),
 * which is the liturgical year 1985 of the API.
 *
 * @see https://www.cultodivino.va/content/dam/cultodivino/rivista-notitiae/1980/notitiae-20-(1984)/Notitiae-219-1984.pdf
 * @see https://www.cultodivino.va/content/dam/cultodivino/rivista-notitiae/1970/notitiae-10-(1974)/Notitiae-093-094-1974.pdf
 */
#[CoversClass(CalendarHandler::class)]
#[CoversClass(LiturgicalEventCollection::class)]
final class CalendarVigilPrecedenceTest extends AbstractHandlerTestCase
{
    /** @var array<string, mixed> */
    private static array $savedServer = [];

    /** @var array<string, array<string, array<string, mixed>>> Events by event_key, by calendar path. */
    private static array $calendars = [];

    /** @var array<string, list<string>> The messages, by calendar path. */
    private static array $messages = [];

    protected function setUp(): void
    {
        parent::setUp();
        // Router::isLocalhost() bypasses the engine cache
        self::$savedServer      = $_SERVER;
        $_SERVER['SERVER_NAME'] = 'localhost';
    }

    protected function tearDown(): void
    {
        $_SERVER = self::$savedServer;
        parent::tearDown();
    }

    /**
     * @param list<string> $pathParams
     * @return array<string, array<string, mixed>> The events by event_key.
     */
    private function events(array $pathParams): array
    {
        $path = implode('/', $pathParams);
        if (isset(self::$calendars[$path])) {
            return self::$calendars[$path];
        }

        $handler = new CalendarHandler($pathParams);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
        // English: the assertions read the English messages. With no Accept-Language the General Roman Calendar is Latin.
        $request  = $this->requestFor('GET', '/calendar/' . $path, ['Accept' => 'application/json', 'Accept-Language' => 'en']);
        $response = $handler->handle($request);
        self::assertSame(200, $response->getStatusCode());

        $body = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertIsArray($body['litcal']);
        $events = [];
        foreach ($body['litcal'] as $event) {
            self::assertIsArray($event);
            self::assertIsString($event['event_key']);
            $events[$event['event_key']] = $event;
        }
        self::assertIsArray($body['messages']);
        self::$messages[$path]         = MessageTexts::of($body['messages']);
        return self::$calendars[$path] = $events;
    }

    /**
     * The messages of a calendar about an evening of the given civil year that name both celebrations and contain
     * the given text. A liturgical year is calculated from two civil years, and each message names its own.
     *
     * @param list<string> $pathParams
     * @return list<string>
     */
    private function messagesAbout(array $pathParams, int $year, string $current, string $next, string $text): array
    {
        $events = $this->events($pathParams);
        $needed = [$text, "year {$year}", (string) ( $events[$current]['name'] ?? $current ), (string) ( $events[$next]['name'] ?? $next )];
        return array_values(array_filter(
            self::$messages[implode('/', $pathParams)],
            static fn (string $m): bool => [] === array_filter($needed, static fn (string $n): bool => false === str_contains($m, $n))
        ));
    }

    /**
     * Asserts who has the evening before a celebration.
     *
     * @param array<string, array<string, mixed>> $events
     */
    private static function assertEvening(
        array $events,
        string $evening,
        string $current,
        string $next,
        bool $nextHasEveningPrayer,
        bool $nextHasEveningMass
    ): void {
        self::assertSame($evening, substr((string) ( $events[$current]['date'] ?? '' ), 0, 10), "{$current} falls on {$evening}");

        self::assertSame($nextHasEveningPrayer, $events[$next]['has_vesper_i'] ?? null, "Vespers I of {$next}");
        self::assertSame(!$nextHasEveningPrayer, $events[$current]['has_vesper_ii'] ?? null, "Vespers II of {$current}");

        self::assertSame($nextHasEveningMass, $events[$next]['has_vigil_mass'] ?? null, "Vigil Mass of {$next}");
        if ($nextHasEveningMass) {
            self::assertSame($evening, substr((string) ( $events[$next . '_vigil']['date'] ?? '' ), 0, 10), "the Vigil Mass of {$next} is on {$evening}");
        } else {
            self::assertArrayNotHasKey($next . '_vigil', $events, "no Vigil Mass of {$next}");
        }
    }

    /**
     * The cases of Notitiae 20 (1984) 604-605: the evening, the celebration of that day and of the next, and whether
     * the next day has Evening Prayer I and the evening Mass.
     *
     * @return array<string, array{string, string, string, bool, bool}>
     */
    public static function notitiae1984(): array
    {
        return [
            '1) Immaculate Conception, Second Sunday of Advent' => ['1984-12-08', 'ImmaculateConception', 'Advent2', true, true],
            '2) Presentation of the Lord, Fourth Sunday'        => ['1985-02-02', 'Presentation', 'OrdSunday4', false, true],
            '3) Twelfth Sunday, Nativity of St John Baptist'    => ['1985-06-23', 'OrdSunday12', 'NativityJohnBaptist', true, false],
            '4) Saints Peter and Paul, Thirteenth Sunday'       => ['1985-06-29', 'StsPeterPaulAp', 'OrdSunday13', false, true],
            '5) Exaltation of the Holy Cross, 24th Sunday'      => ['1985-09-14', 'ExaltationCross', 'OrdSunday24', false, true],
            '6) All Souls, Thirty-first Sunday'                 => ['1985-11-02', 'AllSouls', 'OrdSunday31', true, true],
            // Notitiae prints "Dominica XXXIII", but with the 31st Sunday on 3 November (case 6) 10 November is the 32nd
            '7) Dedication of the Lateran, 32nd Sunday'         => ['1985-11-09', 'DedicationLateran', 'OrdSunday32', false, true],
        ];
    }

    #[DataProvider('notitiae1984')]
    public function testTheEveningIsGivenAsNotitiaeResolvedItFor1984To1985(
        string $evening,
        string $current,
        string $next,
        bool $nextHasEveningPrayer,
        bool $nextHasEveningMass
    ): void {
        self::assertEvening($this->events(['1985']), $evening, $current, $next, $nextHasEveningPrayer, $nextHasEveningMass);
    }

    #[DataProvider('notitiae1984')]
    public function testEachDecisionIsExplainedInTheMessages(string $evening, string $current, string $next, bool $nextHasEveningPrayer, bool $nextHasEveningMass): void
    {
        $messages = $this->messagesAbout(['1985'], (int) substr($evening, 0, 4), $current, $next, 'Notitiae 20 (1984) 603-605');
        self::assertCount(1, $messages, "the evening of {$evening} is explained");
        $outcome = match (true) {
            $nextHasEveningPrayer && $nextHasEveningMass   => 'The first has precedence',
            !$nextHasEveningPrayer && !$nextHasEveningMass => 'The last has precedence',
            $nextHasEveningMass                            => 'the day of precept, whereas Vespers are Vespers II',
            default                                        => 'which ranks higher, whereas the evening Mass is that of',
        };
        self::assertStringContainsString($outcome, $messages[0]);
    }

    /**
     * When both days are of precept, "hi et similes casus solvi non possunt per normam universalem": the calendar
     * follows the general indications, and the Ordinary indicates the practice of the diocese at the beginning of
     * the year (Notitiae 10 [1974] 222-223, n. 4), which a message says prominently. The note names the first two
     * cases. In the General Roman Calendar the Immaculate Conception, Saints Peter and Paul and St Joseph are holy
     * days of obligation; the Nativity of St John the Baptist, the Presentation and All Souls are not.
     *
     * @return array<string, array{string, int, string, string, bool}>
     */
    public static function leftToTheOrdinary(): array
    {
        return [
            'Christmas on Saturday 25 December 2004'       => ['2005', 2004, 'Christmas', 'HolyFamily', true],
            'Fourth Sunday of Advent on 24 December 2023'  => ['2024', 2023, 'Advent4', 'Christmas', true],
            'Immaculate Conception, Saturday 8 Dec 1984'   => ['1985', 1984, 'ImmaculateConception', 'Advent2', true],
            'Saints Peter and Paul, Saturday 29 June 1985' => ['1985', 1985, 'StsPeterPaulAp', 'OrdSunday13', true],
            'St Joseph, Monday 20 March 2023'              => ['2023', 2023, 'Lent4', 'StJoseph', true],
            'St John the Baptist, Monday 24 June 1985'     => ['1985', 1985, 'OrdSunday12', 'NativityJohnBaptist', false],
            'Presentation, Saturday 2 February 1985'       => ['1985', 1985, 'Presentation', 'OrdSunday4', false],
            'All Souls, Saturday 2 November 1985'          => ['1985', 1985, 'AllSouls', 'OrdSunday31', false],
        ];
    }

    #[DataProvider('leftToTheOrdinary')]
    public function testAnEveningOfTwoDaysOfPreceptIsLeftToTheOrdinary(string $calendarYear, int $year, string $current, string $next, bool $flagged): void
    {
        self::assertCount($flagged ? 1 : 0, $this->messagesAbout([$calendarYear], $year, $current, $next, 'Notitiae 10 (1974) 222-223, n. 4'));
    }

    /**
     * The Epiphany has had a Vigil Mass of its own since the third typical edition of the Roman Missal (2002), said
     * even on the evening of a Sunday (Notitiae 10 [1974] 223, n. 3); before it, the Sunday kept its evening Mass.
     * Either way the Epiphany, a Higher Solemnity, has I Vespers.
     */
    public function testTheEpiphanyOnAMondayHasItsOwnVigilMassSince2002(): void
    {
        self::assertEvening($this->events(['2020']), '2020-01-05', 'Christmas2', 'Epiphany', true, true);
        self::assertEvening($this->events(['1997']), '1997-01-05', 'Christmas2', 'Epiphany', true, false);
    }

    /**
     * A liturgical year is calculated from two civil years: the messages about the vigils of the earlier one, outside
     * the liturgical year, are left out, and those about its own days are kept.
     */
    public function testALiturgicalYearKeepsOnlyTheVigilMessagesAboutItsOwnDays(): void
    {
        self::assertSame([], $this->messagesAbout(['2024'], 2023, 'Lent4', 'StJoseph', 'Notitiae 20 (1984) 603-605'), 'St Joseph 2023 is before Advent 2023');
        self::assertCount(1, $this->messagesAbout(['2024'], 2023, 'Advent4', 'Christmas', 'Notitiae 20 (1984) 603-605'));
        self::assertCount(1, $this->messagesAbout(['2024'], 2024, 'OrdSunday12', 'NativityJohnBaptist', 'Notitiae 20 (1984) 603-605'));
        // The Immaculate Conception, moved to Monday 9 December 2024, belongs to the next liturgical year
        self::assertSame([], $this->messagesAbout(['2024'], 2024, 'Advent2', 'ImmaculateConception', 'Notitiae 20 (1984) 603-605'));
    }

    public function testASundayOfLentKeepsTheEveningBeforeAHolyDayOfObligation(): void
    {
        // 19 March 2023 is the Fourth Sunday of Lent: Saint Joseph, a holy day of obligation in the General Calendar
        // (can. 1246 § 1), moves to Monday 20 March. Both days are of precept, so the Mass is that of the Sunday,
        // which also ranks higher.
        self::assertEvening($this->events(['2023']), '2023-03-19', 'Lent4', 'StJoseph', false, false);
    }

    public function testTheAssumptionOnAMondayHasItsVigilMassOnSundayEvening(): void
    {
        // 15 August 2022 is a Monday: a proper Vigil Mass is said even on the evening of a Sunday
        // (Notitiae 10 [1974] 223, n. 3), and Evening Prayer I is the Solemnity's, which ranks higher.
        self::assertEvening($this->events(['2022']), '2022-08-14', 'OrdSunday20', 'Assumption', true, true);
    }

    public function testACelebrationKeptOnlyWhereItAppliesTakesNoEveningAway(): void
    {
        // In the Netherlands the anniversary of the dedication of churches whose date is unknown is on 25 October,
        // a Saturday in 2025, the eve of the Thirtieth Sunday in Ordinary Time
        $events = $this->events(['nation', 'NL', '2025']);

        self::assertTrue($events['VerjaardagWijdingKerken']['only_where_applicable'] ?? null);
        self::assertArrayHasKey('OrdSunday30_vigil', $events);
        self::assertTrue($events['OrdSunday30']['has_vigil_mass'] ?? null);
        self::assertTrue($events['OrdSunday30']['has_vesper_i'] ?? null);
    }
}
