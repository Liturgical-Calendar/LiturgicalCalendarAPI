<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\DiocesanLayerMode;
use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Enum\LitGrade;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Handlers\EventsHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use LiturgicalCalendar\Api\Http\Logs\LoggerFactory;
use LiturgicalCalendar\Api\Models\Calendar\LiturgicalEventCollection;
use LiturgicalCalendar\Api\Models\RegionalData\DiocesanData\DiocesanData;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Api\Utilities;
use LiturgicalCalendar\Tests\Support\ShadowProjectRootTrait;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A diocese makes a celebration of the General Roman Calendar or of its nation its own patronal celebration with the
 * `makePatron` action: the same celebration is not a conflict.
 *
 * - Requested on its own, the diocese renames the existing celebration (and regrades it, if the row says so), and the
 *   day is settled by the Table of Liturgical Days.
 * - As a member of a group, the diocese's patronal celebration is shown beside the national one, labelled, and the
 *   national one keeps its name: a group displaces nothing.
 *
 * The calendars are built from a shadow copy of the project root. Its data is the real data, except that the diocese of
 * Charlottetown (Canada) gains a row making St Cajetan (7 August, an optional memorial beside St Sixtus II and a weekday
 * in 2025) a Feast, its patron.
 */
#[CoversClass(CalendarHandler::class)]
#[CoversClass(EventsHandler::class)]
final class CalendarHandlerDiocesanMakePatronTest extends AbstractHandlerTestCase
{
    use ShadowProjectRootTrait;

    private const PATRON_NAME = 'Test patron St Cajetan';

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

        self::$root          = self::createShadowProjectRoot(Router::$apiFilePath, 'litcal-diocesan-make-patron');
        Router::$apiFilePath = self::$root . DIRECTORY_SEPARATOR;

