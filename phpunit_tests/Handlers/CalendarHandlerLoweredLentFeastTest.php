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
 * A feast precedes a weekday of Lent, so the weekday is not created beside it; but a national row may lower the feast.
 * The weekday of Lent is then created after the rows, and the celebration, now a memorial on a weekday of Lent, is
 * reduced to a Commemoration (Table of Liturgical Days, n. 12).
 *
 * The United States, in a shadow copy of the project root, lower the Chair of St Peter (22 February) to an optional
 * memorial; in 2024 it falls on Thursday of the First Week of Lent.
 */
#[CoversClass(CalendarHandler::class)]
final class CalendarHandlerLoweredLentFeastTest extends AbstractHandlerTestCase
{
    use ShadowProjectRootTrait;

    private static string $root = '';

    /** @var array<string, mixed> */
    private array $savedServer = [];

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

        self::$root          = self::createShadowProjectRoot(Router::$apiFilePath, 'litcal-lowered-lent-feast');
        Router::$apiFilePath = self::$root . DIRECTORY_SEPARATOR;

        $file     = strtr(JsonData::NATIONAL_CALENDAR_FILE->path(), ['{nation}' => 'US']);
        $calendar = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($calendar) || !is_array($calendar['litcal'] ?? null)) {
            throw new \RuntimeException("No litcal in {$file}");
        }
        $calendar['litcal'][] = [
            'liturgical_event' => ['event_key' => 'ChairStPeter', 'grade' => LitGrade::MEMORIAL_OPT->value],
            'metadata'         => ['action' => 'setProperty', 'property' => 'grade', 'since_year' => 2020]
        ];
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
        // Router::isLocalhost() bypasses the engine cache.
        $this->savedServer      = $_SERVER;
        $_SERVER['SERVER_NAME'] = 'localhost';
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->savedServer;
        parent::tearDown();
    }

    public function testTheWeekdayOfLentReturnsBesideALoweredFeast(): void
    {
        $handler = new CalendarHandler(['nation', 'US', '2024']);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
        $response = $handler->handle($this->requestFor('GET', '/calendar/nation/US/2024', ['Accept' => 'application/json', 'Accept-Language' => 'en']));
        self::assertSame(200, $response->getStatusCode());
        $body = $this->decodeJsonBody($response);
        self::assertIsArray($body['litcal'] ?? null);
        self::assertIsArray($body['messages'] ?? null);

        $days   = [];
        $events = [];
        foreach ($body['litcal'] as $event) {
            self::assertIsArray($event);
            self::assertIsString($event['event_key']);
            self::assertIsString($event['date']);
            $events[$event['event_key']]           = $event;
            $days[substr($event['date'], 0, 10)][] = $event['event_key'];
        }

        self::assertContains('LentWeekday1Thursday', $days['2024-02-22'] ?? []);
        self::assertContains('ChairStPeter', $days['2024-02-22'] ?? []);
        self::assertSame(LitGrade::COMMEMORATION->value, $events['ChairStPeter']['grade']);

        $reduced = array_filter(
            MessageTexts::of($body['messages']),
            static fn (mixed $m): bool => is_string($m) && str_contains($m, 'Chair of Saint Peter') && str_contains($m, 'rank reduced to Commemoration')
        );
        self::assertCount(1, $reduced);
    }
}
