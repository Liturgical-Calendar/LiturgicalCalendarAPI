<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Enum\LitGrade;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Handlers\EventsHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use LiturgicalCalendar\Api\Http\Logs\LoggerFactory;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Tests\Support\ShadowProjectRootTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use LiturgicalCalendar\Tests\Support\MessageTexts;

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
 * in 2025) a Feast, its patron, and one making St Ephrem (9 June, an optional memorial: a Sunday in 2024, the memorial
 * of Mary, Mother of the Church in 2025) a Feast, its patron, and two groups are made for the test: `ca-test` (Charlottetown) and `nl-test`
 * (Haarlem–Amsterdam, Utrecht and Roermond).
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
        $diocese['litcal'][] = [
            'liturgical_event' => ['event_key' => 'StEphrem', 'grade' => LitGrade::FEAST->value],
            'metadata'         => ['action' => 'makePatron', 'since_year' => 1970, 'form_rownum' => 100]
        ];
        $diocese['litcal'][] = [
            'liturgical_event' => ['event_key' => 'StAndrewAp', 'grade' => LitGrade::SOLEMNITY->value],
            'metadata'         => ['action' => 'makePatron', 'since_year' => 1970, 'form_rownum' => 101]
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

        self::writeGroup('ca-test', 'CA', ['charlo_ca' => 'Charlottetown']);
        self::writeGroup('nl-test', 'NL', ['haaams_nl' => 'Haarlem–Amsterdam', 'utrech_nl' => 'Utrecht', 'roermo_nl' => 'Roermond']);
    }

    /**
     * A group file, and each member's `metadata.group` naming it.
     *
     * @param array<string,string> $members The name of each member's file, by id.
     */
    private static function writeGroup(string $id, string $nation, array $members): void
    {
        foreach ($members as $diocese => $dioceseName) {
            $file = strtr(JsonData::DIOCESAN_CALENDAR_FILE->path(), ['{nation}' => $nation, '{diocese}' => $diocese, '{diocese_name}' => $dioceseName]);
            $data = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($data) || !is_array($data['metadata'] ?? null)) {
                throw new \RuntimeException("No metadata in {$file}");
            }
            $data['metadata']['group'] = $id;
            file_put_contents($file, json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        }
        file_put_contents(
            strtr(JsonData::DIOCESAN_GROUP_FILE->path(), ['{group_id}' => $id]),
            json_encode(['id' => $id, 'nation' => $nation, 'labels' => ['en' => 'Test group'], 'dioceses' => array_keys($members)], JSON_THROW_ON_ERROR)
        );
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

    /**
     * @param string $category `diocese` or `group`
     * @return array{days:array<string,list<string>>,events:array<string,array<string,mixed>>,messages:list<string>,suppressed:list<string>,reinstated:list<string>,reinstatedOn:array<string,string>}
     */
    private function calendar(string $id, int $year, string $language, string $category = 'diocese', string $yearType = 'CIVIL'): array
    {
        $handler = new CalendarHandler([$category, $id, (string) $year]);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
        $response = $handler->handle(
            $this->requestFor(
                'GET',
                "/calendar/{$category}/{$id}/{$year}?year_type={$yearType}",
                ['Accept' => 'application/json', 'Accept-Language' => $language]
            )->withQueryParams(['year_type' => $yearType])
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
        $messages = MessageTexts::of($body['messages']);
        $metadata = $body['metadata'] ?? null;
        self::assertIsArray($metadata);
        self::assertIsArray($metadata['suppressed_events_keys'] ?? null);
        self::assertIsArray($metadata['reinstated_events_keys'] ?? null);
        /** @var list<string> $suppressed */
        $suppressed = array_values(array_filter($metadata['suppressed_events_keys'], 'is_string'));
        /** @var list<string> $reinstated */
        $reinstated = array_values(array_filter($metadata['reinstated_events_keys'], 'is_string'));
        self::assertIsArray($metadata['reinstated_events'] ?? null);
        /** @var array<string,string> $reinstatedOn */
        $reinstatedOn = [];
        foreach ($metadata['reinstated_events'] as $event) {
            self::assertIsArray($event);
            self::assertIsString($event['event_key'] ?? null);
            self::assertIsString($event['date'] ?? null);
            $reinstatedOn[$event['event_key']] = substr($event['date'], 0, 10);
        }
        return ['days' => $days, 'events' => $events, 'messages' => $messages, 'suppressed' => $suppressed, 'reinstated' => $reinstated, 'reinstatedOn' => $reinstatedOn];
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
     * A patron raised to a Solemnity on a Sunday of Advent is transferred as any proper Solemnity is: St Andrew, on the
     * First Sunday of Advent, 30 November 2025, is kept on Monday 1 December, and is reinstated.
     */
    public function testAPatronSolemnityOnASundayOfAdventIsTransferredToTheMonday(): void
    {
        $calendar = $this->calendar('charlo_ca', 2025, 'en-CA');

        self::assertArrayHasKey('StAndrewAp', $calendar['events']);
        self::assertSame('2025-12-01', substr((string) $calendar['events']['StAndrewAp']['date'], 0, 10));
        self::assertSame(LitGrade::SOLEMNITY->value, $calendar['events']['StAndrewAp']['grade']);
        self::assertNotContains('StAndrewAp', $calendar['suppressed']);
        self::assertContains('StAndrewAp', $calendar['reinstated']);
        self::assertSame('2025-12-01', $calendar['reinstatedOn']['StAndrewAp'] ?? null, 'reinstated on the day it is transferred to');
        self::assertNotEmpty(array_filter(
            $calendar['messages'],
            static fn (string $m): bool => str_contains($m, 'Andrew') && str_contains($m, 'transferred')
        ));
    }

    /**
     * A diocese requested on its own reinstates its patron when a celebration of lower rank suppressed it this year,
     * with a message about its day. In the liturgical year 2025, St Ephrem is reinstated on Monday 9 June 2025 over the
     * memorial of Mary, Mother of the Church; that it could not be on Sunday 9 June 2024, a day outside the liturgical
     * year, is not reported.
     */
    public function testMakePatronReinstatesASuppressedCelebrationForASingleDioceseWithADatedMessage(): void
    {
        $civil2024 = $this->calendar('charlo_ca', 2024, 'en-CA');
        self::assertArrayNotHasKey('StEphrem', $civil2024['events'], 'A Feast on a Sunday of Ordinary Time is omitted');
        self::assertNotEmpty(array_filter(
            $civil2024['messages'],
            static fn (string $m): bool => str_contains($m, 'Ephrem') && str_contains($m, 'has not been reinstated')
        ));

        $calendar = $this->calendar('charlo_ca', 2025, 'en-CA', 'diocese', 'LITURGICAL');

        self::assertArrayHasKey('StEphrem', $calendar['events']);
        self::assertSame('2025-06-09', substr((string) $calendar['events']['StEphrem']['date'], 0, 10));
        self::assertSame(LitGrade::FEAST->value, $calendar['events']['StEphrem']['grade']);
        self::assertArrayNotHasKey('charlo_ca_StEphrem', $calendar['events']);
        self::assertNotContains('StEphrem', $calendar['suppressed'], 'A reinstated celebration is no longer suppressed');
        self::assertContains('StEphrem', $calendar['reinstated']);
        // Not reinstated in 2024: the suppression stays on record
        self::assertContains('StEphrem', $civil2024['suppressed']);
        self::assertNotContains('StEphrem', $civil2024['reinstated']);
        $reinstated = array_values(array_filter(
            $calendar['messages'],
            static fn (string $m): bool => str_contains($m, 'Ephrem') && str_contains($m, 'reinstated')
        ));
        self::assertCount(1, $reinstated, implode("\n", $reinstated));
        self::assertStringContainsString('has been reinstated', $reinstated[0]);
        self::assertStringContainsString('Charlottetown', $reinstated[0]);
    }

    /**
     * In a group: the celebration of the day keeps its name and grade, and the diocese's patronal celebration is shown
     * beside it, prefixed and labelled, displacing nothing.
     */
    /**
     * A diocesan row's `until_year` is exclusive, as in every layer: Rome's St Bridget row (`until_year` 2000) keeps her
     * a memorial in 1999, and from 2000 the European feast of the co-patroness of Europe applies (#1282). 23 July 2000
     * was a Sunday, so the feast is seen in 2001.
     */
    public function testADiocesanUntilYearIsExclusive(): void
    {
        self::assertSame(3, $this->calendar('romamo_it', 1999, 'it-IT')['events']['StBridget']['grade'] ?? null, 'the row applies in 1999');
        self::assertSame(4, $this->calendar('romamo_it', 2001, 'it-IT')['events']['StBridget']['grade'] ?? null, 'the row no longer applies in 2001');
    }

    public function testMakePatronInAGroupIsShownBesideLabelled(): void
    {
        $calendar = $this->calendar('ca-test', 2025, 'en-CA', 'group');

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
     * In a group: Roermond's Immaculate Conception is shown beside the Solemnity, labelled, and the two are the same
     * celebration, so there is no note that two Solemnities meet.
     */
    public function testMakePatronOfASolemnityInAGroupIsShownBesideWithoutANote(): void
    {
        $calendar = $this->calendar('nl-test', 2025, 'nl-NL', 'group');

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
     * their own key and label, and the national celebration keeps its own name.
     */
    public function testTwoMembersMakingTheSameCelebrationTheirPatronGiveTwoEntriesBeside(): void
    {
        $calendar = $this->calendar('nl-test', 2025, 'nl-NL', 'group');

        self::assertSame(
            'H. Willibrord, bisschop, verkondiger van ons geloof, patroon van de Nederlandse kerkprovincie',
            $calendar['events']['Willibrord']['name']
        );
        self::assertStringStartsWith('[ Utrecht ] H. Willibrord', (string) $calendar['events']['utrech_nl_Willibrord']['name']);
        self::assertSame(
            '[ Haarlem–Amsterdam ] H. Willibrord, bisschop, verkondiger van ons geloof, patroon van het bisdom',
            $calendar['events']['haaams_nl_Willibrord']['name']
        );
        foreach (['Willibrord', 'utrech_nl_Willibrord', 'haaams_nl_Willibrord'] as $key) {
            self::assertContains($key, $calendar['days']['2025-11-07'], $key);
            self::assertSame(LitGrade::SOLEMNITY->value, $calendar['events'][$key]['grade'], $key);
        }
    }
}
