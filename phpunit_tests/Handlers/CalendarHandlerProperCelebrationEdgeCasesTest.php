<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Enum\LitGrade;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use LiturgicalCalendar\Api\Http\Logs\LoggerFactory;
use LiturgicalCalendar\Api\Models\Calendar\LiturgicalEventCollection;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Tests\Support\ShadowProjectRootTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use LiturgicalCalendar\Tests\Support\MessageTexts;

/**
 * The edges of the proper celebrations of a nation: celebrations kept only where they apply, the boundary of the civil
 * year that a calendar is assembled from, and the messages of a liturgical year built from two civil years.
 *
 * The calendars are built from a shadow copy of the project root, in the liturgical year 2026 (from 30 November 2025;
 * Easter is on 5 April 2026). Canada gains the rows of {@see self::CA_ROWS}; the United States are left as they are.
 */
#[CoversClass(CalendarHandler::class)]
#[CoversClass(LiturgicalEventCollection::class)]
final class CalendarHandlerProperCelebrationEdgeCasesTest extends AbstractHandlerTestCase
{
    use ShadowProjectRootTrait;

    private static string $root = '';

    /** @var array<string, mixed> */
    private static array $savedServer = [];

    /**
     * Canada's test rows, in order: key => [day, month, grade, only where applicable, common, name, has readings].
     *
     * @var array<string,array{int,int,LitGrade,bool,list<string>,string,bool}>
     */
    private const array CA_ROWS = [
        // A Feast kept only where it applies, on the Feast of St Bartholomew (Monday 24 August 2026)
        'TestFlaggedFeast'            => [24, 8, LitGrade::FEAST, true, ['Proper'], 'Test flagged Feast on St Bartholomew', true],
        // An optional memorial kept only where it applies, on the Assumption (Saturday 15 August 2026)
        'TestFlaggedOptMemorial'      => [15, 8, LitGrade::MEMORIAL_OPT, true, ['Proper'], 'Test flagged optional memorial on the Assumption', true],
        // On a free weekday (Tuesday 1 September 2026), a Feast kept only where it applies, then a Solemnity
        'TestFlaggedFeastFirst'       => [1, 9, LitGrade::FEAST, true, ['Proper'], 'Test flagged Feast before a Solemnity', true],
        'TestSolemnitySecond'         => [1, 9, LitGrade::SOLEMNITY, false, ['Proper'], 'Test Solemnity after a flagged Feast', true],
        // A Solemnity on Mary, Mother of God: the day before is in the civil year before
        'TestNewYear'                 => [1, 1, LitGrade::SOLEMNITY, false, ['Proper'], 'Test Solemnity on New Year\'s Day', true],
        // Solemnities kept only where they apply, in the Octave of Easter: one with readings, one with a Common only
        'TestFlaggedEasterOctave'     => [9, 4, LitGrade::SOLEMNITY, true, ['Proper'], 'Test flagged Solemnity in the Octave of Easter', true],
        'TestFlaggedDedicationOctave' => [10, 4, LitGrade::SOLEMNITY, true, ['Dedication of a Church'], 'Test flagged Dedication in the Octave of Easter', false],
        // Celebrations below a Solemnity kept only where they apply, on Sundays of Ordinary Time (16 and 23 August 2026):
        // one with readings, one with a Common only
        'TestFlaggedSundayMemorial'   => [16, 8, LitGrade::MEMORIAL, true, ['Proper'], 'Test flagged memorial on a Sunday', true],
        'TestFlaggedSundayCommon'     => [23, 8, LitGrade::MEMORIAL_OPT, true, ['Martyrs'], 'Test flagged optional memorial of martyrs on a Sunday', false],
        // A Solemnity on the Baptism of the Lord (Sunday 11 January 2026), which ends Christmas Time
        'TestBaptismSolemnity'        => [11, 1, LitGrade::SOLEMNITY, false, ['Proper'], 'Test Solemnity on the Baptism of the Lord', true]
    ];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        // Pin the 'calendar' logger to the real logs/ folder before repointing the root
        // (see WiderRegionLayerOrderTest::setUpBeforeClass()).
        $realLogs = Router::$apiFilePath . 'logs';
        if (!is_dir($realLogs)) {
            mkdir($realLogs, 0755, true);
        }
        LoggerFactory::create('calendar', $realLogs, 30, false, true, false);

        self::$root          = self::createShadowProjectRoot(Router::$apiFilePath, 'litcal-proper-edge-cases');
        Router::$apiFilePath = self::$root . DIRECTORY_SEPARATOR;

