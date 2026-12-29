<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;

/**
 * Reads US calendars for the tests of the US proper (#1331). The using class extends AbstractHandlerTestCase.
 */
trait UsCalendarHelpers
{
    /**
     * @return list<array<string,mixed>>
     */
    private function us(int $year): array
    {
        return $this->litcal("/calendar/nation/US/{$year}?year_type=CIVIL", ['nation', 'US', (string) $year], ['Accept-Language' => 'en-US']);
    }

    /**
     * @param list<array<string,mixed>> $events
     */
    private static function nameOf(array $events, string $eventKey, int $year): string
    {
        $found = self::occurrences($events, $eventKey, $year);
        self::assertNotSame([], $found, "No {$eventKey} in {$year}");
        self::assertIsString($found[0]['name']);
        return $found[0]['name'];
    }

    /**
     * @param list<string> $pathParams
     * @param array<string,string> $headers
     * @return array<string,mixed>
     */
    private function body(string $uri, array $pathParams, array $headers = []): array
    {
        $handler = new CalendarHandler($pathParams);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON, ReturnTypeParam::YAML, ReturnTypeParam::XML, ReturnTypeParam::ICS]);
        $response = $handler->handle($this->requestFor('GET', $uri, ['Accept' => 'application/json', 'Accept-Language' => 'en'] + $headers));
        self::assertSame(200, $response->getStatusCode(), $uri);
        return $this->decodeJsonBody($response);
    }

    /**
     * @param list<string> $pathParams
     * @param array<string,string> $headers
     * @return list<array<string,mixed>>
     */
    private function litcal(string $uri, array $pathParams, array $headers = []): array
    {
        /** @var list<array<string,mixed>> $litcal */
        $litcal = $this->body($uri, $pathParams, $headers)['litcal'];
        return $litcal;
    }

    /**
     * @param list<array<string,mixed>> $events
     * @return list<array<string,mixed>>
     */
    private static function occurrences(array $events, string $eventKey, int $year): array
    {
        return array_values(array_filter(
            $events,
            static fn (array $event): bool => $event['event_key'] === $eventKey && is_string($event['date']) && str_starts_with($event['date'], (string) $year)
        ));
    }

    /**
     * @param list<array<string,mixed>> $events
     */
    private static function has(array $events, string $eventKey, int $year): bool
    {
        return self::occurrences($events, $eventKey, $year) !== [];
    }

    /**
     * @param list<array<string,mixed>> $events
     */
    private static function dateOf(array $events, string $eventKey, int $year): string
    {
        $found = self::occurrences($events, $eventKey, $year);
        self::assertNotSame([], $found, "No {$eventKey} in {$year}");
        self::assertIsString($found[0]['date']);
        return $found[0]['date'];
    }
}
