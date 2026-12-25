<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The decree of 2 April 2011 on the cult of Blessed John Paul II (Prot. N. 119/11/L) inscribes him in the proper
 * calendar of the diocese of Rome, every year on 22 October, as a memorial: so Rome keeps him from 2011, as a Blessed
 * until his canonization in 2014 and as a Saint after it, not only from 2014.
 */
#[CoversClass(CalendarHandler::class)]
final class CalendarHandlerRomeJohnPaulIITest extends AbstractHandlerTestCase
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

    /** @return array<string, array{int, string}> */
    public static function years(): array
    {
        return [
            '2011, the year of the decree'   => [2011, 'romamo_it_BeatoGiovanniPaoloII'],
            '2013, the last year as Blessed' => [2013, 'romamo_it_BeatoGiovanniPaoloII'],
            '2014, the canonization'         => [2014, 'StJohnPaulII'],
            '2021, a later year'             => [2021, 'StJohnPaulII'],
        ];
    }

    #[DataProvider('years')]
    public function testRomeKeepsJohnPaulIIAsAMemorialOn22October(int $year, string $eventKey): void
    {
        $handler = new CalendarHandler(['diocese', 'romamo_it', (string) $year]);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
        $response = $handler->handle($this->requestFor('GET', "/calendar/diocese/romamo_it/$year", ['Accept' => 'application/json', 'Accept-Language' => 'it']));
        self::assertSame(200, $response->getStatusCode());
        $body = $this->decodeJsonBody($response);
        self::assertIsArray($body['litcal'] ?? null);

        $events = array_values(array_filter(
            $body['litcal'],
            static fn (mixed $e): bool => is_array($e) && in_array($e['event_key'] ?? null, ['StJohnPaulII', 'romamo_it_BeatoGiovanniPaoloII'], true)
        ));
        self::assertCount(1, $events, "Rome should keep John Paul II in $year");
        self::assertIsArray($events[0]);
        self::assertSame($eventKey, $events[0]['event_key'], $eventKey === 'StJohnPaulII' ? 'as a Saint' : 'as a Blessed');
        self::assertSame(3, $events[0]['grade'], 'as a memorial');
        self::assertIsString($events[0]['date']);
        self::assertStringStartsWith("$year-10-22", $events[0]['date']);
    }
}
