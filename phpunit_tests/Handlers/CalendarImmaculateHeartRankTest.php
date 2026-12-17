<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\LitGrade;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;

/**
 * Pins the rank of the Immaculate Heart of the Blessed Virgin Mary in the General Roman Calendar.
 *
 *  1. It was an optional memorial in the 1970 calendar, and became obligatory only with the decree
 *     of 1 January 1996 (Prot. 2376/95/L, Notitiae 32 [1996] 654-656), "loco memoriae ad libitum".
 *  2. The rule of the 1998 notification (Prot. 2671/98/L), that the Immaculate Heart and another
 *     obligatory memorial falling on the same day both become optional, applies only once the
 *     Immaculate Heart is obligatory. Before 1996 the other obligatory memorial keeps its rank.
 */
final class CalendarImmaculateHeartRankTest extends AbstractHandlerTestCase
{
    /** @var array<string,mixed> */
    private array $savedServer = [];

    protected function setUp(): void
    {
        parent::setUp();
        // Router::isLocalhost() bypasses the engine cache, which hashes source data but not PHP (see CLAUDE.md),
        // so these assertions always see a freshly computed calendar.
        $this->savedServer      = $_SERVER;
        $_SERVER['SERVER_NAME'] = 'localhost';
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->savedServer;
        parent::tearDown();
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function litcalForYear(int $year): array
    {
        $handler = new CalendarHandler([(string) $year]);
        $handler->setAllowedReturnTypes([
            ReturnTypeParam::JSON,
            ReturnTypeParam::YAML,
            ReturnTypeParam::XML,
            ReturnTypeParam::ICS,
        ]);
        $response = $handler->handle(
            $this->requestFor('GET', "/calendar/{$year}", ['Accept' => 'application/json', 'Accept-Language' => 'en'])
        );
        self::assertSame(200, $response->getStatusCode());

        $decoded = $this->decodeJsonBody($response);
        self::assertArrayHasKey('litcal', $decoded);
        self::assertIsArray($decoded['litcal']);

        /** @var array<int,array<string,mixed>> $litcal */
        $litcal = $decoded['litcal'];
        return $litcal;
    }

    /**
     * @param array<int,array<string,mixed>> $litcal
     * @return array<string,mixed>|null
     */
    private static function findEvent(array $litcal, string $eventKey): ?array
    {
        foreach ($litcal as $event) {
            if (( $event['event_key'] ?? null ) === $eventKey) {
                return $event;
            }
        }
        return null;
    }

    /**
     * @param array<int,array<string,mixed>> $litcal
     * @return array<string,mixed>
     */
    private static function eventWithKey(array $litcal, string $eventKey): array
    {
        $event = self::findEvent($litcal, $eventKey);
        if ($event === null) {
            self::fail("No liturgical event with event_key '{$eventKey}' in the calendar.");
        }
        return $event;
    }

    /**
     * @param non-empty-string $expectedDate
     * @param array<string,mixed> $event
     */
    private static function assertDateIs(string $expectedDate, array $event): void
    {
        self::assertIsString($event['date'] ?? null);
        self::assertStringStartsWith($expectedDate, $event['date']);
    }

    public function testImmaculateHeartIsAnOptionalMemorialBefore1996(): void
    {
        $event = self::eventWithKey($this->litcalForYear(1990), 'ImmaculateHeart');

        self::assertDateIs('1990-06-23', $event);
        self::assertSame(LitGrade::MEMORIAL_OPT->value, $event['grade']);
    }

    public function testImmaculateHeartIsAnObligatoryMemorialFrom1996(): void
    {
        $event = self::eventWithKey($this->litcalForYear(1996), 'ImmaculateHeart');

        self::assertDateIs('1996-06-15', $event);
        self::assertSame(LitGrade::MEMORIAL->value, $event['grade']);
    }

    public function testObligatoryMemorialKeepsItsRankOverTheImmaculateHeartBefore1996(): void
    {
        // In 1989 the Immaculate Heart fell on 3 June, the memorial of St Charles Lwanga and companions
        $litcal = $this->litcalForYear(1989);
        $event  = self::eventWithKey($litcal, 'StsCharlesLwanga');

        self::assertDateIs('1989-06-03', $event);
        self::assertSame(LitGrade::MEMORIAL->value, $event['grade']);
        self::assertNull(self::findEvent($litcal, 'ImmaculateHeart'));
    }

    public function testCoincidingObligatoryMemorialsBecomeOptionalFrom1996(): void
    {
        // In 2025 the Immaculate Heart falls on 28 June, the memorial of St Irenaeus
        $litcal = $this->litcalForYear(2025);

        $immaculateHeart = self::eventWithKey($litcal, 'ImmaculateHeart');
        self::assertDateIs('2025-06-28', $immaculateHeart);
        self::assertSame(LitGrade::MEMORIAL_OPT->value, $immaculateHeart['grade']);

        $irenaeus = self::eventWithKey($litcal, 'StIrenaeus');
        self::assertDateIs('2025-06-28', $irenaeus);
        self::assertSame(LitGrade::MEMORIAL_OPT->value, $irenaeus['grade']);
    }
}
