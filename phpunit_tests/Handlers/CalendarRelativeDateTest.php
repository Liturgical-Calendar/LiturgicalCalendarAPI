<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Enum\LitGrade;
use LiturgicalCalendar\Api\Enum\LitSchema;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Handlers\EventsHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use LiturgicalCalendar\Api\Http\Logs\LoggerFactory;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Tests\Support\ShadowProjectRootTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Swaggest\JsonSchema\InvalidValue;
use Swaggest\JsonSchema\Schema;
use LiturgicalCalendar\Tests\Support\MessageTexts;

/**
 * National, wider region and diocesan calendars can date a celebration relative to another one (#1152).
 *
 * The case that asked for it is Southern Africa, which keeps Our Lord Jesus Christ, the Eternal High Priest on the
 * Thursday after Trinity Sunday, where the `eternal_high_priest` setting only knows the Thursday after Pentecost.
 *
 * The rows are added to Croatia, Europe and Rome in a shadow copy of the project root.
 */
#[CoversClass(CalendarHandler::class)]
#[CoversClass(EventsHandler::class)]
final class CalendarRelativeDateTest extends AbstractHandlerTestCase
{
    use ShadowProjectRootTrait;

    private const array AFTER_TRINITY = ['day_of_the_week' => 'Thursday', 'relative_time' => 'after', 'event_key' => 'Trinity'];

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

        self::$root          = self::createShadowProjectRoot(Router::$apiFilePath, 'litcal-relative-dates');
        Router::$apiFilePath = self::$root . DIRECTORY_SEPARATOR;

