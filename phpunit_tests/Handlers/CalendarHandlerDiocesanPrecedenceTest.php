<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Enum\LitGrade;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use LiturgicalCalendar\Api\Http\Logs\LoggerFactory;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Tests\Support\ShadowProjectRootTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use LiturgicalCalendar\Tests\Support\MessageTexts;

/**
 * A diocese requested on its own (`/calendar/diocese/{id}`) follows the Table of Liturgical Days: its rows are created
 * like the rows of a nation, and every day they touch is settled once they are all applied.
 *
 * The calendars are built from a shadow copy of the project root. Its data is the real data, except that the diocese of
 * Charlottetown (Canada) gains seven rows:
 *
 * - a Feast on 15 July (St Bonaventure, an obligatory memorial, on a weekday in 2025 and 2026);
 * - a Feast on 13 July (the Fifteenth Sunday in Ordinary Time in 2025);
 * - a Solemnity on 20 July (the Sixteenth Sunday in Ordinary Time in 2025);
 * - a Solemnity on 14 December (the Third Sunday of Advent in 2025);
 * - a Solemnity on 24 June (the Nativity of St John the Baptist, a Tuesday in 2025);
 * - a Feast kept only where it applies on 7 August (two optional memorials and a weekday in 2025);
 * - a Feast on 3 December (St Francis Xavier, an obligatory memorial, on a weekday of Advent in 2025 and 2026).
 */
#[CoversClass(CalendarHandler::class)]
final class CalendarHandlerDiocesanPrecedenceTest extends AbstractHandlerTestCase
{
    use ShadowProjectRootTrait;

    private const DIOCESE = 'charlo_ca';

    private const LABEL = '[ Charlottetown ] ';

    private static string $root = '';

    /** @var array<string, mixed> */
    private static array $savedServer = [];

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

        self::$root          = self::createShadowProjectRoot(Router::$apiFilePath, 'litcal-diocesan-precedence');
        Router::$apiFilePath = self::$root . DIRECTORY_SEPARATOR;

