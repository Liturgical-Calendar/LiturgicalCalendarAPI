<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Enum\LitGrade;
use LiturgicalCalendar\Api\Enum\LitSchema;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use LiturgicalCalendar\Api\Http\Logs\LoggerFactory;
use LiturgicalCalendar\Api\Models\Calendar\LiturgicalEventCollection;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Tests\Support\ShadowProjectRootTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use Swaggest\JsonSchema\Schema;

/**
 * A celebration marked `only_where_applicable` never removes or omits anything: it impedes neither the Feasts nor
 * the memorials of its day, and it is left out of the metadata lists of ranked celebrations.
 *
 * Shown on Canada's calendar in a shadow copy of the project root, where both rows of the Dedication of churches whose
 * date is unknown carry the flag, and the row in force from 2025 is moved onto 18 October, the Feast of St Luke.
 * Until 2024 the Dedication is on 22 October, the memorial of St John Paul II.
 */
#[CoversClass(CalendarHandler::class)]
#[CoversClass(LiturgicalEventCollection::class)]
final class CalendarOnlyWhereApplicableTest extends AbstractHandlerTestCase
{
    use ShadowProjectRootTrait;

    private static string $root = '';

    /** @var array<string, mixed> */
    private static array $savedServer = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        // Pin the 'calendar' logger to the real logs/ folder before repointing the root
        // (see WiderRegionLayerOrderTest::setUpBeforeClass()).
        $realLogs = Router::$apiFilePath . 'logs';
        if (!is_dir($realLogs)) {
            mkdir($realLogs, 0755, true);
        }
        LoggerFactory::create('calendar', $realLogs, 30, false, true, false);

        self::$root          = self::createShadowProjectRoot(Router::$apiFilePath, 'litcal-only-where-applicable');
        Router::$apiFilePath = self::$root . DIRECTORY_SEPARATOR;

        $caFile   = strtr(JsonData::NATIONAL_CALENDAR_FILE->path(), ['{nation}' => 'CA']);
        $calendar = json_decode((string) file_get_contents($caFile), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($calendar) || !is_array($calendar['litcal'] ?? null)) {
            throw new \RuntimeException("No litcal in {$caFile}");
        }
        $flagged = 0;
        foreach ($calendar['litcal'] as $i => $row) {
            if (!is_array($row) || !is_array($row['liturgical_event'] ?? null) || ( $row['liturgical_event']['event_key'] ?? null ) !== 'DedicationUnknown') {
                continue;
            }
            $calendar['litcal'][$i]['liturgical_event']['only_where_applicable'] = true;
            if (( $row['metadata']['since_year'] ?? null ) === 2025) {
                $calendar['litcal'][$i]['liturgical_event']['day']   = 18;
                $calendar['litcal'][$i]['liturgical_event']['month'] = 10;
            }
            ++$flagged;
        }
        if ($flagged !== 2) {
            throw new \RuntimeException("Expected two DedicationUnknown rows in {$caFile}, found {$flagged}");
        }
        file_put_contents($caFile, json_encode($calendar, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$root !== '') {
            self::removeTree(self::$root);
            self::$root = '';
        }
        parent::tearDownAfterClass();
    }

    protected function setUp(): void
    {
        parent::setUp();
        // Router::isLocalhost() bypasses the engine cache.
        self::$savedServer      = $_SERVER;
        $_SERVER['SERVER_NAME'] = 'localhost';
    }

    protected function tearDown(): void
    {
        $_SERVER = self::$savedServer;
        parent::tearDown();
    }

    private function response(int $year, ReturnTypeParam $returnType = ReturnTypeParam::JSON): string
    {
        $handler = new CalendarHandler(['nation', 'CA', (string) $year]);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON, ReturnTypeParam::XML]);
        $request  = $this->requestFor('GET', "/calendar/nation/CA/{$year}", ['Accept' => 'application/json'])
            ->withQueryParams(['return_type' => $returnType->value]);
        $response = $handler->handle($request);
        self::assertSame(200, $response->getStatusCode());
        return (string) $response->getBody();
    }

    /** @return array{metadata:array<string,mixed>,days:array<string,list<string>>,events:array<string,array<string,mixed>>} */
    private function calendar(int $year): array
    {
        $body = json_decode($this->response($year), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        $days = $events = [];
        foreach ($body['litcal'] as $event) {
            $events[$event['event_key']]           = $event;
            $days[substr($event['date'], 0, 10)][] = $event['event_key'];
        }
        return ['metadata' => $body['metadata'], 'days' => $days, 'events' => $events];
    }

    public function testTheFlaggedSolemnityKeepsTheFeastOfItsDay(): void
    {
        $calendar = $this->calendar(2025);

        self::assertContains('DedicationUnknown', $calendar['days']['2025-10-18']);
        self::assertContains('StLukeEvangelist', $calendar['days']['2025-10-18']);
        self::assertSame(LitGrade::FEAST->value, $calendar['events']['StLukeEvangelist']['grade']);
    }

    public function testTheFlaggedSolemnityKeepsTheMemorialOfItsDay(): void
    {
        $calendar = $this->calendar(2024);

        self::assertContains('DedicationUnknown', $calendar['days']['2024-10-22']);
        self::assertContains('StJohnPaulII', $calendar['days']['2024-10-22']);
    }

    public function testTheFlaggedSolemnityCarriesTheFlagAndIsInNoRankedList(): void
    {
        $calendar   = $this->calendar(2025);
        $dedication = $calendar['events']['DedicationUnknown'];

        self::assertSame(LitGrade::SOLEMNITY->value, $dedication['grade']);
        self::assertTrue($dedication['only_where_applicable'] ?? null);
        self::assertArrayNotHasKey('only_where_applicable', $calendar['events']['StLukeEvangelist']);
        self::assertIsArray($calendar['metadata']['solemnities_keys']);
        self::assertNotContains('DedicationUnknown', $calendar['metadata']['solemnities_keys']);
    }

    public function testTheResponseIsValidInJsonAndXml(): void
    {
        $body = json_decode($this->response(2025), false, 512, JSON_THROW_ON_ERROR);
        self::assertInstanceOf(\stdClass::class, $body);
        self::assertIsArray($body->litcal);
        $dedication = array_find($body->litcal, static fn (\stdClass $event): bool => $event->event_key === 'DedicationUnknown');
        self::assertInstanceOf(\stdClass::class, $dedication);
        // event_idx grows with every calendar built in the process, so the event is checked without it
        $dedication->event_idx = 1;
        Schema::import(LitSchema::LITCAL->path() . '#/definitions/LiturgicalEvent')->in($dedication);

        $xml = new \DOMDocument();
        self::assertTrue($xml->loadXML($this->response(2025, ReturnTypeParam::XML)));
        foreach ($xml->getElementsByTagName('EventIdx') as $eventIdx) {
            $eventIdx->textContent = '1';
        }
        self::assertTrue($xml->schemaValidate(JsonData::SCHEMAS_FOLDER->path() . '/LiturgicalCalendar.xsd'));
        self::assertSame('true', $xml->getElementsByTagName('OnlyWhereApplicable')->item(0)?->textContent);
    }
}
