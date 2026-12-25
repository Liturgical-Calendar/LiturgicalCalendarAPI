<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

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

        $file     = strtr(JsonData::NATIONAL_CALENDAR_FILE->path(), ['{nation}' => 'CA']);
        $calendar = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($calendar) || !is_array($calendar['litcal'] ?? null)) {
            throw new \RuntimeException("No litcal in {$file}");
        }
        $changed = false;
        foreach ($calendar['litcal'] as $i => $row) {
            if (is_array($row) && is_array($row['metadata'] ?? null) && ( $row['metadata']['action'] ?? null ) === 'moveEvent') {
                if (( $row['liturgical_event']['event_key'] ?? null ) !== 'StRayPenyafort') {
                    throw new \RuntimeException('The first moveEvent row of the Canadian calendar is no longer StRayPenyafort');
                }
                unset($calendar['litcal'][$i]['metadata']['missal']);
                $calendar['litcal'][$i]['metadata']['decree'] = ['authority' => 'bishops_conference', 'protocol' => '1/16'];
                $changed                                      = true;
                break;
            }
        }
        if (!$changed) {
            throw new \RuntimeException('No moveEvent row in the Canadian calendar');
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
     * @return list<string>
     */
    private function messagesFor(int $year): array
    {
        $handler = new CalendarHandler(['nation', 'CA', (string) $year]);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
        $response = $handler->handle($this->requestFor('GET', "/calendar/nation/CA/$year", ['Accept' => 'application/json', 'Accept-Language' => 'en']));
        self::assertSame(200, $response->getStatusCode());
        $body = $this->decodeJsonBody($response);
        self::assertIsArray($body['messages'] ?? null);

        return array_values(array_filter($body['messages'], 'is_string'));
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
        self::assertIsString($messages[0]);
        self::assertStringContainsString('would have been transferred', $messages[0]);
        self::assertStringContainsString('as per a decree of the Bishops\' Conference (Prot. N. 1/16)', $messages[0]);
        self::assertStringNotContainsString('Missal', $messages[0]);
    }
}
