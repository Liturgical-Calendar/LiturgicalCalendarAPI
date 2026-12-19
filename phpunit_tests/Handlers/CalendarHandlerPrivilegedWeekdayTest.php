<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A feast (Table of Liturgical Days, nn. 5, 7, 8) precedes a privileged weekday (n. 9: the weekdays of Lent, of Advent
 * from 17 December, and within the Octave of Christmas), in the General Roman Calendar as in a national one: the weekday
 * is not kept beside it.
 */
#[CoversClass(CalendarHandler::class)]
final class CalendarHandlerPrivilegedWeekdayTest extends AbstractHandlerTestCase
{
    /** @var array<string, mixed> */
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
        parent::tearDown();
    }

    /**
     * @param list<string> $pathParts
     * @return array<string,list<string>> The event keys of each day.
     */
    private function days(array $pathParts, string $uri): array
    {
        $handler = new CalendarHandler($pathParts);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
        $response = $handler->handle($this->requestFor('GET', $uri, ['Accept' => 'application/json']));
        self::assertSame(200, $response->getStatusCode());
        $body = $this->decodeJsonBody($response);
        self::assertIsArray($body['litcal'] ?? null);

        $days = [];
        foreach ($body['litcal'] as $event) {
            self::assertIsArray($event);
            self::assertIsString($event['event_key']);
            self::assertIsString($event['date']);
            if (false === str_ends_with($event['event_key'], '_vigil')) {
                $days[substr($event['date'], 0, 10)][] = $event['event_key'];
            }
        }
        return $days;
    }

    /** The Chair of St Peter, a feast, on Thursday 22 February 2024, in the first week of Lent. */
    public function testTheChairOfStPeterRemovesTheWeekdayOfLentInTheGeneralRomanCalendar(): void
    {
        $days = $this->days(['2024'], '/calendar/2024');

        self::assertSame(['ChairStPeter'], $days['2024-02-22']);
    }

    /** St Casimir, a feast in Poland, on Saturday 4 March 2023, in the first week of Lent (opoka.org.pl). */
    public function testStCasimirRemovesTheWeekdayOfLentInPoland(): void
    {
        $days = $this->days(['nation', 'PL', '2023'], '/calendar/nation/PL/2023');

        self::assertSame(['StCasimir'], $days['2023-03-04']);
    }
}
