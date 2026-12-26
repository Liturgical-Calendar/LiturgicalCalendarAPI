<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Models\Calendar\CalendarMessage;
use LiturgicalCalendar\Api\Enum\MessageKind;
use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\DateTime;
use LiturgicalCalendar\Api\Enum\LitColor;
use LiturgicalCalendar\Api\Enum\LitEventType;
use LiturgicalCalendar\Api\Enum\LitGrade;
use LiturgicalCalendar\Api\LocaleDateFormatter;
use LiturgicalCalendar\Api\Models\Calendar\LiturgicalEvent;
use LiturgicalCalendar\Api\Models\Calendar\LiturgicalEventCollection;
use LiturgicalCalendar\Api\Params\CalendarParams;
use LiturgicalCalendar\Api\Models\RegionalData\NationalData\LitCalItemMoveEventMetadata;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use LiturgicalCalendar\Api\Http\Logs\LoggerFactory;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Tests\Support\ShadowProjectRootTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use LiturgicalCalendar\Tests\Support\MessageTexts;

/**
 * A national `moveEvent` row may cite a decree instead of a Missal (#1256): the messages then name the decree.
 *
 * In a shadow copy of the project root, the first `moveEvent` row of the Canadian calendar (St Raymond of Penyafort,
 * moved to 8 January to make way for St André Bessette) loses its `missal` and gains a decree of the Bishops' Conference.
 */
#[CoversClass(CalendarHandler::class)]
final class CalendarHandlerMoveByDecreeTest extends AbstractHandlerTestCase
{
    use ShadowProjectRootTrait;

    private static string $root = '';

    /** @var array<string, mixed> */
    private array $savedServer = [];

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

        self::$root          = self::createShadowProjectRoot(Router::$apiFilePath, 'litcal-move-by-decree');
        Router::$apiFilePath = self::$root . DIRECTORY_SEPARATOR;

