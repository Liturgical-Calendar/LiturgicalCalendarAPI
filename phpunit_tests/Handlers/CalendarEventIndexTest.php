<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use LiturgicalCalendar\Api\Models\Calendar\LiturgicalEvent;

/**
 * `event_idx` numbers the events of one calendar from 0 (#1197). It used to count every event created in the process,
 * so a long test run (or a long-lived worker) served indexes past the bounds `LitCal.json` and the XSD set.
 */
final class CalendarEventIndexTest extends AbstractHandlerTestCase
{
    public function testEachCalendarNumbersItsEventsFromZero(): void
    {
        // As if many calendars had been built in this process already.
        ( new \ReflectionProperty(LiturgicalEvent::class, 'internal_index') )->setValue(null, 50000);

        // Localhost never reads or writes the engine cache, so the calendar is built here and now.
        $serverAddress          = $_SERVER['SERVER_ADDR'] ?? null;
        $_SERVER['SERVER_ADDR'] = '127.0.0.1';
        try {
            $handler = new CalendarHandler(['nation', 'IT', '2025']);
            $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
            $response = $handler->handle($this->requestFor('GET', '/calendar/nation/IT/2025', ['Accept' => 'application/json']));
        } finally {
            if (null === $serverAddress) {
                unset($_SERVER['SERVER_ADDR']);
            } else {
                $_SERVER['SERVER_ADDR'] = $serverAddress;
            }
        }
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());

        $body = json_decode((string) $response->getBody(), flags: JSON_THROW_ON_ERROR);
        self::assertInstanceOf(\stdClass::class, $body);
        self::assertIsArray($body->litcal);
        $indexes = array_map(static fn (\stdClass $event): int => (int) $event->event_idx, $body->litcal);
        self::assertNotEmpty($indexes);
        self::assertSame(0, min($indexes));
        self::assertLessThan(2000, max($indexes));
    }
}
