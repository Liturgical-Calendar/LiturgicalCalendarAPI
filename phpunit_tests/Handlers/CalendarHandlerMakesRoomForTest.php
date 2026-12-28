<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Handlers\EventsHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use LiturgicalCalendar\Api\Router;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A national `moveEvent` row names the celebration it makes room for by key in `makes_room_for` (#1312), and the
 * messages about the move name it in `event_keys`, after the celebration moved.
 */
#[CoversClass(CalendarHandler::class)]
final class CalendarHandlerMakesRoomForTest extends AbstractHandlerTestCase
{
    /** The rows that make room for no single celebration, and so name none. */
    private const array WITHOUT_A_KEY = [
        'CA' => ['StsJeanBrebeuf'],  // Canada keeps them on 26 September, the day of the Canadian martyrs, not 19 October
        'PL' => ['StJohnKanty'],     // moved for the proper calendars of the Polish dioceses
    ];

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
        setlocale(LC_ALL, 'C');
        parent::tearDown();
    }

    /**
     * The `moveEvent` rows of every national calendar: [nation, moved key, reason, makes_room_for or null, three years
     * the row applies to, the year it applies from].
     *
     * @return array<string, array{string, string, string, ?string, list<int>, int}>
     */
    public static function moveRows(): array
    {
        Router::getApiPaths();
        $rows  = [];
        $files = glob(strtr(JsonData::NATIONAL_CALENDAR_FILE->path(), ['{nation}' => '*']));
        self::assertIsArray($files);
        foreach ($files as $file) {
            $calendar = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            self::assertIsArray($calendar);
            self::assertIsArray($calendar['litcal']);
            $nation = basename($file, '.json');
            foreach ($calendar['litcal'] as $row) {
                self::assertIsArray($row);
                self::assertIsArray($row['metadata']);
                self::assertIsArray($row['liturgical_event']);
                if (( $row['metadata']['action'] ?? null ) !== 'moveEvent') {
                    continue;
                }
                $key = $row['liturgical_event']['event_key'];
                self::assertIsString($key);
                self::assertIsString($row['metadata']['reason']);
                $makesRoomFor = $row['metadata']['makes_room_for'] ?? null;
                self::assertTrue(null === $makesRoomFor || is_string($makesRoomFor));
                $since = $row['metadata']['since_year'];
                $until = $row['metadata']['until_year'] ?? 2027;
                self::assertIsInt($since);
                self::assertIsInt($until);
                // until_year is exclusive
                $years                = array_values(array_filter([$until - 3, $until - 2, $until - 1], static fn (int $y): bool => $y >= $since));
                $rows["$nation $key"] = [$nation, $key, $row['metadata']['reason'], $makesRoomFor, $years, $since];
            }
        }
        return $rows;
    }

    /** @return array<string, array<string, mixed>> */
    private function eventsOf(string $nation): array
    {
        $handler  = new EventsHandler(['nation', $nation]);
        $response = $handler->handle($this->requestFor('GET', "/events/nation/$nation", ['Accept-Language' => 'en']));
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

    /** @return list<array<string, mixed>> */
    private function messagesOf(string $nation, int $year): array
    {
        $handler = new CalendarHandler(['nation', $nation, (string) $year]);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
        $response = $handler->handle($this->requestFor('GET', "/calendar/nation/$nation/$year", ['Accept' => 'application/json']));
        self::assertSame(200, $response->getStatusCode());
        $body = $this->decodeJsonBody($response);
        self::assertIsArray($body['messages']);
        $messages = [];
        foreach ($body['messages'] as $message) {
            self::assertIsArray($message);
            $messages[] = $message;
        }
        return $messages;
    }

    /** @param list<int> $years */
    #[DataProvider('moveRows')]
    public function testEveryMoveNamesTheKeyOfTheCelebrationItMakesRoomFor(string $nation, string $key, string $reason, ?string $makesRoomFor, array $years, int $since): void
    {
        if (in_array($key, self::WITHOUT_A_KEY[$nation] ?? [], true)) {
            self::assertNull($makesRoomFor, "$nation $key makes room for no single celebration");
            return;
        }
        self::assertNotNull($makesRoomFor, "$nation $key names the key of '$reason'");
        self::assertNotSame($key, $makesRoomFor);
        self::assertArrayHasKey($makesRoomFor, $this->eventsOf($nation), "'$makesRoomFor' is a celebration of the calendar of $nation");
    }

    /** @param list<int> $years */
    #[DataProvider('moveRows')]
    public function testTheTransferMessagesNameBothCelebrations(string $nation, string $key, string $reason, ?string $makesRoomFor, array $years, int $since): void
    {
        if (in_array($key, self::WITHOUT_A_KEY[$nation] ?? [], true)) {
            $this->addToAssertionCount(1);
            return;
        }
        self::assertNotNull($makesRoomFor, "$nation $key names the key of '$reason'");
        $found = 0;
        foreach ($years as $year) {
            foreach ($this->messagesOf($nation, $year) as $message) {
                self::assertIsArray($message['event_keys']);
                self::assertIsString($message['text']);
                if (( $message['event_keys'][0] ?? null ) !== $key) {
                    continue;
                }
                // The transfer and suppression messages quote the reason; the "has been moved since" and "not applied"
                // messages name the nation and the year the row applies from instead, in every language.
                $aboutTheMove = str_contains($message['text'], $reason)
                    || ( str_contains($message['text'], "'$nation'") && str_contains($message['text'], (string) $since) );
                if (false === $aboutTheMove) {
                    continue;
                }
                ++$found;
                self::assertSame($makesRoomFor, $message['event_keys'][1] ?? null, "$year: " . $message['text']);
            }
        }
        self::assertGreaterThan(0, $found, "a message about the move of $nation $key in " . implode(', ', $years));
    }
}
