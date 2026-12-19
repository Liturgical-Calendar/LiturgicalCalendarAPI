<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\LitGrade;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;

/**
 * Pins the rule that a Feast or a Solemnity created by a national calendar impedes the memorials of the same day
 * (Universal Norms on the Liturgical Year, no. 60), as Feasts of the General Roman Calendar already do.
 *
 * Memorials of the General Roman Calendar are created before a national calendar is applied, so a national celebration
 * on their day used to leave them in place: the Martyrs of Gorcum (NL, 9 July) sat beside St Augustine Zhao Rong
 * and companions.
 *
 * A celebration kept only where it applies is the exception: the Dedication of churches whose date is unknown
 * (CA, 22 October until 2024) is observed only in the churches it concerns, so St John Paul II keeps his day.
 */
final class CalendarNationalFeastImpedesMemorialsTest extends AbstractHandlerTestCase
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
    private function litcalForNation(string $nation, int $year): array
    {
        $handler = new CalendarHandler(['nation', $nation, (string) $year]);
        $handler->setAllowedReturnTypes([
            ReturnTypeParam::JSON,
            ReturnTypeParam::YAML,
            ReturnTypeParam::XML,
            ReturnTypeParam::ICS,
        ]);
        $response = $handler->handle(
            $this->requestFor('GET', "/calendar/nation/{$nation}/{$year}", ['Accept' => 'application/json'])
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
     * @return list<string>
     */
    private static function eventKeysOn(array $litcal, string $date): array
    {
        $keys = [];
        foreach ($litcal as $event) {
            if (is_string($event['date'] ?? null) && str_starts_with($event['date'], $date) && is_string($event['event_key'] ?? null)) {
                $keys[] = $event['event_key'];
            }
        }
        return $keys;
    }

    /**
     * @param array<int,array<string,mixed>> $litcal
     * @return array<string,mixed>
     */
    private static function eventWithKey(array $litcal, string $eventKey): array
    {
        foreach ($litcal as $event) {
            if (( $event['event_key'] ?? null ) === $eventKey) {
                return $event;
            }
        }
        self::fail("No liturgical event with event_key '{$eventKey}' in the calendar.");
    }

    public function testMartyrsOfGorcumImpedeStAugustineZhaoRong(): void
    {
        $litcal = $this->litcalForNation('NL', 2026);

        self::assertSame(LitGrade::FEAST->value, self::eventWithKey($litcal, 'MartelarenGorcum')['grade']);
        self::assertContains('MartelarenGorcum', self::eventKeysOn($litcal, '2026-07-09'));
        self::assertNotContains('StAugustineZhaoRong', self::eventKeysOn($litcal, '2026-07-09'));
    }

    public function testDedicationOfChurchesWhoseDateIsUnknownLeavesStJohnPaulII(): void
    {
        $litcal     = $this->litcalForNation('CA', 2024);
        $dedication = self::eventWithKey($litcal, 'DedicationUnknown');

        self::assertSame(LitGrade::SOLEMNITY->value, $dedication['grade']);
        self::assertTrue($dedication['only_where_applicable'] ?? null);
        self::assertContains('DedicationUnknown', self::eventKeysOn($litcal, '2024-10-22'));
        self::assertContains('StJohnPaulII', self::eventKeysOn($litcal, '2024-10-22'));
    }

    public function testMemorialKeepsItsDayInTheNationalCalendarWithoutTheFeast(): void
    {
        // The General Roman Calendar has no Feast on 9 July, so St Augustine Zhao Rong stays there in the US
        $event = self::eventWithKey($this->litcalForNation('US', 2026), 'StAugustineZhaoRong');

        self::assertIsString($event['date'] ?? null);
        self::assertStringStartsWith('2026-07-09', $event['date']);
    }
}
