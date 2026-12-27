<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\Rite;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Handlers\EventsHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use LiturgicalCalendar\Api\Router;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * For an Ambrosian diocese the diocese is the whole calendar: there is no nation or group beside which its own
 * celebrations must be told apart. So `/calendar` gives them their bare keys and the names the ordo prints, and
 * `/events` must give them the same, or a client cannot find in one what it took from the other (#1313).
 */
#[CoversClass(EventsHandler::class)]
final class AmbrosianDiocesanEventKeysTest extends AbstractHandlerTestCase
{
    /** @var array<mixed> */
    private array $savedServer = [];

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
        // EventsHandler::setLocale() sets the process-wide locale; see EventsHandlerRiteRoutingTest::tearDown().
        setlocale(LC_ALL, 'C');
        parent::tearDown();
    }

    /** @return array<string, array{string, string}> */
    public static function dioceses(): array
    {
        return [
            'Milan'   => ['IT', 'milano_it'],
            'Bergamo' => ['IT', 'bergam_it'],
            'Novara'  => ['IT', 'novara_it'],
            'Lugano'  => ['CH', 'lugano_ch'],
        ];
    }

    /**
     * The keys of the celebrations the diocese's `createNew` rows add, read from its source file.
     *
     * @return list<string>
     */
    private static function createdKeys(string $nation, string $dioceseId): array
    {
        $files = glob(Router::$apiFilePath . "jsondata/sourcedata/rite/ambrosian/calendars/dioceses/$nation/$dioceseId/*.json");
        self::assertIsArray($files);
        self::assertCount(1, $files, "one source file for $dioceseId");
        $data = json_decode((string) file_get_contents($files[0]), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        self::assertIsArray($data['litcal']);
        $keys = [];
        foreach ($data['litcal'] as $row) {
            self::assertIsArray($row);
            self::assertIsArray($row['metadata']);
            self::assertIsArray($row['liturgical_event']);
            if (!isset($row['metadata']['action']) || $row['metadata']['action'] === 'createNew') {
                self::assertIsString($row['liturgical_event']['event_key']);
                $keys[] = $row['liturgical_event']['event_key'];
            }
        }
        return $keys;
    }

    /** @return array<string, array<string, mixed>> */
    private function eventsByKey(string $dioceseId): array
    {
        $handler  = new EventsHandler(['diocese', $dioceseId], Rite::AMBROSIAN);
        $response = $handler->handle($this->requestFor('GET', "/events/ambrosian/diocese/$dioceseId", ['Accept-Language' => 'it']));
        self::assertSame(200, $response->getStatusCode());
        $body = $this->decodeJsonBody($response);
        self::assertIsArray($body['litcal_events']);
        $byKey = [];
        foreach ($body['litcal_events'] as $event) {
            self::assertIsArray($event);
            self::assertIsString($event['event_key']);
            $byKey[$event['event_key']] = $event;
        }
        return $byKey;
    }

    /** @return array<string, array<string, mixed>> */
    private function calendarByKey(string $dioceseId, int $year): array
    {
        $handler = new CalendarHandler(['diocese', $dioceseId, (string) $year], Rite::AMBROSIAN);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
        $response = $handler->handle($this->requestFor(
            'GET',
            "/calendar/ambrosian/diocese/$dioceseId/$year",
            ['Accept' => 'application/json', 'Accept-Language' => 'it']
        ));
        self::assertSame(200, $response->getStatusCode());
        $body = $this->decodeJsonBody($response);
        self::assertIsArray($body['litcal']);
        $byKey = [];
        foreach ($body['litcal'] as $event) {
            self::assertIsArray($event);
            self::assertIsString($event['event_key']);
            $byKey[$event['event_key']] = $event;
        }
        return $byKey;
    }

    #[DataProvider('dioceses')]
    public function testEventsGivesTheDiocesesOwnCelebrationsTheirBareKeys(string $nation, string $dioceseId): void
    {
        $events = $this->eventsByKey($dioceseId);
        $keys   = self::createdKeys($nation, $dioceseId);
        self::assertNotEmpty($keys, "$dioceseId adds celebrations of its own");

        foreach ($keys as $key) {
            self::assertArrayHasKey($key, $events, "/events lists $dioceseId's '$key' under its bare key");
            self::assertArrayNotHasKey($dioceseId . '_' . $key, $events);
            self::assertIsString($events[$key]['name']);
            self::assertStringStartsNotWith('[', $events[$key]['name'], "'$key' keeps its printed name");
        }
    }

    #[DataProvider('dioceses')]
    public function testEveryDiocesanKeyOfTheCalendarIsInTheEvents(string $nation, string $dioceseId): void
    {
        $events  = $this->eventsByKey($dioceseId);
        $created = self::createdKeys($nation, $dioceseId);
        $found   = 0;

        foreach ([2025, 2026] as $year) {
            foreach ($this->calendarByKey($dioceseId, $year) as $key => $event) {
                if (!in_array($key, $created, true)) {
                    continue;
                }
                ++$found;
                self::assertArrayHasKey($key, $events, "/calendar $year has $dioceseId's '$key': /events must list it");
                self::assertSame($event['name'], $events[$key]['name'], "'$key' has the same name in both");
            }
        }

        self::assertGreaterThan(0, $found, "$dioceseId keeps at least one of its own celebrations in 2025 or 2026");
    }
}
