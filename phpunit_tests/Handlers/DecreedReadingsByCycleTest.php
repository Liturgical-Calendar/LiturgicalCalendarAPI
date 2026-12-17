<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Enum\LitLocale;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use LiturgicalCalendar\Api\Models\Calendar\LiturgicalEventCollection;
use LiturgicalCalendar\Api\Models\Lectionary\ReadingsGeneralRoman;
use LiturgicalCalendar\Api\Models\Lectionary\ReadingsMap;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * An event created by a decree has its readings in the decrees lectionary, which `Lectionary.json` validates with
 * `SourceReadings` like every other lectionary file, so an entry there may depend on the year of the Sunday cycle
 * (`year_a`, `year_b`, `year_c`). The calendar resolves it with the cycle of the event's date, as it does for the
 * temporale and the sanctorale; without the cycle the lookup throws and the whole calendar fails.
 *
 * No decree entry depends on the cycle today, so this class plants two in a copy of the English decrees
 * lectionary and injects that copy into the process-wide lectionary: `StFaustinaKowalska`, an optional memorial
 * on a fixed date (5 October), and `MaryMotherChurch`, a memorial on a mobile date (the Monday after Pentecost).
 * The project tree is never written.
 */
#[CoversClass(CalendarHandler::class)]
#[CoversClass(LiturgicalEventCollection::class)]
#[CoversClass(ReadingsGeneralRoman::class)]
final class DecreedReadingsByCycleTest extends AbstractHandlerTestCase
{
    private static string $plantedFile = '';

    /** @var array<string, array<string, array<mixed>>> */
    private static array $calendars = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        $source = strtr(JsonData::LECTIONARY_DECREES_FILE->path(), ['{locale}' => 'en']);
        $json   = file_get_contents($source);
        if (false === $json) {
            throw new \RuntimeException("Cannot read {$source}");
        }
        $decrees = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($decrees)) {
            throw new \RuntimeException("{$source} is not a JSON object");
        }
        foreach (['StFaustinaKowalska', 'MaryMotherChurch'] as $eventKey) {
            $readings = $decrees[$eventKey] ?? null;
            if (!is_array($readings)) {
                throw new \RuntimeException("{$eventKey} has no readings in {$source}");
            }
            $byCycle = [];
            foreach (['a', 'b', 'c'] as $year) {
                $byCycle['year_' . $year] = array_merge($readings, ['gospel' => "{$eventKey} gospel of year " . strtoupper($year)]);
            }
            $decrees[$eventKey] = $byCycle;
        }

        $planted = tempnam(sys_get_temp_dir(), 'litcal-decree-readings-');
        if (false === $planted) {
            throw new \RuntimeException('Cannot create a temporary file');
        }
        self::$plantedFile = $planted;
        file_put_contents($planted, json_encode($decrees, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        $lectionary = new ReadingsGeneralRoman('en');
        new \ReflectionProperty(ReadingsGeneralRoman::class, 'decreeReadings')->setValue($lectionary, ReadingsMap::fromFile($planted, 'en'));
        LiturgicalEventCollection::$lectionary = $lectionary;
    }

    public static function tearDownAfterClass(): void
    {
        if ('' !== self::$plantedFile && is_file(self::$plantedFile)) {
            unlink(self::$plantedFile);
        }
        self::$plantedFile = '';
        parent::tearDownAfterClass();
        LiturgicalEventCollection::$lectionary = new ReadingsGeneralRoman(LitLocale::$PRIMARY_LANGUAGE);
    }

    /**
     * Civil 2026 is Year A until Advent, 2027 Year B, 2028 Year C; both events fall before Advent.
     *
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function cycleProvider(): array
    {
        return [
            'StFaustinaKowalska, Year A' => ['2026', 'StFaustinaKowalska', 'A'],
            'StFaustinaKowalska, Year B' => ['2027', 'StFaustinaKowalska', 'B'],
            'StFaustinaKowalska, Year C' => ['2028', 'StFaustinaKowalska', 'C'],
            'MaryMotherChurch, Year A'   => ['2026', 'MaryMotherChurch', 'A'],
            'MaryMotherChurch, Year B'   => ['2027', 'MaryMotherChurch', 'B'],
            'MaryMotherChurch, Year C'   => ['2028', 'MaryMotherChurch', 'C'],
        ];
    }

    #[DataProvider('cycleProvider')]
    public function testADecreedEventIsServedTheReadingsOfItsSundayCycle(string $year, string $eventKey, string $cycle): void
    {
        $events = $this->calendar($year);

        self::assertArrayHasKey($eventKey, $events, "{$eventKey} is not in the {$year} calendar");
        $readings = $events[$eventKey]['readings'] ?? null;
        self::assertIsArray($readings, "{$eventKey} has no readings in {$year}");
        self::assertSame("{$eventKey} gospel of year {$cycle}", $readings['gospel'] ?? null, "{$eventKey} gospel in {$year}");
        self::assertArrayNotHasKey('year_a', $readings, 'the cycle wrapper must be resolved, never passed through');
    }

    /**
     * @return array<string, array<mixed>>
     */
    private function calendar(string $year): array
    {
        if (isset(self::$calendars[$year])) {
            return self::$calendars[$year];
        }

        // Router::isLocalhost() bypasses the engine cache, so the calendar is calculated by the code under test.
        $hadServerName          = array_key_exists('SERVER_NAME', $_SERVER);
        $savedServerName        = $_SERVER['SERVER_NAME'] ?? null;
        $_SERVER['SERVER_NAME'] = 'localhost';
        try {
            $handler = new CalendarHandler([$year]);
            $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
            $response = $handler->handle($this->requestFor('GET', "/calendar/{$year}?locale=en&year_type=CIVIL", ['Accept' => 'application/json']));
        } finally {
            if ($hadServerName) {
                $_SERVER['SERVER_NAME'] = $savedServerName;
            } else {
                unset($_SERVER['SERVER_NAME']);
            }
        }
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame('Calculation', $response->getHeaderLine('X-LitCal-Generated'), 'the calendar must be calculated, not served from a cache');

        $body = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertIsArray($body['litcal'] ?? null);
        $events = [];
        foreach ($body['litcal'] as $event) {
            self::assertIsArray($event);
            self::assertIsString($event['event_key']);
            $events[$event['event_key']] = $event;
        }

        return self::$calendars[$year] = $events;
    }
}
