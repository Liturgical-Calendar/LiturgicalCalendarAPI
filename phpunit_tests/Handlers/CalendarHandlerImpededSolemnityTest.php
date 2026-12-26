<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\ImpededSolemnityTransfer;
use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Enum\LitGrade;
use LiturgicalCalendar\Api\Enum\LitSchema;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use LiturgicalCalendar\Api\Http\Logs\LoggerFactory;
use LiturgicalCalendar\Api\Models\RegionalData\CalendarSettingsHistory;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Tests\Support\ShadowProjectRootTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Swaggest\JsonSchema\Schema;
use LiturgicalCalendar\Tests\Support\MessageTexts;

/**
 * A proper Solemnity of a nation that meets a day ranked as a Solemnity or higher.
 *
 * On a Sunday of Advent, Lent or Easter (other than Palm Sunday and Easter Sunday) it is transferred to the Monday
 * after, or by a national setting to the Saturday before (General Norms for the Liturgical Year and the Calendar, n. 5),
 * when that day is free of the celebrations of nn. 1–8 of the Table of Liturgical Days. Otherwise it is not added, and a
 * message cites n. 60 and names the nearest free day before and after, for the Bishops' Conference to choose.
 *
 * The calendars are built from a shadow copy of the project root, in the liturgical year 2026 (from 30 November 2025;
 * Easter is on 5 April 2026). Canada, which has no setting, gains one Solemnity on each kind of impeded day. The United
 * States anticipate to the Saturday from 2030, and transferred to the Monday until then (`settings_history`).
 */
#[CoversClass(CalendarHandler::class)]
#[CoversClass(CalendarSettingsHistory::class)]
#[CoversClass(ImpededSolemnityTransfer::class)]
final class CalendarHandlerImpededSolemnityTest extends AbstractHandlerTestCase
{
    use ShadowProjectRootTrait;

    private static string $root = '';

    /** @var array<string, mixed> */
    private static array $savedServer = [];

    /**
     * Canada's test Solemnities: key => [day, month, name]. In the order of the rows: `TestNationalB` meets
     * `TestNationalA`, created before it.
     *
     * @var array<string,array{int,int,string}>
     */
    private const array CA_SOLEMNITIES = [
        'TestAdvent2'      => [7, 12, 'Test Solemnity on the Second Sunday of Advent'],
        'TestAdvent3'      => [14, 12, 'Test Solemnity on the Third Sunday of Advent'],
        'TestLent3'        => [8, 3, 'Test Solemnity on the Third Sunday of Lent'],
        'TestEaster3'      => [19, 4, 'Test Solemnity on the Third Sunday of Easter'],
        'TestPalmSunday'   => [29, 3, 'Test Solemnity on Palm Sunday'],
        'TestEaster'       => [5, 4, 'Test Solemnity on Easter Sunday'],
        'TestHolyWeek'     => [1, 4, 'Test Solemnity on Wednesday of Holy Week'],
        'TestEasterOctave' => [9, 4, 'Test Solemnity on Thursday in the Octave of Easter'],
        'TestBaptist'      => [24, 6, 'Test Solemnity on the Nativity of Saint John the Baptist'],
        'TestNationalA'    => [15, 7, 'Test National Solemnity A'],
        'TestNationalB'    => [15, 7, 'Test National Solemnity B'],
        'TestOnlyWhere'    => [21, 12, 'Test Solemnity kept only where it applies']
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

        self::$root          = self::createShadowProjectRoot(Router::$apiFilePath, 'litcal-impeded-solemnity');
        Router::$apiFilePath = self::$root . DIRECTORY_SEPARATOR;

        $names = [];
        $rows  = [];
        foreach (self::CA_SOLEMNITIES as $key => [$day, $month, $name]) {
            $event = ['event_key' => $key, 'color' => ['white'], 'grade' => LitGrade::SOLEMNITY->value, 'day' => $day, 'month' => $month, 'common' => ['Proper']];
            if ($key === 'TestOnlyWhere') {
                $event['only_where_applicable'] = true;
            }
            // The days of Advent that open the liturgical year 2026 are calculated with the civil year 2025
            $rows[]      = ['liturgical_event' => $event, 'metadata' => ['action' => 'createNew', 'since_year' => $month === 12 ? 2025 : 2026]];
            $names[$key] = $name;
        }
        self::amendNation('CA', $rows, $names, ['en_CA', 'fr_CA']);

        self::amendNation(
            'US',
            [
                [
                    'liturgical_event' => ['event_key' => 'TestUsAdvent3', 'color' => ['white'], 'grade' => LitGrade::SOLEMNITY->value, 'day' => 14, 'month' => 12, 'common' => ['Proper']],
                    'metadata'         => ['action' => 'createNew', 'since_year' => 2025]
                ]
            ],
            ['TestUsAdvent3' => 'Test Solemnity on the Third Sunday of Advent'],
            ['en_US'],
            ['impeded_solemnity_transfer' => 'SATURDAY_BEFORE'],
            [['until_year' => 2030, 'impeded_solemnity_transfer' => 'MONDAY_AFTER']]
        );
    }

