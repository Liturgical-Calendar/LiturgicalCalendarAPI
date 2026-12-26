<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The decree of 25 March 1999 (Prot. 803/99/L) inscribes Our Lady of Guadalupe on 12 December as a feast in the
 * calendar of every nation of America, from 1999: so a nation of the Americas keeps the feast from 1999, also in
 * the years before the 2008 Missal brings the celebration into the General Roman Calendar.
 * The years avoid 12 December on a Sunday of Advent, which takes the day.
 */
#[CoversClass(CalendarHandler::class)]
final class CalendarHandlerAmericasGuadalupeTest extends AbstractHandlerTestCase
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
        parent::tearDown();
    }

    /** @return array<string, array{string, int}> */
    public static function nationsAndYears(): array
    {
        return [
            'Canada 2000, after the decree'       => ['CA', 2000],
            'United States 2005'                  => ['US', 2005],
            'Canada 2007, before the 2008 Missal' => ['CA', 2007],
            'United States 2008, the Missal'      => ['US', 2008],
            'Canada 2022'                         => ['CA', 2022],
        ];
    }

    #[DataProvider('nationsAndYears')]
    public function testTheNationKeepsOurLadyOfGuadalupeAsAFeastOn12December(string $nation, int $year): void
    {
        $handler = new CalendarHandler(['nation', $nation, (string) $year]);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
        $response = $handler->handle($this->requestFor('GET', "/calendar/nation/$nation/$year?year_type=CIVIL", ['Accept' => 'application/json', 'Accept-Language' => 'en'])->withQueryParams(['year_type' => 'CIVIL']));
        self::assertSame(200, $response->getStatusCode());
        $body = $this->decodeJsonBody($response);
        self::assertIsArray($body['litcal'] ?? null);

        $events = array_values(array_filter(
            $body['litcal'],
            static fn (mixed $e): bool => is_array($e) && ( $e['event_key'] ?? null ) === 'OurLadyOfGuadalupe'
        ));
        self::assertCount(1, $events, "$nation should keep Our Lady of Guadalupe in $year");
        self::assertIsArray($events[0]);
        self::assertSame(4, $events[0]['grade'], 'as a feast');
        self::assertIsString($events[0]['date']);
        self::assertStringStartsWith("$year-12-12", $events[0]['date']);
    }
}
