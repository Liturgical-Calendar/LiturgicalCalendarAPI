<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Enum\LitSchema;
use LiturgicalCalendar\Api\Enum\SundayTransfer;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use LiturgicalCalendar\Api\Http\Logs\LoggerFactory;
use LiturgicalCalendar\Api\Models\RegionalData\CalendarSettingsHistory;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Tests\Support\ShadowProjectRootTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Swaggest\JsonSchema\Schema;

/**
 * A national calendar can celebrate the Assumption and All Saints on the Sunday after their date (#1151).
 *
 * Shown on Italy's calendar in a shadow copy of the project root, with both settings from the year 2016 on.
 */
#[CoversClass(CalendarHandler::class)]
#[CoversClass(CalendarSettingsHistory::class)]
#[CoversClass(SundayTransfer::class)]
final class CalendarSolemnitiesOnSundayTest extends AbstractHandlerTestCase
{
    use ShadowProjectRootTrait;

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

        self::$root          = self::createShadowProjectRoot(Router::$apiFilePath, 'litcal-solemnities-on-sunday');
        Router::$apiFilePath = self::$root . DIRECTORY_SEPARATOR;

        $itFile   = strtr(JsonData::NATIONAL_CALENDAR_FILE->path(), ['{nation}' => 'IT']);
        $calendar = json_decode((string) file_get_contents($itFile), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($calendar) || !is_array($calendar['settings'] ?? null)) {
            throw new \RuntimeException("No calendar settings in {$itFile}");
        }
        $calendar['settings']        += ['assumption' => 'SUNDAY_AFTER', 'all_saints' => 'SUNDAY_AFTER'];
        $calendar['settings_history'] = [['until_year' => 2016, 'assumption' => 'FIXED_DATE', 'all_saints' => 'FIXED_DATE']];
        file_put_contents($itFile, json_encode($calendar, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        // Boston has both from 2016 on, and the Assumption already before: the nation has neither
        $bostonFile = strtr(JsonData::DIOCESAN_CALENDAR_FILE->path(), [
            '{nation}'       => 'US',
            '{diocese}'      => 'boston_us',
            '{diocese_name}' => 'Archdiocese of Boston (Massachusetts)'
        ]);
        $calendar   = json_decode((string) file_get_contents($bostonFile), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($calendar)) {
            throw new \RuntimeException("No calendar in {$bostonFile}");
        }
        $calendar['settings']         = ['assumption' => 'SUNDAY_AFTER', 'all_saints' => 'SUNDAY_AFTER'] + ( $calendar['settings'] ?? [] );
        $calendar['settings_history'] = [['until_year' => 2016, 'all_saints' => 'FIXED_DATE']];
        file_put_contents($bostonFile, json_encode($calendar, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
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
        // Router::isLocalhost() bypasses the engine cache, which hashes source data but not PHP.
        self::$savedServer      = $_SERVER;
        $_SERVER['SERVER_NAME'] = 'localhost';
    }

    protected function tearDown(): void
    {
        $_SERVER = self::$savedServer;
        parent::tearDown();
    }

    private function response(string $id, int $year, ReturnTypeParam $returnType = ReturnTypeParam::JSON, string $category = 'nation'): string
    {
        $handler = new CalendarHandler([$category, $id, (string) $year]);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON, ReturnTypeParam::XML]);
        $request  = $this->requestFor('GET', "/calendar/{$category}/{$id}/{$year}", ['Accept' => 'application/json'])
            ->withQueryParams(['return_type' => $returnType->value]);
        $response = $handler->handle($request);
        self::assertSame(200, $response->getStatusCode());
        return (string) $response->getBody();
    }

    /** @return array{settings:array<string,mixed>,days:array<string,list<string>>,events:array<string,array<string,mixed>>} */
    private function calendar(string $id, int $year, string $category = 'nation'): array
    {
        $body = json_decode($this->response($id, $year, category: $category), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        $days = $events = [];
        foreach ($body['litcal'] as $event) {
            $events[$event['event_key']]           = $event;
            $days[substr($event['date'], 0, 10)][] = $event['event_key'];
        }
        return ['settings' => $body['settings'], 'days' => $days, 'events' => $events];
    }

    /**
     * @param list<string> $eventKeys
     * @return list<string>
     */
    private static function withoutVigils(array $eventKeys): array
    {
        return array_values(array_filter($eventKeys, static fn (string $key): bool => !str_ends_with($key, '_vigil')));
    }

    /** @return array<string,array{int,string,string,string}> Year, then the dates of the Assumption, All Saints and All Souls. */
    public static function years(): array
    {
        return [
            'before the change'                          => [2015, '08-15', '11-01', '11-02'],
            '15 August is a Monday'                      => [2022, '08-21', '11-06', '11-02'],
            '15 August is a Tuesday'                     => [2023, '08-20', '11-05', '11-02'],
            '15 August is a Wednesday'                   => [2029, '08-19', '11-04', '11-02'],
            '15 August is a Thursday'                    => [2024, '08-18', '11-03', '11-02'],
            '1 November is a Saturday'                   => [2025, '08-17', '11-02', '11-03'],
            '15 August is a Saturday, 1 November Sunday' => [2026, '08-16', '11-01', '11-02'],
            '15 August is a Sunday'                      => [2027, '08-15', '11-07', '11-02']
        ];
    }

    #[DataProvider('years')]
    public function testTheSolemnitiesAreOnSunday(int $year, string $assumption, string $allSaints, string $allSouls): void
    {
        $calendar = $this->calendar('IT', $year);
        foreach (['Assumption' => $assumption, 'AllSaints' => $allSaints, 'AllSouls' => $allSouls] as $eventKey => $date) {
            self::assertSame([$eventKey], self::withoutVigils($calendar['days']["{$year}-{$date}"]), "{$eventKey} has its day to itself");
        }
        self::assertSame($year < 2016 ? 'FIXED_DATE' : 'SUNDAY_AFTER', $calendar['settings']['all_saints']);
        self::assertTrue($calendar['events']['AllSaints']['holy_day_of_obligation']);

        // The vigil moves along, and no day is left empty
        $eve = ( new \DateTimeImmutable("{$year}-{$allSaints}") )->modify('-1 day')->format('Y-m-d');
        self::assertContains('AllSaints_vigil', $calendar['days'][$eve]);
        foreach (['08-14', '08-15', '08-16', '10-31', '11-01', '11-02', '11-03'] as $date) {
            self::assertNotEmpty(self::withoutVigils($calendar['days']["{$year}-{$date}"] ?? []), "nothing on {$year}-{$date}");
        }
    }

    public function testTheOriginalDateGetsItsWeekdayWithReadings(): void
    {
        $calendar = $this->calendar('IT', 2023);
        self::assertSame(['OrdWeekday19Tuesday'], $calendar['days']['2023-08-15']);
        self::assertNotEmpty($calendar['events']['OrdWeekday19Tuesday']['readings']);
        self::assertArrayNotHasKey('OrdSunday20', $calendar['events']);
    }

    public function testTheSettingsAreValidInJsonAndXml(): void
    {
        $body = json_decode($this->response('IT', 2023), false, 512, JSON_THROW_ON_ERROR);
        self::assertInstanceOf(\stdClass::class, $body);
        Schema::import(LitSchema::LITCAL->path() . '#/properties/settings')->in($body->settings);

        $xml = new \DOMDocument();
        self::assertTrue($xml->loadXML($this->response('IT', 2023, ReturnTypeParam::XML)));
        self::assertTrue($xml->schemaValidate(JsonData::SCHEMAS_FOLDER->path() . '/LiturgicalCalendar.xsd'));
        self::assertSame('SUNDAY_AFTER', $xml->getElementsByTagName('AllSaints')->item(0)?->textContent);
    }

    public function testADioceseCanHaveTheSettingsWhenItsNationDoesNot(): void
    {
        $calendar = $this->calendar('boston_us', 2023, 'diocese');
        self::assertSame('SUNDAY_AFTER', $calendar['settings']['assumption']);
        self::assertSame('SUNDAY_AFTER', $calendar['settings']['all_saints']);
        self::assertContains('Assumption', $calendar['days']['2023-08-20']);
        self::assertContains('AllSaints', $calendar['days']['2023-11-05']);

        $before = $this->calendar('boston_us', 2015, 'diocese');
        self::assertContains('Assumption', $before['days']['2015-08-16']);
        self::assertContains('AllSaints', $before['days']['2015-11-01']);
        self::assertSame('FIXED_DATE', $before['settings']['all_saints']);
    }

    public function testACalendarWithoutTheSettingsDoesNotEchoThem(): void
    {
        $calendar = $this->calendar('US', 2025);
        self::assertArrayNotHasKey('assumption', $calendar['settings']);
        self::assertContains('AllSaints', $calendar['days']['2025-11-01']);
        self::assertContains('AllSouls', $calendar['days']['2025-11-02']);
    }
}