    /**
     * @param list<array<string,mixed>> $rows
     * @param array<string,string> $names
     * @param list<string> $locales
     * @param array<string,string> $settings
     * @param list<array<string,mixed>> $settingsHistory
     */
    private static function amendNation(string $nation, array $rows, array $names, array $locales, array $settings = [], array $settingsHistory = []): void
    {
        $file     = strtr(JsonData::NATIONAL_CALENDAR_FILE->path(), ['{nation}' => $nation]);
        $calendar = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($calendar) || !is_array($calendar['litcal'] ?? null) || !is_array($calendar['settings'] ?? null)) {
            throw new \RuntimeException("No litcal or settings in {$file}");
        }
        array_push($calendar['litcal'], ...$rows);
        $calendar['settings'] += $settings;
        if ([] !== $settingsHistory) {
            $calendar['settings_history'] = $settingsHistory;
        }
        file_put_contents($file, json_encode($calendar, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        foreach ($locales as $locale) {
            $i18nFile = strtr(JsonData::NATIONAL_CALENDAR_I18N_FILE->path(), ['{nation}' => $nation, '{locale}' => $locale]);
            $i18n     = json_decode((string) file_get_contents($i18nFile), true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($i18n)) {
                throw new \RuntimeException("No translations in {$i18nFile}");
            }
            file_put_contents($i18nFile, json_encode($i18n + $names, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $lectionaryFile = strtr(JsonData::NATIONAL_CALENDAR_LECTIONARY_FILE->path(), ['{nation}' => $nation, '{locale}' => $locale]);
            $lectionary     = json_decode((string) file_get_contents($lectionaryFile), true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($lectionary)) {
                throw new \RuntimeException("No readings in {$lectionaryFile}");
            }
            $readings = ['first_reading' => '', 'responsorial_psalm' => '', 'second_reading' => '', 'gospel_acclamation' => '', 'gospel' => ''];
            file_put_contents($lectionaryFile, json_encode($lectionary + array_map(static fn (): array => $readings, $names), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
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

    /** @var array<string,array{body:array<string,mixed>,raw:string,days:array<string,list<string>>,events:array<string,array<string,mixed>>,messages:list<string>}> */
    private static array $calendars = [];

    /** @return array{body:array<string,mixed>,raw:string,days:array<string,list<string>>,events:array<string,array<string,mixed>>,messages:list<string>} */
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
        self::assertSame(200, $response->getStatusCode());
        $raw  = (string) $response->getBody();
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

        return self::$calendars[$cacheKey] = ['body' => $body, 'raw' => $raw, 'days' => $days, 'events' => $events, 'messages' => $messages];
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

    /** @return array<string,array{string,string,string}> */
    public static function sundaysThatTransferToTheMonday(): array
    {
        return [
            'a Sunday of Advent' => ['TestAdvent3', '2025-12-15', 'Third Sunday of Advent'],
            'a Sunday of Lent'   => ['TestLent3', '2026-03-09', 'Third Sunday of Lent'],
            'a Sunday of Easter' => ['TestEaster3', '2026-04-20', 'Third Sunday of Easter']
        ];
    }

    /** GNLY 5: a proper Solemnity on a Sunday of Advent, Lent or Easter is transferred to the Monday, and alone there. */
    #[DataProvider('sundaysThatTransferToTheMonday')]
    public function testAProperSolemnityOnASundayOfAdventLentOrEasterMovesToTheMonday(string $key, string $monday, string $sunday): void
    {
        $calendar = $this->calendar('CA', 2026);

        self::assertArrayHasKey($key, $calendar['events']);
        self::assertSame($monday, substr((string) $calendar['events'][$key]['date'], 0, 10));
        // The memorials and the weekday of the Monday are settled like those of any day a national row touches
        self::assertSame([$key], $calendar['days'][$monday]);
        self::assertSomeMessageContains(
            $calendar['messages'],
            self::CA_SOLEMNITIES[$key][2],
            $sunday,
            'the following Monday',
            'General Norms for the Liturgical Year and the Calendar, n. 5'
        );
        self::assertNoMessageContains($calendar['messages'], self::CA_SOLEMNITIES[$key][2], 'n. 60');
    }

    /**
     * GNLY 5: the messages about a transferred Solemnity name the day it is transferred to: the one that says it has
     * been added, and the one about the memorial it suppresses there (St Frances of Rome, on Monday 9 March 2026).
     */
    public function testTheMessagesAboutATransferredSolemnityNameTheDayItIsTransferredTo(): void
    {
        $calendar = $this->calendar('CA', 2026);

        // The days of Advent are calculated with the civil year before
        self::assertSomeMessageContains($calendar['messages'], self::CA_SOLEMNITIES['TestAdvent3'][2], 'has been added on December 15th', 'applicable to the year 2025');
        self::assertNoMessageContains($calendar['messages'], self::CA_SOLEMNITIES['TestAdvent3'][2], 'has been added on December 14th', 'applicable to the year 2025');
        self::assertSomeMessageContains($calendar['messages'], 'Frances of Rome', self::CA_SOLEMNITIES['TestLent3'][2], 'added on March 9th');
        self::assertNoMessageContains($calendar['messages'], 'Frances of Rome', self::CA_SOLEMNITIES['TestLent3'][2], 'added on March 8th');
    }

    /** GNLY 60: when the Monday is impeded, the Solemnity is not added; the message names the nearest free days. */
    public function testWhenTheMondayIsImpededTheSolemnityIsNotAdded(): void
    {
        $calendar = $this->calendar('CA', 2026);

        // 8 December 2025 is the Immaculate Conception
        self::assertArrayNotHasKey('TestAdvent2', $calendar['events']);
        self::assertSomeMessageContains(
            $calendar['messages'],
            self::CA_SOLEMNITIES['TestAdvent2'][2],
            // The days of Advent are calculated with the civil year before
            "falls on 'Second Sunday of Advent' in the year 2025",
            'n. 60',
            '(December 6th or December 9th)'
        );
        self::assertNoMessageContains($calendar['messages'], self::CA_SOLEMNITIES['TestAdvent2'][2], 'n. 5');
    }

    /** @return array<string,array{string,string,string}> */
    public static function impededDaysWithoutTransfer(): array
    {
        return [
            'Palm Sunday'                    => ['TestPalmSunday', 'Palm Sunday', '(March 28th or April 13th)'],
            'Easter Sunday'                  => ['TestEaster', 'Easter Sunday', '(March 28th or April 13th)'],
            'a day of Holy Week'             => ['TestHolyWeek', 'Holy Week', '(March 28th or April 13th)'],
            'a day in the Octave of Easter'  => ['TestEasterOctave', 'Octave of Easter', '(March 28th or April 13th)'],
            'a General Calendar Solemnity'   => ['TestBaptist', 'John the Baptist', '(June 23rd or June 25th)'],
            'a different national Solemnity' => ['TestNationalB', 'Test National Solemnity A', '(July 14th or July 16th)']
        ];
    }

    /** GNLY 60: on any other day ranked as a Solemnity or higher, nothing moves and a message refers the case. */
    #[DataProvider('impededDaysWithoutTransfer')]
    public function testAProperSolemnityOnAnyOtherSolemnityIsNotAddedAndReferred(string $key, string $impededBy, string $freeDays): void
    {
        $calendar = $this->calendar('CA', 2026);

        self::assertArrayNotHasKey($key, $calendar['events']);
        self::assertSomeMessageContains($calendar['messages'], self::CA_SOLEMNITIES[$key][2], $impededBy, 'n. 60', $freeDays, 'Bishops\' Conference');
        self::assertSomeMessageContains($calendar['messages'], self::CA_SOLEMNITIES[$key][2], 'was not added to the calendar');
        // The message that left the case open is replaced
        self::assertNoMessageContains($calendar['messages'], self::CA_SOLEMNITIES[$key][2], 'Does something need to be done about this?');
        self::assertNoMessageContains($calendar['messages'], self::CA_SOLEMNITIES[$key][2], 'has been added');
    }

    /** The first of two national Solemnities on one day is kept. */
    public function testTheNationalSolemnityAlreadyOnTheDayIsKept(): void
    {
        $calendar = $this->calendar('CA', 2026);

        self::assertSame('2026-07-15', substr((string) $calendar['events']['TestNationalA']['date'], 0, 10));
    }

    /** A Solemnity kept only where it applies takes no part in precedence: it is added beside the Sunday, and not moved. */
    public function testASolemnityKeptOnlyWhereItAppliesIsAddedBesideTheSunday(): void
    {
        $calendar = $this->calendar('CA', 2026);

        self::assertSame('2025-12-21', substr((string) $calendar['events']['TestOnlyWhere']['date'], 0, 10));
        self::assertContains('Advent4', $calendar['days']['2025-12-21']);
        self::assertNoMessageContains($calendar['messages'], self::CA_SOLEMNITIES['TestOnlyWhere'][2], 'General Norms');
    }

    /** Without the setting, a nation transfers to the Monday, and the setting is not echoed. */
    public function testWithoutTheSettingTheResponseDoesNotEchoIt(): void
    {
        $settings = $this->calendar('CA', 2026)['body']['settings'];
        self::assertIsArray($settings);
        self::assertArrayNotHasKey('impeded_solemnity_transfer', $settings);
    }

    /** `settings_history`: the United States transferred to the Monday until 2029, and anticipate to the Saturday since. */
    public function testTheSettingFollowsItsHistory(): void
    {
        $before = $this->calendar('US', 2026);
        self::assertSame('2025-12-15', substr((string) $before['events']['TestUsAdvent3']['date'], 0, 10));
        self::assertSame(['TestUsAdvent3'], $before['days']['2025-12-15']);
        self::assertIsArray($before['body']['settings']);
        self::assertSame('MONDAY_AFTER', $before['body']['settings']['impeded_solemnity_transfer'] ?? null);

        // 14 December 2031 is the Third Sunday of Advent; the 13th is the memorial of St Lucy
        $since = $this->calendar('US', 2032);
        self::assertSame('2031-12-13', substr((string) $since['events']['TestUsAdvent3']['date'], 0, 10));
        self::assertSame(['TestUsAdvent3'], array_values(array_filter(
            $since['days']['2031-12-13'],
            static fn (string $key): bool => !str_ends_with($key, '_vigil')
        )));
        self::assertSomeMessageContains($since['messages'], 'Test Solemnity on the Third Sunday of Advent', 'the preceding Saturday', 'n. 5');
        self::assertIsArray($since['body']['settings']);
        self::assertSame('SATURDAY_BEFORE', $since['body']['settings']['impeded_solemnity_transfer'] ?? null);
    }

    /** The settings, with the setting and without, are valid in JSON and in XML. */
    public function testTheSettingsAreValidInJsonAndXml(): void
    {
        $schema = Schema::import(LitSchema::LITCAL->path() . '#/properties/settings');
        foreach ([['CA', 2026], ['US', 2032]] as [$nation, $year]) {
            $body = json_decode($this->calendar($nation, $year)['raw'], false, 512, JSON_THROW_ON_ERROR);
            self::assertInstanceOf(\stdClass::class, $body);
            $schema->in($body->settings);
        }

        $handler = new CalendarHandler(['nation', 'US', '2032']);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON, ReturnTypeParam::XML]);
        $response = $handler->handle(
            $this->requestFor('GET', '/calendar/nation/US/2032', ['Accept' => 'application/json'])
                ->withQueryParams(['return_type' => ReturnTypeParam::XML->value])
        );
        self::assertSame(200, $response->getStatusCode());
        $xml = new \DOMDocument();
        self::assertTrue($xml->loadXML((string) $response->getBody()));
        self::assertTrue($xml->schemaValidate(JsonData::SCHEMAS_FOLDER->path() . '/LiturgicalCalendar.xsd'));
        self::assertSame('SATURDAY_BEFORE', $xml->getElementsByTagName('ImpededSolemnityTransfer')->item(0)?->textContent);
    }
}