        $dioceseFile = strtr(
            JsonData::DIOCESAN_CALENDAR_FILE->path(),
            ['{nation}' => 'CA', '{diocese}' => self::DIOCESE, '{diocese_name}' => 'Charlottetown']
        );
        $diocese     = json_decode((string) file_get_contents($dioceseFile), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($diocese) || !is_array($diocese['litcal'] ?? null)) {
            throw new \RuntimeException("No litcal in {$dioceseFile}");
        }
        $rows = [
            'TestFeastJul15'           => [LitGrade::FEAST, 15, 7, false],
            'TestFeastJul13'           => [LitGrade::FEAST, 13, 7, false],
            'TestSolemnityJul20'       => [LitGrade::SOLEMNITY, 20, 7, false],
            'TestSolemnityDec14'       => [LitGrade::SOLEMNITY, 14, 12, false],
            'TestSolemnityJun24'       => [LitGrade::SOLEMNITY, 24, 6, false],
            'TestFlaggedFeastAug7'     => [LitGrade::FEAST, 7, 8, true],
            'TestFeastDec3'            => [LitGrade::FEAST, 3, 12, false],
            // On the day of St Teresa of Jesus, an obligatory memorial: a flagged memorial first, then one that is not
            'TestFlaggedMemorialOct15' => [LitGrade::MEMORIAL, 15, 10, true],
            'TestMemorialOct15'        => [LitGrade::MEMORIAL, 15, 10, false],
        ];
        $names = [];
        foreach ($rows as $key => [$grade, $day, $month, $flagged]) {
            $event = [
                'event_key' => $key,
                'color'     => ['white'],
                'grade'     => $grade->value,
                'common'    => ['Proper'],
                'day'       => $day,
                'month'     => $month
            ];
            if ($flagged) {
                $event['only_where_applicable'] = true;
            }
            $diocese['litcal'][] = ['liturgical_event' => $event, 'metadata' => ['since_year' => 1970]];
            $names[$key]         = 'Test ' . $key;
        }
        file_put_contents($dioceseFile, json_encode($diocese, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        foreach (['en_CA', 'fr_CA'] as $locale) {
            $i18nFile = strtr(
                JsonData::DIOCESAN_CALENDAR_I18N_FILE->path(),
                ['{nation}' => 'CA', '{diocese}' => self::DIOCESE, '{locale}' => $locale]
            );
            $i18n     = json_decode((string) file_get_contents($i18nFile), true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($i18n)) {
                throw new \RuntimeException("No translations in {$i18nFile}");
            }
            file_put_contents($i18nFile, json_encode($i18n + $names, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        }

        // The diocese has no lectionary of its own: a Solemnity must find its readings
        $readings       = ['first_reading' => '', 'responsorial_psalm' => '', 'second_reading' => '', 'gospel_acclamation' => '', 'gospel' => ''];
        $lectionaryFile = strtr(
            JsonData::DIOCESAN_CALENDAR_LECTIONARY_FILE->path(),
            ['{nation}' => 'CA', '{diocese}' => self::DIOCESE, '{locale}' => 'en_CA']
        );
        if (!is_dir(dirname($lectionaryFile))) {
            mkdir(dirname($lectionaryFile), 0755, true);
        }
        file_put_contents(
            $lectionaryFile,
            json_encode(array_fill_keys(array_keys($names), $readings), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)
        );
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

    /** @return array{days:array<string,list<string>>,events:array<string,array<string,mixed>>,messages:list<string>,suppressed:list<string>} */
    private function calendar(int $year, string $yearType = 'CIVIL'): array
    {
        $handler = new CalendarHandler(['diocese', self::DIOCESE, (string) $year]);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
        $response = $handler->handle(
            $this->requestFor(
                'GET',
                '/calendar/diocese/' . self::DIOCESE . "/{$year}?year_type={$yearType}",
                ['Accept' => 'application/json', 'Accept-Language' => 'en-CA']
            )->withQueryParams(['year_type' => $yearType])
        );
        self::assertSame(200, $response->getStatusCode());
        $body = $this->decodeJsonBody($response);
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
        $metadata = $body['metadata'] ?? null;
        self::assertIsArray($metadata);
        self::assertIsArray($metadata['suppressed_events_keys'] ?? null);
        /** @var list<string> $suppressed */
        $suppressed = array_values(array_filter($metadata['suppressed_events_keys'], 'is_string'));
        return ['days' => $days, 'events' => $events, 'messages' => $messages, 'suppressed' => $suppressed];
    }

    private static function key(string $eventKey): string
    {
        return self::DIOCESE . '_' . $eventKey;
    }

    /**
     * @param list<string> $keys
     * @return list<string>
     */
    private static function withoutVigils(array $keys): array
    {
        return array_values(array_filter($keys, static fn (string $key): bool => !str_ends_with($key, '_vigil')));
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

    /** A diocesan Feast displaces the obligatory memorial and the weekday of its day. */
    public function testADiocesanFeastDisplacesTheMemorialAndTheWeekday(): void
    {
        $calendar = $this->calendar(2025);
        $key      = self::key('TestFeastJul15');

        self::assertSame([$key], $calendar['days']['2025-07-15']);
        self::assertStringStartsWith(self::LABEL, (string) $calendar['events'][$key]['name']);
        self::assertSame(LitGrade::FEAST->value, $calendar['events'][$key]['grade']);
        self::assertContains('StBonaventure', $calendar['suppressed']);
        self::assertArrayNotHasKey('OrdWeekday15Tuesday', $calendar['events']);
        self::assertSomeMessageContains($calendar['messages'], 'Bonaventure', 'is superseded by', self::LABEL . 'Test TestFeastJul15', 'in the year 2025');
    }

    /** Rule 1: a diocesan Feast on a Sunday in Ordinary Time is omitted that year. */
    public function testADiocesanFeastOnAnOrdinarySundayIsOmitted(): void
    {
        $calendar = $this->calendar(2025);

        self::assertArrayNotHasKey(self::key('TestFeastJul13'), $calendar['events']);
        self::assertSame(['OrdSunday15'], self::withoutVigils($calendar['days']['2025-07-13']));
        self::assertSomeMessageContains($calendar['messages'], 'Test TestFeastJul13', 'is omitted in the year 2025', 'because it falls on the Sunday');
    }

    /** Rule 2: a diocesan Solemnity replaces a Sunday in Ordinary Time. */
    public function testADiocesanSolemnityReplacesAnOrdinarySunday(): void
    {
        $calendar = $this->calendar(2025);
        $key      = self::key('TestSolemnityJul20');

        self::assertSame([$key], self::withoutVigils($calendar['days']['2025-07-20']));
        self::assertContains('OrdSunday16', $calendar['suppressed']);
        self::assertSomeMessageContains($calendar['messages'], 'is replaced by', 'Test TestSolemnityJul20', 'in the year 2025');
    }

    /**
     * GNLY 5: a diocesan Solemnity on a Sunday of Advent is transferred as the nation says (a diocese has no setting of
     * its own; Canada keeps the default, the Monday after), and settles the day it is transferred to.
     */
    public function testADiocesanSolemnityOnASundayOfAdventMovesToTheMonday(): void
    {
        $calendar = $this->calendar(2025);
        $key      = self::key('TestSolemnityDec14');

        self::assertArrayHasKey($key, $calendar['events']);
        self::assertSame('2025-12-15', substr((string) $calendar['events'][$key]['date'], 0, 10));
        self::assertSame([$key], self::withoutVigils($calendar['days']['2025-12-15']));
        self::assertContains('Advent3', $calendar['days']['2025-12-14']);
        self::assertSomeMessageContains($calendar['messages'], 'Test TestSolemnityDec14', 'has been transferred to', 'General Norms for the Liturgical Year and the Calendar, n. 5');
    }

    /** A diocesan Solemnity on a different Solemnity is kept beside it, with a note: nothing is moved. */
    public function testADiocesanSolemnityOnANationalSolemnityIsKeptBesideWithANote(): void
    {
        $calendar = $this->calendar(2025);
        $key      = self::key('TestSolemnityJun24');

        $day = self::withoutVigils($calendar['days']['2025-06-24']);
        self::assertContains('NativityJohnBaptist', $day);
        self::assertContains($key, $day);
        self::assertNotContains('NativityJohnBaptist', $calendar['suppressed']);
        self::assertSomeMessageContains($calendar['messages'], 'IMPORTANT', 'Test TestSolemnityJun24', 'coincides with the Sunday or Solemnity', 'in the year 2025');
    }

    /** A diocesan celebration kept only where it applies is shown, flagged, and displaces nothing. */
    public function testAFlaggedDiocesanCelebrationIsShownAndDisplacesNothing(): void
    {
        $calendar = $this->calendar(2025);
        $key      = self::key('TestFlaggedFeastAug7');

        self::assertArrayHasKey($key, $calendar['events']);
        self::assertTrue($calendar['events'][$key]['only_where_applicable'] ?? false);
        foreach ([$key, 'OrdWeekday18Thursday', 'StSixtusIIPope', 'StCajetan'] as $expected) {
            self::assertContains($expected, $calendar['days']['2025-08-07']);
        }
    }

    /**
     * Two obligatory memorials of the same day become optional memorials, but a flagged memorial takes no part in
     * precedence: on 15 October 2025 it keeps its grade, while St Teresa of Jesus and the diocese's other memorial
     * are both reduced.
     */
    public function testAFlaggedMemorialKeepsItsGradeWhenTwoOthersCoincide(): void
    {
        $calendar = $this->calendar(2025);

        self::assertSame(LitGrade::MEMORIAL->value, $calendar['events'][self::key('TestFlaggedMemorialOct15')]['grade'] ?? null);
        self::assertSame(LitGrade::MEMORIAL_OPT->value, $calendar['events'][self::key('TestMemorialOct15')]['grade'] ?? null);
        self::assertSame(LitGrade::MEMORIAL_OPT->value, $calendar['events']['StTeresaJesus']['grade'] ?? null);
    }

    /**
     * A liturgical year is built from two civil years, and the diocesan rows of both are settled: the Feast of
     * 3 December 2025 and the Feast of 15 July 2026 each displace their memorial, and nothing of either civil year
     * outside the liturgical year remains, events or messages.
     */
    public function testALiturgicalYearRequestSettlesBothPasses(): void
    {
        $calendar = $this->calendar(2026, 'LITURGICAL');

        self::assertSame([self::key('TestFeastDec3')], $calendar['days']['2025-12-03']);
        self::assertSame([self::key('TestFeastJul15')], $calendar['days']['2026-07-15']);
        self::assertContains('StFrancisXavier', $calendar['suppressed']);
        self::assertContains('StBonaventure', $calendar['suppressed']);

        self::assertArrayNotHasKey('2025-07-15', $calendar['days']);
        self::assertArrayNotHasKey('2026-12-03', $calendar['days']);
        self::assertSomeMessageContains($calendar['messages'], 'Francis Xavier', 'is superseded by', 'Test TestFeastDec3', 'in the year 2025');
        self::assertSomeMessageContains($calendar['messages'], 'Bonaventure', 'is superseded by', 'Test TestFeastJul15', 'in the year 2026');
        self::assertNoMessageContains($calendar['messages'], 'Test TestFeastDec3', 'in the year 2026');
        self::assertNoMessageContains($calendar['messages'], 'Test TestFeastJul15', 'in the year 2025');
    }
}
