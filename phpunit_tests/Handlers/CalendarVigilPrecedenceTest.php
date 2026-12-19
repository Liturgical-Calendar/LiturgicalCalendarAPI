<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use LiturgicalCalendar\Api\Models\Calendar\LiturgicalEventCollection;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * When the Vigil Mass and Evening Prayer I of one celebration fall on the day of a Solemnity, the day of higher rank
 * in the Table of Liturgical Days keeps its evening (GNLY n. 61). The grades used to be compared as enum cases, which
 * PHP does not order, so no comparison ever held and the vigil always stood (#1195).
 */
#[CoversClass(CalendarHandler::class)]
#[CoversClass(LiturgicalEventCollection::class)]
final class CalendarVigilPrecedenceTest extends AbstractHandlerTestCase
{
    /** @var array<string, mixed> */
    private static array $savedServer = [];

    protected function setUp(): void
    {
        parent::setUp();
        // Router::isLocalhost() bypasses the engine cache
        self::$savedServer      = $_SERVER;
        $_SERVER['SERVER_NAME'] = 'localhost';
    }

    protected function tearDown(): void
    {
        $_SERVER = self::$savedServer;
        parent::tearDown();
    }

    /**
     * @param list<string> $pathParams
     * @return array<string, array<string, mixed>> The events by event_key.
     */
    private function events(array $pathParams): array
    {
        $handler = new CalendarHandler($pathParams);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
        $request  = $this->requestFor('GET', '/calendar/' . implode('/', $pathParams), ['Accept' => 'application/json']);
        $response = $handler->handle($request);
        self::assertSame(200, $response->getStatusCode());

        $body = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertIsArray($body['litcal']);
        $events = [];
        foreach ($body['litcal'] as $event) {
            self::assertIsArray($event);
            self::assertIsString($event['event_key']);
            $events[$event['event_key']] = $event;
        }
        return $events;
    }

    public function testASaturdaySolemnityKeepsItsEveningBeforeASundayInOrdinaryTime(): void
    {
        // 29 June 2024 is a Saturday
        $events = $this->events(['2024']);

        self::assertArrayNotHasKey('OrdSunday13_vigil', $events);
        self::assertFalse($events['OrdSunday13']['has_vigil_mass'] ?? null);
        self::assertTrue($events['StsPeterPaulAp']['has_vesper_ii'] ?? null);
    }

    public function testASundayOfLentKeepsItsEveningBeforeASolemnity(): void
    {
        // 19 March 2023 is the Fourth Sunday of Lent: Saint Joseph moves to Monday 20 March
        $events = $this->events(['2023']);

        self::assertSame('2023-03-20', substr((string) ( $events['StJoseph']['date'] ?? '' ), 0, 10));
        self::assertArrayNotHasKey('StJoseph_vigil', $events);
        self::assertFalse($events['StJoseph']['has_vesper_i'] ?? null);
        self::assertTrue($events['Lent4']['has_vesper_ii'] ?? null);
    }

    public function testASundayOfAdventKeepsItsEveningBeforeTheImmaculateConception(): void
    {
        // The liturgical year 2025 begins in Advent 2024: 8 December 2024 is the Second Sunday of Advent,
        // and the Immaculate Conception moves to Monday 9 December
        $events = $this->events(['2025']);

        self::assertSame('2024-12-09', substr((string) ( $events['ImmaculateConception']['date'] ?? '' ), 0, 10));
        self::assertArrayNotHasKey('ImmaculateConception_vigil', $events);
        self::assertTrue($events['Advent2']['has_vesper_ii'] ?? null);
    }

    public function testAllSoulsOnASaturdayGivesItsEveningToTheSunday(): void
    {
        // 2 November 2024 is a Saturday
        $events = $this->events(['2024']);

        self::assertArrayHasKey('OrdSunday31_vigil', $events);
        self::assertSame('2024-11-02', substr((string) ( $events['OrdSunday31_vigil']['date'] ?? '' ), 0, 10));
        self::assertTrue($events['OrdSunday31']['has_vesper_i'] ?? null);
        self::assertFalse($events['AllSouls']['has_vesper_ii'] ?? null);
    }

    public function testACelebrationKeptOnlyWhereItAppliesTakesNoEveningAway(): void
    {
        // In the Netherlands the anniversary of the dedication of churches whose date is unknown is on 25 October,
        // a Saturday in 2025, the eve of the Thirtieth Sunday in Ordinary Time
        $events = $this->events(['nation', 'NL', '2025']);

        self::assertTrue($events['VerjaardagWijdingKerken']['only_where_applicable'] ?? null);
        self::assertArrayHasKey('OrdSunday30_vigil', $events);
        self::assertTrue($events['OrdSunday30']['has_vigil_mass'] ?? null);
    }
}
