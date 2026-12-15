<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Enum\LitLocale;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use LiturgicalCalendar\Api\Http\Logs\LoggerFactory;
use LiturgicalCalendar\Api\Models\Calendar\LiturgicalEventCollection;
use LiturgicalCalendar\Api\Models\Lectionary\ReadingsGeneralRoman;
use LiturgicalCalendar\Api\Models\Lectionary\ReadingsMap;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Tests\Support\ShadowProjectRootTrait;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A decreed event whose readings depend on the Sunday cycle takes the year of its final date, even when a
 * national calendar moves it into another liturgical year.
 *
 * The decree creates the event, and picks its readings, before the national calendar runs. A national
 * `moveEvent` then changes only the date, so without a second pick the event kept the year it was created in.
 * Here Canada moves St Faustina Kowalska from 5 October 2026, in Year A, to 15 December 2026, after the First
 * Sunday of Advent and so in Year B. No calendar does that, so the move is planted in a throwaway copy of the
 * project's data; the readings by cycle are planted in the process-wide lectionary, as in
 * DecreedReadingsByCycleTest.
 */
#[CoversClass(LiturgicalEventCollection::class)]
#[CoversClass(ReadingsGeneralRoman::class)]
final class DecreedReadingsAfterMoveTest extends AbstractHandlerTestCase
{
    use ShadowProjectRootTrait;

    private const string EVENT = 'StFaustinaKowalska';

    private static string $realRoot    = '';
    private static string $fixtureRoot = '';
    private static string $plantedFile = '';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        self::$realRoot = Router::$apiFilePath;
        $realLogs       = self::$realRoot . 'logs';
        if (!is_dir($realLogs)) {
            mkdir($realLogs, 0755, true);
        }
        LoggerFactory::create('audit', $realLogs, 90, false, true, false);

        // The decrees lectionary entry, by cycle, planted in the shared lectionary.
        $source  = strtr(JsonData::LECTIONARY_DECREES_FILE->path(), ['{locale}' => 'en']);
        $decrees = json_decode((string) file_get_contents($source), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($decrees) || !is_array($decrees[self::EVENT] ?? null)) {
            throw new \RuntimeException(self::EVENT . " has no readings in {$source}");
        }
        $readings = $decrees[self::EVENT];
        $byCycle  = [];
        foreach (['a', 'b', 'c'] as $year) {
            $byCycle['year_' . $year] = array_merge($readings, ['gospel' => 'gospel of year ' . strtoupper($year)]);
        }
        $decrees[self::EVENT] = $byCycle;
        $planted              = tempnam(sys_get_temp_dir(), 'litcal-decree-move-');
        if (false === $planted) {
            throw new \RuntimeException('Cannot create a temporary file');
        }
        self::$plantedFile = $planted;
        file_put_contents($planted, json_encode($decrees, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        $lectionary = new ReadingsGeneralRoman('en', 'en_CA');
        new \ReflectionProperty(ReadingsGeneralRoman::class, 'decreeReadings')->setValue($lectionary, ReadingsMap::fromFile($planted, 'en'));
        LiturgicalEventCollection::$lectionary = $lectionary;

        // The move, planted in Canada's calendar in a copy of the project's data.
        self::$fixtureRoot   = self::createShadowProjectRoot(self::$realRoot, 'litcal-decree-move-fixture');
        Router::$apiFilePath = self::$fixtureRoot . DIRECTORY_SEPARATOR;
        $nationFile          = strtr(JsonData::NATIONAL_CALENDAR_FILE->path(), ['{nation}' => 'CA']);
        $nation              = json_decode((string) file_get_contents($nationFile), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($nation) || !is_array($nation['litcal'] ?? null)) {
            throw new \RuntimeException("{$nationFile} has no litcal rows");
        }
        $nation['litcal'][] = [
            'liturgical_event' => ['event_key' => self::EVENT, 'day' => 15, 'month' => 12],
            'metadata'         => ['action' => 'moveEvent', 'since_year' => 2021, 'missal' => 'CA_2016', 'reason' => 'test: move into the next liturgical year'],
        ];
        file_put_contents($nationFile, json_encode($nation, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }

    public static function tearDownAfterClass(): void
    {
        if ('' !== self::$plantedFile && is_file(self::$plantedFile)) {
            unlink(self::$plantedFile);
        }
        self::$plantedFile = '';
        if ('' !== self::$fixtureRoot) {
            self::removeTree(self::$fixtureRoot);
            self::$fixtureRoot = '';
        }
        parent::tearDownAfterClass();
        LiturgicalEventCollection::$lectionary = new ReadingsGeneralRoman(LitLocale::$PRIMARY_LANGUAGE);
    }

    public function testAMovedDecreedEventTakesTheCycleOfItsFinalDate(): void
    {
        $hadServerName          = array_key_exists('SERVER_NAME', $_SERVER);
        $savedServerName        = $_SERVER['SERVER_NAME'] ?? null;
        $_SERVER['SERVER_NAME'] = 'localhost';
        try {
            $handler = new CalendarHandler(['nation', 'CA', '2026']);
            $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
            $response = $handler->handle($this->requestFor('GET', '/calendar/nation/CA/2026?locale=en_CA&year_type=CIVIL', ['Accept' => 'application/json']));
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
        $event = array_find($body['litcal'], static fn ($e): bool => is_array($e) && ( $e['event_key'] ?? null ) === self::EVENT);
        self::assertIsArray($event, self::EVENT . ' is not in the 2026 calendar of Canada');
        self::assertStringStartsWith('2026-12-15', (string) $event['date'], 'the move must have taken effect');
        self::assertIsArray($event['readings'] ?? null);
        self::assertSame('gospel of year B', $event['readings']['gospel'] ?? null, '15 December 2026 falls in Year B');
    }
}
