<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Enum\LitLocale;
use LiturgicalCalendar\Api\Enum\LitSchema;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Handlers\LectionaryHandler;
use LiturgicalCalendar\Api\Handlers\TemporaleHandler;
use LiturgicalCalendar\Api\Http\Enum\RequestMethod;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use LiturgicalCalendar\Api\Http\Logs\LoggerFactory;
use LiturgicalCalendar\Api\Models\Calendar\LiturgicalEventCollection;
use LiturgicalCalendar\Api\Models\Lectionary\LectionaryOverrides;
use LiturgicalCalendar\Api\Models\Lectionary\ReadingsGeneralRoman;
use LiturgicalCalendar\Api\Models\Lectionary\ReadingsMap;
use LiturgicalCalendar\Api\Models\ValidationsPath\CheckableInventory;
use LiturgicalCalendar\Api\Params\CalendarParams;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Api\Utilities;
use LiturgicalCalendar\Tests\Support\ShadowProjectRootTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Swaggest\JsonSchema\Schema;

/**
 * Sparse per-locale lectionary files (#1126), seen from the calendar, `/lectionary` and the inventory.
 * Runs against a shadow copy of `jsondata/` that carries an `it_IT` override for a Sunday, a weekday and a saint.
 */
#[CoversClass(LectionaryOverrides::class)]
#[CoversClass(ReadingsGeneralRoman::class)]
#[CoversClass(ReadingsMap::class)]
#[CoversClass(CalendarParams::class)]
#[CoversClass(LiturgicalEventCollection::class)]
#[CoversClass(LectionaryHandler::class)]
#[CoversClass(TemporaleHandler::class)]
#[CoversClass(CheckableInventory::class)]
final class LectionaryOverridesIntegrationTest extends AbstractHandlerTestCase
{
    use ShadowProjectRootTrait;

    /** event_key => [section, field, the override] */
    private const array OVERRIDES = [
        'Lent2'                => ['dominicale_et_festivum_A', 'gospel', 'SUNDAY OVERRIDE'],
        'AdventWeekday1Friday' => ['feriale_tempus_adventus', 'gospel', 'WEEKDAY OVERRIDE'],
        'StLawrenceDeacon'     => ['sanctorum', 'gospel', 'SAINT OVERRIDE'],
    ];

    private static string $realRoot   = '';
    private static string $shadowRoot = '';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$realRoot = Router::$apiFilePath;
        $realLogs       = self::$realRoot . 'logs';
        if (!is_dir($realLogs)) {
            mkdir($realLogs, 0755, true);
        }
        // Pin the logs folder and channels before the root moves: LoggerFactory memoises both.
        LoggerFactory::create('audit', $realLogs, 90, false, true, false);
        LoggerFactory::create('temporale_debug', $realLogs, 90, false, false, false);
        self::$shadowRoot    = self::createShadowProjectRoot(self::$realRoot, 'litcal-lectionary-overrides');
        Router::$apiFilePath = self::$shadowRoot . DIRECTORY_SEPARATOR;

