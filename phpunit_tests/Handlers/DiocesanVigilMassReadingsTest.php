<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Enum\LitLocale;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use LiturgicalCalendar\Api\Models\Calendar\LiturgicalEventCollection;
use LiturgicalCalendar\Api\Models\Lectionary\ReadingsGeneralRoman;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A diocesan solemnity whose lectionary entry has a vigil of its own must serve it at the vigil Mass.
 *
 * VigilMassReadingsTest covers the General Roman Calendar. A diocesan event is different in one
 * respect: its event_key carries the diocese prefix (`romamo_it_…`), while its lectionary entry,
 * pushed into the sanctorale, does not. The day Mass is found under the stripped key
 * (setYearCyclesAndVigils()), so createVigilMassFor() must look the vigil up under the stripped key
 * as well; without that, the vigil fell back to the day Mass (#1070, #1098).
 *
 * Rome's patronal solemnity of Sts Peter and Paul is such an entry: its `{vigil, day}` lives in the
 * diocese's own lectionary, and 28 June 2025 is a Saturday, so the vigil is not displaced by a Sunday.
 */
#[CoversClass(CalendarHandler::class)]
#[CoversClass(LiturgicalEventCollection::class)]
#[CoversClass(ReadingsGeneralRoman::class)]
final class DiocesanVigilMassReadingsTest extends AbstractHandlerTestCase
{
    private const string DIOCESE   = 'romamo_it';
    private const string NATION    = 'IT';
    private const string LOCALE    = 'it_IT';
    private const string EVENT_KEY = 'SantiPietroePaoloApostoliPatroniChiesaRomana';

    /**
     * The diocesan lectionary is merged into the process-wide lectionary static, so rebuild it
     * afterwards, as VigilMassReadingsTest does, for the tests that run later in the process.
     */
    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        LiturgicalEventCollection::$lectionary = new ReadingsGeneralRoman(LitLocale::$PRIMARY_LANGUAGE);
    }

    public function testDiocesanVigilMassIsServedItsOwnReadings(): void
    {
        $source = $this->sourceEntry();
        $events = $this->romeCalendar2025();
        $key    = self::DIOCESE . '_' . self::EVENT_KEY;

        self::assertArrayHasKey($key, $events, "{$key} is missing from Rome's 2025 calendar");
        self::assertArrayHasKey($key . '_vigil', $events, "{$key} has no vigil Mass in 2025");
        self::assertSame('2025-06-28T00:00:00+00:00', $events[$key . '_vigil']['date']);
        self::assertSame($source['vigil'], $events[$key . '_vigil']['readings'], "{$key}_vigil readings");
        self::assertSame($source['day'], $events[$key]['readings'], "{$key} readings");
    }

    /**
     * @return array{vigil: array<string, string>, day: array<string, string>}
     */
    private function sourceEntry(): array
    {
        $path = strtr(JsonData::DIOCESAN_CALENDAR_LECTIONARY_FILE->path(), [
            '{nation}'  => self::NATION,
            '{diocese}' => self::DIOCESE,
            '{locale}'  => self::LOCALE,
        ]);
        $data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        $entry = $data[self::EVENT_KEY] ?? null;
        self::assertIsArray($entry, self::EVENT_KEY . " is missing from {$path}");
        self::assertIsArray($entry['vigil'] ?? null, self::EVENT_KEY . " has no vigil readings in {$path}");
        self::assertIsArray($entry['day'] ?? null, self::EVENT_KEY . " has no day readings in {$path}");
        self::assertNotSame($entry['vigil'], $entry['day'], 'a vigil identical to the day proves nothing');

        /** @var array{vigil: array<string, string>, day: array<string, string>} */
        return $entry;
    }

    /**
     * @return array<string, array<mixed>>
     */
    private function romeCalendar2025(): array
    {
        // Router::isLocalhost() bypasses the engine cache, so the calendar is calculated by the code under test.
        $hadServerName          = array_key_exists('SERVER_NAME', $_SERVER);
        $savedServerName        = $_SERVER['SERVER_NAME'] ?? null;
        $_SERVER['SERVER_NAME'] = 'localhost';
        try {
            $handler = new CalendarHandler(['diocese', self::DIOCESE, '2025']);
            $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
            $response = $handler->handle($this->requestFor('GET', '/calendar/diocese/' . self::DIOCESE . '/2025?year_type=CIVIL', ['Accept' => 'application/json']));
        } finally {
            if ($hadServerName) {
                $_SERVER['SERVER_NAME'] = $savedServerName;
            } else {
                unset($_SERVER['SERVER_NAME']);
            }
        }
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('Calculation', $response->getHeaderLine('X-LitCal-Generated'), 'the calendar must be calculated, not served from a cache');

        $body = $this->decodeJsonBody($response);
        self::assertIsArray($body['litcal'] ?? null);
        $events = [];
        foreach ($body['litcal'] as $event) {
            self::assertIsArray($event);
            self::assertIsString($event['event_key']);
            $events[$event['event_key']] = $event;
        }

        return $events;
    }
}