        $dioceseFile = strtr(
            JsonData::DIOCESAN_CALENDAR_FILE->path(),
            ['{nation}' => 'CA', '{diocese}' => 'charlo_ca', '{diocese_name}' => 'Charlottetown']
        );
        $diocese     = json_decode((string) file_get_contents($dioceseFile), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($diocese) || !is_array($diocese['litcal'] ?? null)) {
            throw new \RuntimeException("No litcal in {$dioceseFile}");
        }
        $diocese['litcal'][] = [
            'liturgical_event' => ['event_key' => 'StCajetan', 'grade' => LitGrade::FEAST->value],
            'metadata'         => ['action' => 'makePatron', 'since_year' => 1970, 'form_rownum' => 99]
        ];
        file_put_contents($dioceseFile, json_encode($diocese, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        foreach (['en_CA', 'fr_CA'] as $locale) {
            $i18nFile = strtr(
                JsonData::DIOCESAN_CALENDAR_I18N_FILE->path(),
                ['{nation}' => 'CA', '{diocese}' => 'charlo_ca', '{locale}' => $locale]
            );
            $i18n     = json_decode((string) file_get_contents($i18nFile), true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($i18n)) {
                throw new \RuntimeException("No translations in {$i18nFile}");
            }
            $i18n['StCajetan'] = self::PATRON_NAME;
            file_put_contents($i18nFile, json_encode($i18n, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        }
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
        self::setSingleDioceseMode(DiocesanLayerMode::SETTLED);
        $_SERVER = self::$savedServer;
        parent::tearDown();
    }

    /**
     * Until the group flow calls the `BESIDE` mode, the test seam applies it to a single diocese.
     */
    private static function setSingleDioceseMode(DiocesanLayerMode $mode): void
    {
        $property = new \ReflectionProperty(CalendarHandler::class, 'singleDioceseLayerMode');
        $property->setValue(null, $mode);
    }

    /** @return array{days:array<string,list<string>>,events:array<string,array<string,mixed>>,messages:list<string>,suppressed:list<string>} */
    private function calendar(string $diocese, int $year, string $language): array
    {
        $handler = new CalendarHandler(['diocese', $diocese, (string) $year]);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
        $response = $handler->handle(
            $this->requestFor(
                'GET',
                '/calendar/diocese/' . $diocese . "/{$year}?year_type=CIVIL",
                ['Accept' => 'application/json', 'Accept-Language' => $language]
            )->withQueryParams(['year_type' => 'CIVIL'])
        );
        self::assertSame(200, $response->getStatusCode());
        $body = $this->decodeJsonBody($response);
        self::assertIsArray($body['litcal'] ?? null);
        self::assertIsArray($body['messages'] ?? null);

        $days = $events = [];
        foreach ($body['litcal'] as $event) {
            self::assertIsArray($event);
            self::assertIsString($event['event_key']);
            self::assertIsString($event['date']);
            $events[$event['event_key']]           = $event;
            $days[substr($event['date'], 0, 10)][] = $event['event_key'];
        }
        /** @var list<string> $messages */
        $messages = array_values(array_filter($body['messages'], 'is_string'));
        $metadata = $body['metadata'] ?? null;
        self::assertIsArray($metadata);
        self::assertIsArray($metadata['suppressed_events_keys'] ?? null);
        /** @var list<string> $suppressed */
        $suppressed = array_values(array_filter($metadata['suppressed_events_keys'], 'is_string'));
        return ['days' => $days, 'events' => $events, 'messages' => $messages, 'suppressed' => $suppressed];
    }

    /**
     * @param list<string> $messages
     */
    private static function assertNoMessageContains(array $messages, string $needle): void
    {
        foreach ($messages as $message) {
            self::assertStringNotContainsString($needle, strip_tags($message));
        }
    }

    /**
     * Roermond's patron is the Immaculate Conception: one celebration, carrying the diocese's patronal title, and no
     * diocesan duplicate beside it nor a note that two Solemnities meet.
     */
    public function testMakePatronRenamesTheExistingSolemnityForASingleDiocese(): void
    {
        $calendar = $this->calendar('roermo_nl', 2025, 'nl-NL');

        self::assertArrayHasKey('ImmaculateConception', $calendar['events']);
        self::assertSame(
            'Onbevlekte Ontvangenis van de Heilige Maagd Maria, Patroonsfeest van het bisdom',
            $calendar['events']['ImmaculateConception']['name']
        );
        self::assertSame(LitGrade::SOLEMNITY->value, $calendar['events']['ImmaculateConception']['grade']);
        foreach ($calendar['days']['2025-12-08'] as $key) {
            self::assertStringStartsNotWith('roermo_nl_', $key);
        }
        self::assertNoMessageContains($calendar['messages'], 'coincides with the Sunday or Solemnity');
    }

    /**
     * An optional memorial made a Feast by the diocese is regraded, and its day is settled: the other optional memorial
     * and the weekday give way.
     */
    public function testMakePatronWithAGradeRegradesForASingleDiocese(): void
    {
        $calendar = $this->calendar('charlo_ca', 2025, 'en-CA');

        self::assertArrayHasKey('StCajetan', $calendar['events']);
        self::assertSame(LitGrade::FEAST->value, $calendar['events']['StCajetan']['grade']);
        self::assertSame(self::PATRON_NAME, $calendar['events']['StCajetan']['name']);
        self::assertSame(['StCajetan'], $calendar['days']['2025-08-07']);
        self::assertContains('StSixtusIIPope', $calendar['suppressed']);
        self::assertArrayNotHasKey('charlo_ca_StCajetan', $calendar['events']);
    }

    /**
     * Beside (a member of a group): the celebration of the day keeps its name and grade, and the diocese's patronal
     * celebration is shown beside it, prefixed and labelled, displacing nothing.
     */
    public function testMakePatronInBesideModeIsShownBesideLabelled(): void
    {
        self::setSingleDioceseMode(DiocesanLayerMode::BESIDE);
        $calendar = $this->calendar('charlo_ca', 2025, 'en-CA');

        self::assertSame(LitGrade::MEMORIAL_OPT->value, $calendar['events']['StCajetan']['grade']);
        self::assertNotSame(self::PATRON_NAME, $calendar['events']['StCajetan']['name']);
        self::assertArrayHasKey('charlo_ca_StCajetan', $calendar['events']);
        self::assertSame('[ Charlottetown ] ' . self::PATRON_NAME, $calendar['events']['charlo_ca_StCajetan']['name']);
        self::assertSame(LitGrade::FEAST->value, $calendar['events']['charlo_ca_StCajetan']['grade']);
        self::assertSame('2025-08-07', substr((string) $calendar['events']['charlo_ca_StCajetan']['date'], 0, 10));
        self::assertContains('StSixtusIIPope', $calendar['days']['2025-08-07']);
        self::assertNotContains('StSixtusIIPope', $calendar['suppressed']);
    }

    /**
     * Beside: Roermond's Immaculate Conception is shown beside the Solemnity, labelled, and the two are the same
     * celebration, so there is no note that two Solemnities meet.
     */
    public function testMakePatronOfASolemnityInBesideModeIsShownBesideWithoutANote(): void
    {
        self::setSingleDioceseMode(DiocesanLayerMode::BESIDE);
        $calendar = $this->calendar('roermo_nl', 2025, 'nl-NL');

        self::assertSame('Onbevlekte Ontvangenis van de heilige Maagd Maria', $calendar['events']['ImmaculateConception']['name']);
        self::assertArrayHasKey('roermo_nl_ImmaculateConception', $calendar['events']);
        self::assertSame(
            '[ Roermond ] Onbevlekte Ontvangenis van de Heilige Maagd Maria, Patroonsfeest van het bisdom',
            $calendar['events']['roermo_nl_ImmaculateConception']['name']
        );
        self::assertSame('2025-12-08', substr((string) $calendar['events']['roermo_nl_ImmaculateConception']['date'], 0, 10));
        self::assertNoMessageContains($calendar['messages'], 'coincides with the Sunday or Solemnity');
    }

    /**
     * The event catalog of a diocese shows the celebration it makes its patron under the diocese's name and grade, and
     * no diocesan duplicate of it.
     */
    public function testTheEventCatalogOfADioceseShowsItsPatron(): void
    {
        $response = ( new EventsHandler(['diocese', 'charlo_ca']) )->handle(
            $this->requestFor('GET', '/events/diocese/charlo_ca', ['Accept-Language' => 'en-CA'])
        );
        self::assertSame(200, $response->getStatusCode());
        $body = $this->decodeJsonBody($response);
        self::assertIsArray($body['litcal_events'] ?? null);
        $byKey = [];
        foreach ($body['litcal_events'] as $event) {
            self::assertIsArray($event);
            self::assertIsString($event['event_key']);
            $byKey[$event['event_key']] = $event;
        }

        self::assertArrayHasKey('StCajetan', $byKey);
        self::assertSame(self::PATRON_NAME, $byKey['StCajetan']['name']);
        self::assertSame(LitGrade::FEAST->value, $byKey['StCajetan']['grade']);
        self::assertArrayNotHasKey('charlo_ca_StCajetan', $byKey);
    }

    /**
     * Two members of a group making the same celebration their patron each show it beside the national one, under
     * their own key and label, and the national celebration keeps its own name. Until the group flow exists, the
     * second member is applied directly to the calendar of the first.
     */
    public function testTwoMembersMakingTheSameCelebrationTheirPatronGiveTwoEntriesBeside(): void
    {
        self::setSingleDioceseMode(DiocesanLayerMode::BESIDE);
        $handler = new CalendarHandler(['diocese', 'utrech_nl', '2025']);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
        $response = $handler->handle(
            $this->requestFor(
                'GET',
                '/calendar/diocese/utrech_nl/2025?year_type=CIVIL',
                ['Accept' => 'application/json', 'Accept-Language' => 'nl-NL']
            )->withQueryParams(['year_type' => 'CIVIL'])
        );
        self::assertSame(200, $response->getStatusCode());

        $dioceseFile = strtr(
            JsonData::DIOCESAN_CALENDAR_FILE->path(),
            ['{nation}' => 'NL', '{diocese}' => 'haaams_nl', '{diocese_name}' => 'Haarlem–Amsterdam']
        );
        $i18nFile    = strtr(
            JsonData::DIOCESAN_CALENDAR_I18N_FILE->path(),
            ['{nation}' => 'NL', '{diocese}' => 'haaams_nl', '{locale}' => 'nl_NL']
        );
        $haarlem     = DiocesanData::fromObject(Utilities::jsonFileToObject($dioceseFile));
        /** @var array<string,string> $names */
        $names = Utilities::jsonFileToArray($i18nFile);
        $haarlem->setNames($names);

        $apply = new \ReflectionMethod(CalendarHandler::class, 'applyDiocesanCalendar');
        $apply->invoke($handler, $haarlem, 'haaams_nl', 'Haarlem–Amsterdam', DiocesanLayerMode::BESIDE);

        $cal = ( new \ReflectionProperty(CalendarHandler::class, 'Cal') )->getValue($handler);
        self::assertInstanceOf(LiturgicalEventCollection::class, $cal);

        $national = $cal->getLiturgicalEvent('Willibrord');
        $utrecht  = $cal->getLiturgicalEvent('utrech_nl_Willibrord');
        $haarlemW = $cal->getLiturgicalEvent('haaams_nl_Willibrord');
        self::assertNotNull($national);
        self::assertNotNull($utrecht);
        self::assertNotNull($haarlemW);
        self::assertSame('H. Willibrord, bisschop, verkondiger van ons geloof, patroon van de Nederlandse kerkprovincie', $national->name);
        self::assertStringStartsWith('[ Utrecht ] H. Willibrord', $utrecht->name);
        self::assertSame('[ Haarlem–Amsterdam ] H. Willibrord, bisschop, verkondiger van ons geloof, patroon van het bisdom', $haarlemW->name);
        foreach ([$national, $utrecht, $haarlemW] as $event) {
            self::assertSame('2025-11-07', $event->date->format('Y-m-d'));
            self::assertSame(LitGrade::SOLEMNITY, $event->grade);
        }
    }
}