        self::addRows(
            strtr(JsonData::NATIONAL_CALENDAR_FILE->path(), ['{nation}' => 'HR']),
            strtr(JsonData::NATIONAL_CALENDAR_I18N_FILE->path(), ['{nation}' => 'HR', '{locale}' => 'hr_HR']),
            [
                self::row('JesusChristEternalHighPriest', LitGrade::FEAST_LORD, self::AFTER_TRINITY),
                self::row('SecondFeastOfTheLord', LitGrade::FEAST_LORD, self::AFTER_TRINITY),
                self::row('BeforeAdvent', LitGrade::FEAST, ['day_of_the_week' => 'Friday', 'relative_time' => 'before', 'event_key' => 'Advent1']),
                self::row('FeastOfTheLordOnASunday', LitGrade::FEAST_LORD, ['day_of_the_week' => 'Sunday', 'relative_time' => 'after', 'event_key' => 'Trinity']),
                self::row('AfterNothing', LitGrade::FEAST, ['day_of_the_week' => 'Monday', 'relative_time' => 'after', 'event_key' => 'NoSuchEvent']),
                self::row('Unreadable', LitGrade::FEAST, 'no such day'),
                self::row('UnreadableAfter', LitGrade::FEAST, 'tuesday after Septembruary 22'),
                self::row('UnreadableWeekday', LitGrade::FEAST, 'blursday after September 22'),
                self::row('AfterACalendarDate', LitGrade::FEAST, 'tuesday after September 22'),
                self::row('PlainExpression', LitGrade::FEAST, 'third tuesday of october')
            ],
            ['ascension' => 'SUNDAY', 'corpus_christi' => 'SUNDAY']
        );
        $regionalRow = self::row(
            'RegionalAfterTrinity',
            LitGrade::FEAST,
            ['day_of_the_week' => 'Wednesday', 'relative_time' => 'after', 'event_key' => 'Trinity'],
            ['url' => 'https://example.org/%s', 'url_lang_map' => ['it' => 'it']]
        );
        // Rome needs the region's new row translated too.
        $europeItalian = strtr(JsonData::WIDER_REGION_I18N_FILE->path(), ['{wider_region}' => 'europe', '{locale}' => 'it_IT']);
        $names         = json_decode((string) file_get_contents($europeItalian), true, 512, JSON_THROW_ON_ERROR);
        file_put_contents($europeItalian, json_encode([...$names, 'RegionalAfterTrinity' => 'RegionalAfterTrinity'], JSON_THROW_ON_ERROR));
        self::addRows(
            strtr(JsonData::WIDER_REGION_FILE->path(), ['{wider_region}' => 'europe']),
            strtr(JsonData::WIDER_REGION_I18N_FILE->path(), ['{wider_region}' => 'europe', '{locale}' => 'hr_HR']),
            [$regionalRow]
        );
        self::addRows(
            strtr(JsonData::DIOCESAN_CALENDAR_FILE->path(), ['{nation}' => 'IT', '{diocese}' => 'romamo_it', '{diocese_name}' => 'Diocesi di Roma']),
            strtr(JsonData::DIOCESAN_CALENDAR_I18N_FILE->path(), ['{nation}' => 'IT', '{diocese}' => 'romamo_it', '{locale}' => 'it_IT']),
            [
                self::row('DiocesanAfterTrinity', LitGrade::FEAST, self::AFTER_TRINITY, ['form_rownum' => 100]),
                self::row('DiocesanAfterNothing', LitGrade::FEAST, ['day_of_the_week' => 'Monday', 'relative_time' => 'after', 'event_key' => 'NoSuchEvent'], ['form_rownum' => 101])
            ]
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

    /** @return array<string, array{int, string}> */
    public static function thursdaysAfterTrinity(): array
    {
        return [
            '2026' => [2026, '2026-06-04'],
            '2027' => [2027, '2027-05-27'],
            '2028' => [2028, '2028-06-15']
        ];
    }

    #[DataProvider('thursdaysAfterTrinity')]
    public function testANationalFeastOfTheLordIsDatedAfterTrinitySunday(int $year, string $date): void
    {
        $events = $this->calendar('HR', $year)['events'];

        self::assertSame("{$date}T00:00:00+00:00", $events['JesusChristEternalHighPriest']['date']);
        self::assertSame(LitGrade::FEAST_LORD->value, $events['JesusChristEternalHighPriest']['grade']);
        self::assertSame('mobile', $events['JesusChristEternalHighPriest']['type']);
        self::assertNotEmpty($events['JesusChristEternalHighPriest']['readings']);
    }

    public function testADateCanBeBeforeAnotherCelebration(): void
    {
        // The First Sunday of Advent is 28 November in 2027.
        self::assertSame('2027-11-26T00:00:00+00:00', $this->calendar('HR', 2027)['events']['BeforeAdvent']['date']);
    }

    public function testAFeastOfTheLordDoesNotReplaceASolemnity(): void
    {
        // The Sunday after Trinity Sunday is Corpus Christi here.
        $calendar = $this->calendar('HR', 2027);

        self::assertArrayNotHasKey('FeastOfTheLordOnASunday', $calendar['events']);
        self::assertArrayHasKey('CorpusChristi', $calendar['events']);
    }

    public function testAFeastOfTheLordReplacesAFeast(): void
    {
        // The Thursday after Trinity Sunday is 31 May, the Visitation, in 2029.
        $calendar = $this->calendar('HR', 2029);

        self::assertSame('2029-05-31T00:00:00+00:00', $calendar['events']['JesusChristEternalHighPriest']['date']);
        self::assertArrayNotHasKey('Visitation', $calendar['events']);
        // The translation may put the year before or after the name.
        self::assertNotEmpty(preg_grep('/JesusChristEternalHighPriest<\/i>.* 2029|2029.*JesusChristEternalHighPriest<\/i>/', $calendar['messages']));
        self::assertSame('2027-05-31T00:00:00+00:00', $this->calendar('HR', 2027)['events']['Visitation']['date']);
    }

    public function testASecondFeastOfTheLordIsNotReportedAsAdded(): void
    {
        $calendar = $this->calendar('HR', 2027);

        self::assertArrayHasKey('JesusChristEternalHighPriest', $calendar['events']);
        self::assertArrayNotHasKey('SecondFeastOfTheLord', $calendar['events']);
        // One message names both, the other says that the second was left out.
        $messages = array_values(preg_grep('/SecondFeastOfTheLord/', $calendar['messages']) ?: []);
        self::assertCount(2, $messages);
        self::assertStringContainsString('JesusChristEternalHighPriest', $messages[0]);
        // "nije dodan" or "nije dodano", agreeing with the noun the translation uses.
        self::assertStringContainsString('nije dodan', $messages[1]);
    }

    public function testAMissingReferenceIsReportedAndSkipped(): void
    {
        $calendar = $this->calendar('HR', 2027);

        self::assertArrayNotHasKey('AfterNothing', $calendar['events']);
        self::assertStringContainsString('NoSuchEvent', implode("\n", $calendar['messages']));
        // The rows that follow it are still applied.
        self::assertSame('2027-10-19T00:00:00+00:00', $calendar['events']['PlainExpression']['date']);
    }

    public function testAnUnreadableDateIsReportedAndSkipped(): void
    {
        $calendar = $this->calendar('HR', 2027);

        foreach (['Unreadable' => 'no such day', 'UnreadableAfter' => 'tuesday after Septembruary 22', 'UnreadableWeekday' => 'blursday after September 22'] as $key => $date) {
            self::assertArrayNotHasKey($key, $calendar['events']);
            $messages = array_values(preg_grep("/'{$key}'/", $calendar['messages']) ?: []);
            self::assertCount(1, $messages);
            self::assertStringContainsString($date, $messages[0]);
        }
        // The rows that follow them are still applied.
        self::assertArrayHasKey('PlainExpression', $calendar['events']);
    }

    public function testANationalDateCanBeRelativeToACalendarDate(): void
    {
        self::assertSame('2027-09-28T00:00:00+00:00', $this->calendar('HR', 2027)['events']['AfterACalendarDate']['date']);
    }

    public function testAWiderRegionCanUseARelativeDate(): void
    {
        self::assertSame('2027-05-26T00:00:00+00:00', $this->calendar('HR', 2027)['events']['RegionalAfterTrinity']['date']);
    }

    public function testADioceseCanUseARelativeDateAndSkipsAMissingReference(): void
    {
        $calendar = $this->calendar('romamo_it', 2027, 'diocese');

        self::assertSame('2027-05-27T00:00:00+00:00', $calendar['events']['romamo_it_DiocesanAfterTrinity']['date']);
        self::assertArrayNotHasKey('romamo_it_DiocesanAfterNothing', $calendar['events']);
        self::assertStringContainsString('NoSuchEvent', implode("\n", $calendar['messages']));
    }

    public function testTheEventsCatalogReturnsTheRelativeDate(): void
    {
        $response = ( new EventsHandler(['nation', 'HR']) )
            ->handle($this->requestFor('GET', '/events/nation/HR', ['Accept' => 'application/json', 'Accept-Language' => 'hr-HR']));

        self::assertSame(200, $response->getStatusCode());
        $events = array_column($this->decodeJsonBody($response)['litcal_events'], null, 'event_key');
        self::assertSame(self::AFTER_TRINITY, $events['JesusChristEternalHighPriest']['strtotime']);
        self::assertSame('third tuesday of october', $events['PlainExpression']['strtotime']);
    }

    public function testTheSourceSchemasAcceptARelativeDate(): void
    {
        $files = [
            [LitSchema::NATIONAL, strtr(JsonData::NATIONAL_CALENDAR_FILE->path(), ['{nation}' => 'HR'])],
            [LitSchema::WIDERREGION, strtr(JsonData::WIDER_REGION_FILE->path(), ['{wider_region}' => 'europe'])],
            [LitSchema::DIOCESAN, strtr(JsonData::DIOCESAN_CALENDAR_FILE->path(), ['{nation}' => 'IT', '{diocese}' => 'romamo_it', '{diocese_name}' => 'Diocesi di Roma'])]
        ];
        foreach ($files as [$schema, $file]) {
            $data = json_decode((string) file_get_contents($file), false, 512, JSON_THROW_ON_ERROR);
            Schema::import($schema->path())->in($data);
        }
        $this->addToAssertionCount(count($files));
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function invalidRegionalDates(): array
    {
        return [
            'both a fixed and a mobile date' => [['day' => 1, 'month' => 6, 'strtotime' => self::AFTER_TRINITY]],
            'a day and a mobile date'        => [['day' => 1, 'strtotime' => self::AFTER_TRINITY]],
            'no date'                        => [[]],
            'an unknown weekday'             => [['strtotime' => [...self::AFTER_TRINITY, 'day_of_the_week' => 'Someday']]],
            'an empty expression'            => [['strtotime' => '']]
        ];
    }

    /** @param array<string, mixed> $date */
    #[DataProvider('invalidRegionalDates')]
    public function testTheWiderRegionSchemaRejectsAnInvalidDate(array $date): void
    {
        $data = json_decode((string) file_get_contents(strtr(JsonData::WIDER_REGION_FILE->path(), ['{wider_region}' => 'europe'])), true, 512, JSON_THROW_ON_ERROR);
        $row  = array_pop($data['litcal']);
        unset($row['liturgical_event']['strtotime']);
        $row['liturgical_event'] += $date;
        $data['litcal']           = [$row];

        $this->expectException(InvalidValue::class);
        Schema::import(LitSchema::WIDERREGION->path())->in(json_decode(json_encode($data, JSON_THROW_ON_ERROR)));
    }

    public function testTheCalendarValidatesAgainstTheOutputSchema(): void
    {
        Schema::import(LitSchema::LITCAL->path())->in($this->calendar('HR', 2027)['body']);
        $this->addToAssertionCount(1);
    }

    /**
     * @param string|array<string, string> $strtotime
     * @param array<string, mixed> $metadata
     * @return array<string, mixed>
     */
    private static function row(string $key, LitGrade $grade, string|array $strtotime, array $metadata = []): array
    {
        return [
            'liturgical_event' => [
                'event_key' => $key,
                'color'     => ['white'],
                'grade'     => $grade->value,
                'common'    => ['Proper'],
                'strtotime' => $strtotime
            ],
            'metadata'         => ['action' => 'createNew', 'since_year' => 2012, ...$metadata]
        ];
    }

    /**
     * Append rows to a calendar's source file, and a name for each to one of its translation files.
     *
     * @param list<array<string, mixed>> $rows
     * @param array<string, string> $settings
     */
    private static function addRows(string $file, string $i18nFile, array $rows, array $settings = []): void
    {
        $data = json_decode((string) file_get_contents($file), false, 512, JSON_THROW_ON_ERROR);
        $i18n = json_decode((string) file_get_contents($i18nFile), true, 512, JSON_THROW_ON_ERROR);
        foreach ($rows as $row) {
            $data->litcal[]                              = $row;
            $i18n[$row['liturgical_event']['event_key']] = $row['liturgical_event']['event_key'];
        }
        foreach ($settings as $name => $value) {
            $data->settings->{$name} = $value;
        }
        file_put_contents($file, json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        file_put_contents($i18nFile, json_encode($i18n, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /** @return array{events: array<string, array<string, mixed>>, messages: list<string>, body: \stdClass} */
    private function calendar(string $id, int $year, string $type = 'nation'): array
    {
        $handler = new CalendarHandler([$type, $id, (string) $year]);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
        $response = $handler->handle($this->requestFor(
            'GET',
            "/calendar/{$type}/{$id}/{$year}?year_type=CIVIL",
            ['Accept' => 'application/json']
        )->withQueryParams(['year_type' => 'CIVIL']));

        self::assertSame(200, $response->getStatusCode());
        $body = $this->decodeJsonBody($response);

        return [
            'events'   => array_column($body['litcal'], null, 'event_key'),
            'messages' => MessageTexts::of($body['messages']),
            'body'     => json_decode((string) $response->getBody(), false, 512, JSON_THROW_ON_ERROR)
        ];
    }
}
