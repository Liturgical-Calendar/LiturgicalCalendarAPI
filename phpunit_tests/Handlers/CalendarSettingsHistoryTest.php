<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use LiturgicalCalendar\Api\Http\Logs\LoggerFactory;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Tests\Support\ShadowProjectRootTrait;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A calendar of a past year has the settings of that year (#1153), as `settings_history` gives them.
 *
 * In a shadow copy of the project root, Italy and the diocese of Agrigento get a made-up history. Italy keeps the
 * Ascension on Sunday today, with the Assumption and the Immaculate Conception as holy days; Agrigento has the same
 * settings of its own.
 */
#[CoversClass(CalendarHandler::class)]
final class CalendarSettingsHistoryTest extends AbstractHandlerTestCase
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

        self::$root          = self::createShadowProjectRoot(Router::$apiFilePath, 'litcal-settings-history');
        Router::$apiFilePath = self::$root . DIRECTORY_SEPARATOR;

        self::addHistory(strtr(JsonData::NATIONAL_CALENDAR_FILE->path(), ['{nation}' => 'IT']), [
            ['until_year' => 2004, 'ascension' => 'THURSDAY'],
            ['until_year' => 2010, 'holydays_of_obligation' => ['Assumption' => false, 'ImmaculateConception' => false]]
        ]);
        self::addHistory(
            strtr(JsonData::DIOCESAN_CALENDAR_FILE->path(), [
                '{nation}'       => 'IT',
                '{diocese}'      => 'agrige_it',
                '{diocese_name}' => 'Arcidiocesi di Agrigento'
            ]),
            [['until_year' => 2000, 'ascension' => 'THURSDAY']]
        );
    }

    /** @param list<array<string,mixed>> $history */
    private static function addHistory(string $file, array $history): void
    {
        $calendar = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($calendar)) {
            throw new \RuntimeException("No calendar in {$file}");
        }
        $calendar['settings_history'] = $history;
        file_put_contents($file, json_encode($calendar, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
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

    /**
     * @param list<string> $path
     * @return array{settings:array<string,mixed>,events:array<string,array<string,mixed>>}
     */
    private function calendar(array $path, string $yearType = 'CIVIL'): array
    {
        $handler = new CalendarHandler($path);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
        $request  = $this->requestFor('GET', '/calendar/' . implode('/', $path), ['Accept' => 'application/json'])
            ->withQueryParams(['year_type' => $yearType]);
        $response = $handler->handle($request);
        self::assertSame(200, $response->getStatusCode());
        $body = $this->decodeJsonBody($response);

        $events = [];
        foreach ($body['litcal'] as $event) {
            $events[$event['event_key']] = $event;
        }
        return ['settings' => $body['settings'], 'events' => $events];
    }

    public function testTheAscensionIsOnThursdayUntilTheYearOfTheChange(): void
    {
        $before = $this->calendar(['nation', 'IT', '2003']);
        self::assertSame('THURSDAY', $before['settings']['ascension']);
        self::assertSame('2003-05-29T00:00:00+00:00', $before['events']['Ascension']['date']);

        $after = $this->calendar(['nation', 'IT', '2004']);
        self::assertSame('SUNDAY', $after['settings']['ascension']);
        self::assertSame('2004-05-23T00:00:00+00:00', $after['events']['Ascension']['date']);
    }

    /** The liturgical year 2010 begins in Advent 2009, so the Immaculate Conception changes before the Assumption. */
    public function testHolyDaysOfObligationChangeWithTheLiturgicalYear(): void
    {
        $of2009 = $this->calendar(['nation', 'IT', '2009']);
        self::assertNotTrue($of2009['events']['Assumption']['holy_day_of_obligation'] ?? null);
        self::assertTrue($of2009['events']['ImmaculateConception']['holy_day_of_obligation']);
        self::assertTrue($of2009['events']['AllSaints']['holy_day_of_obligation']);

        self::assertNotTrue($this->calendar(['nation', 'IT', '2008'])['events']['ImmaculateConception']['holy_day_of_obligation'] ?? null);

        // Each calendar of a liturgical year starts with the December before
        self::assertNotTrue($this->calendar(['nation', 'IT', '2009'], 'LITURGICAL')['events']['ImmaculateConception']['holy_day_of_obligation'] ?? null);
        $of2010 = $this->calendar(['nation', 'IT', '2010'], 'LITURGICAL');
        self::assertStringStartsWith('2009-12-08', $of2010['events']['ImmaculateConception']['date']);
        self::assertTrue($of2010['events']['ImmaculateConception']['holy_day_of_obligation']);
        self::assertTrue($of2010['events']['Assumption']['holy_day_of_obligation']);
    }

    public function testADioceseHasItsOwnHistory(): void
    {
        self::assertSame('THURSDAY', $this->calendar(['diocese', 'agrige_it', '1999'])['settings']['ascension']);
        // Its own current setting outranks what the nation still had
        self::assertSame('SUNDAY', $this->calendar(['diocese', 'agrige_it', '2000'])['settings']['ascension']);
        self::assertSame('THURSDAY', $this->calendar(['nation', 'IT', '2000'])['settings']['ascension']);
    }
}