        // Only the overrides planted here, not those the repository ships.
        foreach (glob(JsonData::LECTIONARY_FOLDER->path() . '/*/overrides') ?: [] as $shipped) {
            self::removeTree($shipped);
        }
        foreach (self::OVERRIDES as $eventKey => [$section, $field, $value]) {
            $folder = JsonData::LECTIONARY_FOLDER->path() . "/{$section}/overrides";
            mkdir($folder, 0755, true);
            file_put_contents($folder . '/it_IT.json', json_encode([$eventKey => [$field => $value]], JSON_THROW_ON_ERROR));
        }
        CheckableInventory::reset();
        // An earlier class may have left the `it_IT` readings of the real tree; a calendar reloads them only
        // when the locale changes.
        LiturgicalEventCollection::$lectionary = new ReadingsGeneralRoman('en');
    }

    public static function tearDownAfterClass(): void
    {
        Router::$apiFilePath                   = self::$realRoot;
        LiturgicalEventCollection::$lectionary = new ReadingsGeneralRoman(LitLocale::$PRIMARY_LANGUAGE);
        CheckableInventory::reset();
        self::removeTree(self::$shadowRoot);
        parent::tearDownAfterClass();
    }

    /** @return array<string, array{0: list<string>, 1: string, 2: bool}> */
    public static function calendarProvider(): array
    {
        return [
            'General Roman Calendar in it_IT' => [['2026'], 'it_IT', false],
            'General Roman Calendar in it'    => [['2026'], 'it', false],
            'Italy'                           => [['nation', 'IT', '2026'], 'it_IT', true],
            'Italy, asked for in bare it'     => [['nation', 'IT', '2026'], 'it', true],
            'Rome'                            => [['diocese', 'romamo_it', '2026'], 'it_IT', true],
        ];
    }

    /** @param list<string> $path */
    #[DataProvider('calendarProvider')]
    public function testOnlyTheCalendarOfAConferenceUsesOverrides(array $path, string $locale, bool $overridden): void
    {
        $events = $this->calendar($path, $locale);

        foreach (self::OVERRIDES as $eventKey => [$section, $field, $value]) {
            $raw = file_get_contents(JsonData::LECTIONARY_FOLDER->path() . "/{$section}/it.json");
            self::assertIsString($raw);
            $base = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            self::assertIsArray($base);
            self::assertIsArray($base[$eventKey]);

            $expected = $overridden ? array_merge($base[$eventKey], [$field => $value]) : $base[$eventKey];
            self::assertArrayHasKey($eventKey, $events);
            self::assertSame($expected, $events[$eventKey], $eventKey);
        }
    }

    public function testTheLectionaryRouteReportsTheOverridesAsTheirOwnTier(): void
    {
        $response = ( new LectionaryHandler(['sanctorale', 'StLawrenceDeacon']) )
            ->handle($this->requestFor('GET', '/lectionary/sanctorale/StLawrenceDeacon'));
        $body     = $this->decodeJsonBody($response);
        self::assertIsArray($body['readings']);
        self::assertSame(['rite', 'override'], array_column($body['readings'], 'tier'));
        self::assertSame(['it_IT' => ['gospel' => 'SAINT OVERRIDE']], $body['readings'][1]['entries']);

        $schema = Schema::import(LitSchema::LECTIONARY_PATH->path());
        $schema->in(json_decode((string) $response->getBody()));

        // A partial entry is admitted in the override tier only.
        $misfiled = json_decode((string) $response->getBody());
        self::assertInstanceOf(\stdClass::class, $misfiled);
        self::assertIsArray($misfiled->readings);
        self::assertInstanceOf(\stdClass::class, $misfiled->readings[1]);
        $misfiled->readings[1]->tier = 'rite';
        $this->expectException(\Swaggest\JsonSchema\Exception::class);
        $schema->in($misfiled);
    }

    public function testABlankOverrideIsNotReportedAsAnUnwrittenEntry(): void
    {
        $file  = JsonData::LECTIONARY_SAINTS_FOLDER->path() . '/overrides/it_IT.json';
        $saved = (string) file_get_contents($file);
        file_put_contents($file, '{"StLawrenceDeacon":{"gospel_acclamation":""}}');
        Utilities::invalidateJsonFileCache($file);
        try {
            $body = $this->decodeJsonBody(
                ( new LectionaryHandler(['sanctorale', 'StLawrenceDeacon']) )
                    ->handle($this->requestFor('GET', '/lectionary/sanctorale/StLawrenceDeacon'))
            );
        } finally {
            file_put_contents($file, $saved);
            Utilities::invalidateJsonFileCache($file);
        }
        self::assertIsArray($body['readings']);
        self::assertIsArray($body['readings'][1]);
        self::assertSame(['it_IT' => ['gospel_acclamation' => '']], $body['readings'][1]['entries']);
        self::assertSame([], $body['readings'][1]['locales_with_empty_entry']);
    }

    public function testTheInventoryAdvertisesTheOverridesWithNoLocaleExpectation(): void
    {
        $item = CheckableInventory::byId('lectionary:roman:sanctorum:overrides');
        self::assertNotNull($item);
        self::assertSame(LitSchema::LECTIONARY_OVERRIDES, $item->schema);
        self::assertNull($item->expectedLocales);
        self::assertNull(CheckableInventory::byId('lectionary:roman:feriale_per_annum_I:overrides'), 'an absent folder is not advertised');
    }

    public function testDeletingATemporaleEventRemovesItsOverridesToo(): void
    {
        $folder = JsonData::LECTIONARY_WEEKDAYS_ORDINARY_II_FOLDER->path() . '/overrides';
        mkdir($folder);
        file_put_contents($folder . '/it_IT.json', '{"OrdWeekday5Monday":{"gospel":"x"}}');

        $handler = new TemporaleHandler(['OrdWeekday5Monday']);
        $handler->setAllowedRequestMethods([RequestMethod::DELETE]);
        $response = $handler->handle($this->requestFor('DELETE', '/temporale/OrdWeekday5Monday', ['Accept' => 'application/json']));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('{}', trim((string) file_get_contents($folder . '/it_IT.json')));
        $base = (string) file_get_contents(strtr(JsonData::LECTIONARY_WEEKDAYS_ORDINARY_II_FILE->path(), ['{locale}' => 'it']));
        self::assertStringNotContainsString('"OrdWeekday5Monday"', $base);
    }

    /**
     * @param list<string> $path
     * @return array<string, mixed> readings by event_key
     */
    private function calendar(array $path, string $locale): array
    {
        $handler = new CalendarHandler($path);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);

        $saved                  = $_SERVER['SERVER_NAME'] ?? null;
        $_SERVER['SERVER_NAME'] = 'localhost';
        try {
            $response = $handler->handle($this->requestFor('GET', '/calendar/' . implode('/', $path) . '?year_type=CIVIL', [
                'Accept'          => 'application/json',
                'Accept-Language' => str_replace('_', '-', $locale),
            ]));
        } finally {
            if (null === $saved) {
                unset($_SERVER['SERVER_NAME']);
            } else {
                $_SERVER['SERVER_NAME'] = $saved;
            }
        }
        $body = $this->decodeJsonBody($response);
        self::assertIsArray($body['litcal']);
        return array_column($body['litcal'], 'readings', 'event_key');
    }
}