        self::citeADecreeInsteadOfTheMissal('CA', 'StRayPenyafort', ['authority' => 'bishops_conference', 'protocol' => '1/16']);
        self::citeADecreeInsteadOfTheMissal('US', 'StVincentDeacon', ['authority' => 'bishops_conference', 'protocol' => '2/16']);
    }

    /**
     * Replaces the `missal` of a nation's `moveEvent` row with a decree, in the shadow copy.
     *
     * @param array<string,string> $decree
     */
    private static function citeADecreeInsteadOfTheMissal(string $nation, string $eventKey, array $decree): void
    {
        $file     = strtr(JsonData::NATIONAL_CALENDAR_FILE->path(), ['{nation}' => $nation]);
        $calendar = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($calendar) || !is_array($calendar['litcal'] ?? null)) {
            throw new \RuntimeException("No litcal in {$file}");
        }
        $changed = false;
        foreach ($calendar['litcal'] as $i => $row) {
            if (
                is_array($row)
                && is_array($row['metadata'] ?? null)
                && ( $row['metadata']['action'] ?? null ) === 'moveEvent'
                && ( $row['liturgical_event']['event_key'] ?? null ) === $eventKey
            ) {
                unset($calendar['litcal'][$i]['metadata']['missal']);
                $calendar['litcal'][$i]['metadata']['decree'] = $decree;
                $changed                                      = true;
                break;
            }
        }
        if (!$changed) {
            throw new \RuntimeException("No moveEvent row for {$eventKey} in the calendar of {$nation}");
        }
        file_put_contents($file, json_encode($calendar, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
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
        $this->savedServer      = $_SERVER;
        $_SERVER['SERVER_NAME'] = 'localhost';
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->savedServer;
        parent::tearDown();
    }

    /**
     * @param int $year
     * @param string $nation
     * @return list<string>
     */
    private function messagesFor(int $year, string $nation = 'CA'): array
    {
        $handler = new CalendarHandler(['nation', $nation, (string) $year]);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
        $response = $handler->handle($this->requestFor('GET', "/calendar/nation/$nation/$year", ['Accept' => 'application/json', 'Accept-Language' => 'en']));
        self::assertSame(200, $response->getStatusCode());
        $body = $this->decodeJsonBody($response);
        self::assertIsArray($body['messages'] ?? null);

        return MessageTexts::of($body['messages']);
    }

    public function testTheTransferMessageCitesTheDecree(): void
    {
        // 2025: 8 January is a Wednesday with no Memorial, so St Raymond is moved there.
        $messages = $this->messagesFor(2025);
        $moved    = array_values(array_filter(
            $messages,
            static fn (string $m): bool => str_contains($m, 'Raymond') && str_contains($m, 'as per')
        ));
        self::assertNotSame([], $moved);
        foreach ($moved as $message) {
            self::assertStringContainsString('as per a decree of the Bishops\' Conference (Prot. N. 1/16)', $message);
            self::assertStringNotContainsString('Missal', $message);
        }
    }

    /**
     * The suppressed branch of moveLiturgicalEventDate() is guarded by the same test as its only caller, so no calendar
     * request reaches it; it is driven here on a small collection, where 8 January holds a Memorial.
     */
    public function testTheMessageForAnOccupiedNewDateCitesTheDecree(): void
    {
        // 2023: 8 January is a Sunday, so St Raymond cannot be moved there and is removed.
        $messages = array_values(array_filter($this->messagesFor(2023), static fn (string $m): bool => str_contains($m, 'could not take place')));
        self::assertCount(1, $messages);
        self::assertStringContainsString('as per a decree of the Bishops\' Conference (Prot. N. 1/16)', $messages[0]);
    }

    public function testTheMessageForAReinstatedCelebrationCitesTheDecree(): void
    {
        // 2023: 22 January is a Sunday, which suppresses St Vincent; he is brought back on Monday 23 January.
        $messages = array_values(array_filter($this->messagesFor(2023, 'US'), static fn (string $m): bool => str_contains($m, 'Saint Vincent') && str_contains($m, 'has been moved from')));
        self::assertCount(1, $messages);
        self::assertStringContainsString('as per a decree of the Bishops\' Conference (Prot. N. 2/16)', $messages[0]);
    }

    public function testTheSuppressedMessageCitesTheDecree(): void
    {
        $params = ( new \ReflectionClass(CalendarParams::class) )->newInstanceWithoutConstructor();
        ( new \ReflectionProperty(CalendarParams::class, 'Locale') )->setValue($params, 'en');
        ( new \ReflectionProperty(CalendarParams::class, 'Year') )->setValue($params, 2024);

        $cal = new LiturgicalEventCollection($params);
        $cal->addLiturgicalEvent('StMoved', new LiturgicalEvent('Saint Moved', DateTime::fromFormat('7-1-2024'), LitColor::WHITE, LitEventType::FIXED, LitGrade::MEMORIAL_OPT));
        $cal->addLiturgicalEvent('StOccupant', new LiturgicalEvent('Saint Occupant', DateTime::fromFormat('8-1-2024'), LitColor::WHITE, LitEventType::FIXED, LitGrade::MEMORIAL));

        $handler = ( new \ReflectionClass(CalendarHandler::class) )->newInstanceWithoutConstructor();
        ( new \ReflectionProperty(CalendarHandler::class, 'CalendarParams') )->setValue($handler, $params);
        ( new \ReflectionProperty(CalendarHandler::class, 'localeDateFormatter') )->setValue($handler, new LocaleDateFormatter('en'));
        ( new \ReflectionProperty(CalendarHandler::class, 'Cal') )->setValue($handler, $cal);

        $metadata = LitCalItemMoveEventMetadata::fromArray([
            'since_year' => 2016,
            'reason'     => 'make way for a test',
            'decree'     => ['authority' => 'bishops_conference', 'protocol' => '1/16']
        ]);
        ( new \ReflectionMethod(CalendarHandler::class, 'moveLiturgicalEventDate') )
            ->invoke($handler, 'StMoved', DateTime::fromFormat('8-1-2024'), $metadata);

        $messages = ( new \ReflectionProperty(CalendarHandler::class, 'Messages') )->getValue($handler);
        self::assertIsArray($messages);
        self::assertCount(1, $messages);
        self::assertInstanceOf(CalendarMessage::class, $messages[0]);
        self::assertSame(MessageKind::SUPPRESSED, $messages[0]->kind);
        self::assertStringContainsString('would have been transferred', $messages[0]->text);
        self::assertStringContainsString('as per a decree of the Bishops\' Conference (Prot. N. 1/16)', $messages[0]->text);
        self::assertStringNotContainsString('Missal', $messages[0]->text);
    }
}
