<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\LitGrade;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;

/**
 * Pins two celebrations that national calendars keep as Solemnities and that our data recorded as Feasts (#1155).
 *
 * - Croatia: the `makePatron` row of St Joseph sets the grade as well as the name, so a lower grade there
 *   lowered the Solemnity of the General Roman Calendar.
 * - Canada: the Dedication of Consecrated Churches whose date of consecration is unknown is a Solemnity in the
 *   Liturgical Calendar Proper to the Dioceses of Canada (27 January 2016, Prot. N. 32/16).
 */
final class CalendarNationalSolemnityGradesTest extends AbstractHandlerTestCase
{
    /** @var array<string,mixed> */
    private array $savedServer = [];

    protected function setUp(): void
    {
        parent::setUp();
        // Router::isLocalhost() bypasses the engine cache, so these assertions always see a freshly computed calendar.
        $this->savedServer      = $_SERVER;
        $_SERVER['SERVER_NAME'] = 'localhost';
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->savedServer;
        parent::tearDown();
    }

    /**
     * @return array<string,array<string,mixed>> The liturgical events of the calendar, by event_key.
     */
    private function eventsForNation(string $nation, int $year): array
    {
        $handler = new CalendarHandler(['nation', $nation, (string) $year]);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
        $response = $handler->handle(
            $this->requestFor('GET', "/calendar/nation/{$nation}/{$year}", ['Accept' => 'application/json'])
        );
        self::assertSame(200, $response->getStatusCode());

        $decoded = $this->decodeJsonBody($response);
        self::assertIsArray($decoded['litcal'] ?? null);

        /** @var array<string,array<string,mixed>> $events */
        $events = array_column($decoded['litcal'], null, 'event_key');
        return $events;
    }

    public function testStJosephIsASolemnityInCroatia(): void
    {
        $events = $this->eventsForNation('HR', 2026);

        self::assertSame(LitGrade::SOLEMNITY->value, $events['StJoseph']['grade']);
        self::assertSame('2026-03-19T00:00:00+00:00', $events['StJoseph']['date']);
        self::assertArrayHasKey('StJoseph_vigil', $events);
    }

    public function testDedicationOfChurchesWhoseDateIsUnknownIsASolemnityInCanada(): void
    {
        $events = $this->eventsForNation('CA', 2026);

        self::assertSame(LitGrade::SOLEMNITY->value, $events['DedicationUnknown']['grade']);
        self::assertSame('2026-10-22T00:00:00+00:00', $events['DedicationUnknown']['date']);
        self::assertArrayHasKey('DedicationUnknown_vigil', $events);
    }
}
