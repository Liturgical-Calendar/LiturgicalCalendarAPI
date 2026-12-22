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

/**
 * #1196: Pentecost, and the Ascension where it is kept on the Seventh Sunday of Easter, are Sundays of Easter. A proper
 * Solemnity that falls on either is moved as from any other Sunday of Easter (GNLY 5), to the Monday after under the
 * default setting, not left to the Bishops' Conference (GNLY 60).
 *
 * In 2030 Easter is on 21 April, the Ascension (kept on Sunday in the United States) on 2 June, Pentecost on 9 June.
 */
final class CalendarSolemnityOnEasterSundaysTest extends AbstractHandlerTestCase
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

        self::$root          = self::createShadowProjectRoot(Router::$apiFilePath, 'litcal-easter-sundays');
        Router::$apiFilePath = self::$root . DIRECTORY_SEPARATOR;

        $rows     = [
            'TestSolemnityJune2' => [6, 2, 'Test Solemnity on 2 June'],
            'TestSolemnityJune9' => [6, 9, 'Test Solemnity on 9 June'],
        ];
        $usFile   = strtr(JsonData::NATIONAL_CALENDAR_FILE->path(), ['{nation}' => 'US']);
        $calendar = json_decode((string) file_get_contents($usFile), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($calendar) || !is_array($calendar['litcal'] ?? null)) {
            throw new \RuntimeException("No litcal in {$usFile}");
        }
        foreach ($rows as $key => [$month, $day]) {
            $calendar['litcal'][] = [
                'liturgical_event' => ['event_key' => $key, 'color' => ['white'], 'grade' => LitGrade::SOLEMNITY->value, 'day' => $day, 'month' => $month, 'common' => ['Proper']],
                'metadata'         => ['action' => 'createNew', 'since_year' => 2030, 'until_year' => 2031],
            ];
        }
        file_put_contents($usFile, json_encode($calendar, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        $i18nFile = strtr(JsonData::NATIONAL_CALENDAR_I18N_FILE->path(), ['{nation}' => 'US', '{locale}' => 'en_US']);
        $i18n     = json_decode((string) file_get_contents($i18nFile), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($i18n)) {
            throw new \RuntimeException("No translations in {$i18nFile}");
        }
        $i18n += array_map(static fn (array $row): string => $row[2], $rows);
        file_put_contents($i18nFile, json_encode($i18n, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        $lectionaryFile = strtr(JsonData::NATIONAL_CALENDAR_LECTIONARY_FILE->path(), ['{nation}' => 'US', '{locale}' => 'en_US']);
        $lectionary     = json_decode((string) file_get_contents($lectionaryFile), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($lectionary)) {
            throw new \RuntimeException("No readings in {$lectionaryFile}");
        }
        $readings    = ['first_reading' => '', 'responsorial_psalm' => '', 'second_reading' => '', 'gospel_acclamation' => '', 'gospel' => ''];
        $lectionary += array_map(static fn (): array => $readings, $rows);
        file_put_contents($lectionaryFile, json_encode($lectionary, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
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

    /** @return array<string, string> the day of each event, by key */
    private function days(): array
    {
        $handler = new CalendarHandler(['nation', 'US', '2030']);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
        $response = $handler->handle($this->requestFor('GET', '/calendar/nation/US/2030', ['Accept' => 'application/json']));
        self::assertSame(200, $response->getStatusCode());
        $body = $this->decodeJsonBody($response);
        self::assertIsArray($body['litcal'] ?? null);
        $days = [];
        foreach ($body['litcal'] as $event) {
            self::assertIsArray($event);
            self::assertIsString($event['event_key']);
            self::assertIsString($event['date']);
            $days[$event['event_key']] = substr($event['date'], 0, 10);
        }
        return $days;
    }

    public function testASolemnityOnPentecostMovesToTheMondayAfter(): void
    {
        $days = $this->days();
        self::assertSame('2030-06-09', $days['Pentecost'] ?? null);
        self::assertSame('2030-06-10', $days['TestSolemnityJune9'] ?? null);
    }

    public function testASolemnityOnTheSundayOfTheAscensionMovesToTheMondayAfter(): void
    {
        $days = $this->days();
        self::assertSame('2030-06-02', $days['Ascension'] ?? null);
        self::assertSame('2030-06-03', $days['TestSolemnityJune2'] ?? null);
    }
}