        $file     = strtr(JsonData::NATIONAL_CALENDAR_FILE->path(), ['{nation}' => 'CA']);
        $calendar = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($calendar) || !is_array($calendar['litcal'] ?? null)) {
            throw new \RuntimeException("No litcal in {$file}");
        }
        $names    = [];
        $readings = [];
        foreach (self::CA_ROWS as $key => [$day, $month, $grade, $flagged, $common, $name, $hasReadings]) {
            $event = ['event_key' => $key, 'color' => ['white'], 'grade' => $grade->value, 'day' => $day, 'month' => $month, 'common' => $common];
            if ($flagged) {
                $event['only_where_applicable'] = true;
            }
            $calendar['litcal'][] = ['liturgical_event' => $event, 'metadata' => ['action' => 'createNew', 'since_year' => 2020]];
            $names[$key]          = $name;
            if ($hasReadings) {
                $readings[$key] = ['first_reading' => 'Is 61:1-3', 'responsorial_psalm' => 'Ps 89', 'second_reading' => 'Rom 8:28-30', 'gospel_acclamation' => 'Jn 15:9', 'gospel' => 'Jn 15:9-17'];
            }
        }
        file_put_contents($file, json_encode($calendar, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        foreach (['en_CA', 'fr_CA'] as $locale) {
            $i18nFile = strtr(JsonData::NATIONAL_CALENDAR_I18N_FILE->path(), ['{nation}' => 'CA', '{locale}' => $locale]);
            $i18n     = json_decode((string) file_get_contents($i18nFile), true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($i18n)) {
                throw new \RuntimeException("No translations in {$i18nFile}");
            }
            file_put_contents($i18nFile, json_encode($i18n + $names, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $lectionaryFile = strtr(JsonData::NATIONAL_CALENDAR_LECTIONARY_FILE->path(), ['{nation}' => 'CA', '{locale}' => $locale]);
            $lectionary     = json_decode((string) file_get_contents($lectionaryFile), true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($lectionary)) {
                throw new \RuntimeException("No readings in {$lectionaryFile}");
            }
            file_put_contents($lectionaryFile, json_encode($lectionary + $readings, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$root !== '') {
            self::removeTree(self::$root);
            self::$root = '';
        }
        parent::tearDownAfterClass();
    }

    protected function setUp(): void
    {
        parent::setUp();
        // Router::isLocalhost() bypasses the engine cache.
        self::$savedServer      = $_SERVER;
        $_SERVER['SERVER_NAME'] = 'localhost';
    }

    protected function tearDown(): void
    {
        $_SERVER = self::$savedServer;
        parent::tearDown();
    }

    /** @var array<string,array{days:array<string,list<string>>,events:array<string,array<string,mixed>>,messages:list<string>}> */
    private static array $calendars = [];

    /** @return array{days:array<string,list<string>>,events:array<string,array<string,mixed>>,messages:list<string>} */
    private function calendar(string $nation, int $year): array
    {
        $cacheKey = "{$nation}-{$year}";
        if (isset(self::$calendars[$cacheKey])) {
            return self::$calendars[$cacheKey];
        }
        $handler = new CalendarHandler(['nation', $nation, (string) $year]);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
        $response = $handler->handle(
            $this->requestFor('GET', "/calendar/nation/{$nation}/{$year}", ['Accept' => 'application/json', 'Accept-Language' => 'en'])
        );
        $raw      = (string) $response->getBody();
        self::assertSame(200, $response->getStatusCode(), $raw);
        $body = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertIsArray($body['litcal'] ?? null);
        self::assertIsArray($body['messages'] ?? null);

        $days = $events = [];
        foreach ($body['litcal'] as $event) {
            self::assertIsArray($event);
            self::assertIsString($event['event_key']);
            self::assertIsString($event['date']);
            $events[$event['event_key']]           = $event;
            $days[substr($event['date'], 0, 10)][] = $event['event_key'];
        }
        /** @var list<string> $messages */
        $messages = MessageTexts::of($body['messages']);

        return self::$calendars[$cacheKey] = ['days' => $days, 'events' => $events, 'messages' => $messages];
    }

    /**
     * @param list<string> $messages
     */
    private static function assertSomeMessageContains(array $messages, string ...$needles): void
    {
        foreach ($messages as $message) {
            $plain = strip_tags($message);
            if (array_all($needles, static fn (string $needle): bool => str_contains($plain, $needle))) {
                self::assertTrue(true);
                return;
            }
        }
        self::fail('No message contains all of: ' . implode(' | ', $needles));
    }

    /**
     * @param list<string> $messages
     */
    private static function assertNoMessageContains(array $messages, string ...$needles): void
    {
        foreach ($messages as $message) {
            $plain = strip_tags($message);
            self::assertFalse(
                array_all($needles, static fn (string $needle): bool => str_contains($plain, $needle)),
                'Unexpected message: ' . $plain
            );
        }
    }

    /** @return array<string,array{string,string}> */
    public static function flaggedRowsOnRankedDays(): array
    {
        return [
            'a Feast on a Feast'                  => ['TestFlaggedFeast', '2026-08-24'],
            'an optional memorial on a Solemnity' => ['TestFlaggedOptMemorial', '2026-08-15']
        ];
    }

    /** A celebration kept only where it applies takes no part in precedence, at any grade: it is shown, never refused. */
    #[\PHPUnit\Framework\Attributes\DataProvider('flaggedRowsOnRankedDays')]
    public function testAFlaggedRowIsAddedWhateverTheRankOfItsDay(string $key, string $date): void
    {
        $calendar = $this->calendar('CA', 2026);

        self::assertArrayHasKey($key, $calendar['events']);
        self::assertSame($date, substr((string) $calendar['events'][$key]['date'], 0, 10));
        self::assertNoMessageContains($calendar['messages'], self::CA_ROWS[$key][5], 'was not added');
        // And the celebration of the day stays
        self::assertGreaterThan(1, count($calendar['days'][$date]));
    }

    /** A Solemnity created after a flagged Feast on the same day does not remove it: the flagged Feast is never acted on. */
    public function testASolemnityDoesNotRemoveAFlaggedFeastOfItsDay(): void
    {
        $calendar = $this->calendar('CA', 2026);

        self::assertArrayHasKey('TestSolemnitySecond', $calendar['events']);
        self::assertArrayHasKey('TestFlaggedFeastFirst', $calendar['events']);
        self::assertSame('2026-09-01', substr((string) $calendar['events']['TestFlaggedFeastFirst']['date'], 0, 10));
        self::assertNoMessageContains($calendar['messages'], self::CA_ROWS['TestFlaggedFeastFirst'][5], 'superseded');
    }

    /**
     * GNLY 60: the nearest free day is searched for only within the civil year being calculated. 31 December 2025 is
     * not in the calendar of 2026, where 1 January is, so it cannot be checked, and is not offered as free.
     */
    public function testTheSearchForAFreeDayStopsAtTheBoundaryOfTheYear(): void
    {
        $calendar = $this->calendar('CA', 2026);

        self::assertArrayNotHasKey('TestNewYear', $calendar['events']);
        self::assertSomeMessageContains($calendar['messages'], self::CA_ROWS['TestNewYear'][5], 'n. 60', '(— or January 2nd)');
        self::assertNoMessageContains($calendar['messages'], self::CA_ROWS['TestNewYear'][5], 'December 31st');
    }

    /** @return array<string,array{string,string}> */
    public static function flaggedSolemnitiesInTheOctaveOfEaster(): array
    {
        return [
            'with readings of its own' => ['TestFlaggedEasterOctave', '2026-04-09'],
            'with a Common only'       => ['TestFlaggedDedicationOctave', '2026-04-10']
        ];
    }

    /**
     * A flagged Solemnity in the Octave of Easter is shown beside the day of the Octave, with its own readings or those
     * of its Common, and no Vigil Mass.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('flaggedSolemnitiesInTheOctaveOfEaster')]
    public function testAFlaggedSolemnityInTheOctaveOfEasterHasItsOwnReadings(string $key, string $date): void
    {
        $calendar = $this->calendar('CA', 2026);

        self::assertArrayHasKey($key, $calendar['events']);
        self::assertSame($date, substr((string) $calendar['events'][$key]['date'], 0, 10));
        self::assertArrayNotHasKey($key . '_vigil', $calendar['events']);
        $readings = $calendar['events'][$key]['readings'] ?? null;
        if (self::CA_ROWS[$key][6]) {
            self::assertIsArray($readings);
            self::assertSame('Jn 15:9-17', $readings['gospel'] ?? null);
        } else {
            self::assertIsString($readings);
            self::assertStringContainsString('Dedication', $readings);
        }
        // The day of the Octave keeps its own readings
        $octaveDay = $date === '2026-04-09' ? 'ThuOctaveEaster' : 'FriOctaveEaster';
        self::assertContains($octaveDay, $calendar['days'][$date]);
        self::assertIsArray($calendar['events'][$octaveDay]['readings'] ?? null);
    }

    /** @return array<string,array{string,string}> */
    public static function flaggedCelebrationsOnSundays(): array
    {
        return [
            'with readings of its own' => ['TestFlaggedSundayMemorial', '2026-08-16'],
            'with a Common only'       => ['TestFlaggedSundayCommon', '2026-08-23']
        ];
    }

    /**
     * A celebration below a Solemnity kept only where it applies may fall on a Sunday: it is shown beside the Sunday
     * with its own readings or those of its Common (the Lectionary for Sundays has none for it), and has no Vigil Mass.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('flaggedCelebrationsOnSundays')]
    public function testAFlaggedCelebrationOnASundayHasItsOwnReadings(string $key, string $date): void
    {
        $calendar = $this->calendar('CA', 2026);

        self::assertArrayHasKey($key, $calendar['events']);
        self::assertSame($date, substr((string) $calendar['events'][$key]['date'], 0, 10));
        self::assertArrayNotHasKey($key . '_vigil', $calendar['events']);
        $readings = $calendar['events'][$key]['readings'] ?? null;
        if (self::CA_ROWS[$key][6]) {
            self::assertIsArray($readings);
            self::assertSame('Jn 15:9-17', $readings['gospel'] ?? null);
        } else {
            self::assertIsString($readings);
            self::assertStringContainsString('Martyrs', $readings);
        }
        // The Sunday keeps its own readings, and its Vigil Mass unless the Assumption (Saturday 15 August) takes the evening
        $sunday = $date === '2026-08-16' ? 'OrdSunday20' : 'OrdSunday21';
        self::assertContains($sunday, $calendar['days'][$date]);
        self::assertIsArray($calendar['events'][$sunday]['readings'] ?? null);
        if ($sunday === 'OrdSunday21') {
            self::assertArrayHasKey($sunday . '_vigil', $calendar['events']);
        }
    }

    /**
     * A proper Solemnity on the Baptism of the Lord (Sunday 11 January 2026) replaces it, and the Baptism's date still
     * ends Christmas Time: Tuesday 13 January is a weekday of the First Week of Ordinary Time (Monday is St Marguerite
     * Bourgeoys in Canada).
     */
    public function testASolemnityReplacesTheBaptismOfTheLordWhichStillEndsChristmasTime(): void
    {
        $calendar = $this->calendar('CA', 2026);

        self::assertArrayNotHasKey('BaptismLord', $calendar['events']);
        self::assertContains('TestBaptismSolemnity', $calendar['days']['2026-01-11']);
        self::assertSame('CHRISTMAS', $calendar['events']['TestBaptismSolemnity']['liturgical_season'] ?? null);
        self::assertContains('OrdWeekday1Tuesday', $calendar['days']['2026-01-13']);
        self::assertSame('ORDINARY_TIME', $calendar['events']['OrdWeekday1Tuesday']['liturgical_season'] ?? null);
        self::assertSame('II', substr((string) ( $calendar['events']['OrdWeekday1Tuesday']['liturgical_year'] ?? '' ), -2));
    }

    /**
     * A liturgical year is built from two civil years: a celebration is said to have been added only if it is in the
     * calendar on the day the message names. Thanksgiving on 28 November 2024 is before the First Sunday of Advent
     * 2024, outside the liturgical year 2025.
     */
    public function testAddedMessagesOfALiturgicalYearNameOnlyCelebrationsInIt(): void
    {
        $calendar = $this->calendar('US', 2025);

        self::assertSomeMessageContains($calendar['messages'], 'Thanksgiving', 'has been added', 'applicable to the year 2025');
        self::assertNoMessageContains($calendar['messages'], 'Thanksgiving', 'has been added', 'applicable to the year 2024');
    }

    /**
     * The notices of settling a day are kept only for the days of the liturgical year, whichever civil year they were
     * written in, even though the celebration they remove is gone: in the liturgical year 2025 (1 December 2024 to
     * 29 November 2025), Our Lady of Guadalupe supersedes the weekday on 12 December 2024, while St Elizabeth Ann Seton
     * on 4 January 2024 is outside it; in Italy St Nicholas supersedes the weekday on 6 December 2024, and the notice for
     * 6 December 2025 belongs to the next liturgical year.
     */
    public function testSettlementNoticesOfALiturgicalYearNameOnlyItsDays(): void
    {
        $us = $this->calendar('US', 2025);
        self::assertSomeMessageContains($us['messages'], 'is superseded by', 'Our Lady of Guadalupe', 'in the year 2024');
        self::assertNoMessageContains($us['messages'], 'is superseded by', 'Saint Elizabeth Ann Seton', 'in the year 2024');
        self::assertSomeMessageContains($us['messages'], 'is superseded by', 'Saint Elizabeth Ann Seton', 'in the year 2025');

        $it = $this->calendar('IT', 2025);
        self::assertSomeMessageContains($it['messages'], 'soppiantata', 'San Nicola', "nell'anno 2024");
        self::assertNoMessageContains($it['messages'], 'soppiantata', 'San Nicola', "nell'anno 2025");
    }
}
