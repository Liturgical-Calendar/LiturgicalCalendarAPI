<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Enum\LitGrade;
use LiturgicalCalendar\Api\Enum\LitSchema;
use LiturgicalCalendar\Api\Enum\Rite;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use LiturgicalCalendar\Api\Http\Exception\NotFoundException;
use LiturgicalCalendar\Api\Http\Exception\ValidationException;
use LiturgicalCalendar\Api\Http\Logs\LoggerFactory;
use LiturgicalCalendar\Api\Models\Calendar\GroupMemberSettingsLayer;
use LiturgicalCalendar\Api\Models\Calendar\LiturgicalEvent;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Api\Services\EngineCache\EngineCache;
use LiturgicalCalendar\Tests\Support\ShadowProjectRootTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Http\Message\ResponseInterface;
use Swaggest\JsonSchema\Schema;

/**
 * A group of dioceses (`/calendar/group/{group_id}`) is the national calendar, with each member diocese's celebrations
 * shown beside it, labelled and prefixed, displacing nothing. The group is calculated with the nation's settings; a
 * member whose own settings differ adds, for itself only, the celebrations of the Proper of Time that move for it.
 *
 * The calendars are built from a shadow copy of the project root. Its data is the real data (`it-lazio` included), plus:
 *  - `us-test`: Boston (which moves Epiphany, Ascension and Corpus Christi differently from the United States) and a
 *    diocese of Worcester made for the test, which has no settings of its own;
 *  - `nl-test`: Haarlem–Amsterdam and Utrecht, which both celebrate St Josemaría Escrivá on 26 June.
 */
#[CoversClass(CalendarHandler::class)]
#[CoversClass(GroupMemberSettingsLayer::class)]
final class CalendarHandlerDiocesanGroupTest extends AbstractHandlerTestCase
{
    use ShadowProjectRootTrait;

    private const BOSTON = 'Archdiocese of Boston (Massachusetts)';
    private const ROME   = 'Diocesi di Roma';
    private const SORA   = 'Diocesi di Sora - Cassino - Aquino - Pontecorvo';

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

        self::$root          = self::createShadowProjectRoot(Router::$apiFilePath, 'litcal-diocesan-group');
        Router::$apiFilePath = self::$root . DIRECTORY_SEPARATOR;

        self::writeWorcester();
        self::setMemberGroup('US', 'boston_us', self::BOSTON, 'us-test');
        self::setMemberGroup('NL', 'haaams_nl', 'Haarlem–Amsterdam', 'nl-test');
        self::setMemberGroup('NL', 'utrech_nl', 'Utrecht', 'nl-test');
        self::writeGroup('us-test', 'US', ['boston_us', 'worces_us']);
        self::writeGroup('nl-test', 'NL', ['haaams_nl', 'utrech_nl']);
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
     * A diocese of Worcester with no settings and one celebration of its own, for the test.
     */
    private static function writeWorcester(): void
    {
        $name = 'Diocese of Worcester (Massachusetts)';
        $file = strtr(JsonData::DIOCESAN_CALENDAR_FILE->path(), ['{nation}' => 'US', '{diocese}' => 'worces_us', '{diocese_name}' => $name]);
        mkdir(dirname($file) . '/i18n', 0755, true);
        $data = [
            'litcal'   => [
                [
                    'liturgical_event' => [
                        'event_key' => 'DedicationoftheCathedralofStPaul',
                        'color'     => ['white'],
                        'grade'     => LitGrade::FEAST->value,
                        'common'    => ['Dedication of a Church'],
                        'day'       => 4,
                        'month'     => 11
                    ],
                    'metadata'         => ['form_rownum' => 1, 'since_year' => 1970]
                ]
            ],
            'metadata' => [
                'diocese_id'   => 'worces_us',
                'diocese_name' => $name,
                'nation'       => 'US',
                'locales'      => ['en_US'],
                'timezone'     => 'America/New_York',
                'group'        => 'us-test'
            ]
        ];
        file_put_contents($file, json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        file_put_contents(
            dirname($file) . '/i18n/en_US.json',
            json_encode(['DedicationoftheCathedralofStPaul' => 'Dedication of the Cathedral of Saint Paul'], JSON_THROW_ON_ERROR)
        );
    }

    private static function setMemberGroup(string $nation, string $diocese, string $dioceseName, string $group): void
    {
        $file = strtr(JsonData::DIOCESAN_CALENDAR_FILE->path(), ['{nation}' => $nation, '{diocese}' => $diocese, '{diocese_name}' => $dioceseName]);
        $data = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($data) || !is_array($data['metadata'] ?? null)) {
            throw new \RuntimeException("No metadata in {$file}");
        }
        $data['metadata']['group'] = $group;
        file_put_contents($file, json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /**
     * @param list<string> $dioceses
     */
    private static function writeGroup(string $id, string $nation, array $dioceses): void
    {
        $file = strtr(JsonData::DIOCESAN_GROUP_FILE->path(), ['{group_id}' => $id]);
        file_put_contents($file, json_encode(
            ['id' => $id, 'nation' => $nation, 'labels' => ['en' => 'Test group ' . $id], 'dioceses' => $dioceses],
            JSON_THROW_ON_ERROR
        ));
    }

    /**
     * @param list<string> $path
     * @param array<string,string> $query
     */
    private function respond(array $path, array $query = [], string $language = '', string $accept = 'application/json', Rite $rite = Rite::ROMAN): ResponseInterface
    {
        $handler = new CalendarHandler($path, $rite);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON, ReturnTypeParam::XML, ReturnTypeParam::ICS]);
        $headers = ['Accept' => $accept];
        if ($language !== '') {
            $headers['Accept-Language'] = $language;
        }
        $uri     = '/calendar/' . implode('/', $path) . ( $query === [] ? '' : '?' . http_build_query($query) );
        $request = $this->requestFor('GET', $uri, $headers)->withQueryParams($query);

        return $handler->handle($request);
    }

    /**
     * @param list<string> $path
     * @param array<string,string> $query
     * @return array{body:array<string,mixed>,events:array<string,array<string,mixed>>,days:array<string,list<string>>,messages:list<string>,suppressed:list<string>,settings:array<string,mixed>}
     */
    private function calendar(array $path, array $query = ['year_type' => 'CIVIL'], string $language = ''): array
    {
        $response = $this->respond($path, $query, $language);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $body = $this->decodeJsonBody($response);
        self::assertIsArray($body['litcal'] ?? null);
        self::assertIsArray($body['messages'] ?? null);
        self::assertIsArray($body['settings'] ?? null);
        self::assertIsArray($body['metadata'] ?? null);
        self::assertIsArray($body['metadata']['suppressed_events_keys'] ?? null);

        $events = $days = [];
        foreach ($body['litcal'] as $event) {
            self::assertIsArray($event);
            self::assertIsString($event['event_key']);
            self::assertIsString($event['date']);
            $events[$event['event_key']]           = $event;
            $days[substr($event['date'], 0, 10)][] = $event['event_key'];
        }

        return [
            'body'       => $body,
            'events'     => $events,
            'days'       => $days,
            'messages'   => array_values(array_filter($body['messages'], 'is_string')),
            'suppressed' => array_values(array_filter($body['metadata']['suppressed_events_keys'], 'is_string')),
            'settings'   => $body['settings']
        ];
    }

    private static function dateOf(array $event): string
    {
        self::assertIsString($event['date']);
        return substr($event['date'], 0, 10);
    }

    /**
     * it-lazio: every celebration of the Italian calendar is there under its national name and on its day, and the
     * celebrations of Rome and of Sora are added beside, prefixed and labelled.
     */
    public function testAGroupIsTheNationalCalendarWithEachMembersCelebrationsBeside(): void
    {
        $nation = $this->calendar(['nation', 'IT', '2025']);
        $group  = $this->calendar(['group', 'it-lazio', '2025']);

        foreach ($nation['events'] as $key => $event) {
            self::assertArrayHasKey($key, $group['events'], "The national celebration {$key} is missing from the group");
            self::assertSame($event['name'], $group['events'][$key]['name'], $key);
            self::assertSame($event['date'], $group['events'][$key]['date'], $key);
            self::assertSame($event['grade'], $group['events'][$key]['grade'], $key);
        }

        $rome = $sora = 0;
        foreach ($group['events'] as $key => $event) {
            self::assertIsString($event['name']);
            if (str_starts_with($key, 'romamo_it_')) {
                ++$rome;
                self::assertStringStartsWith('[ ' . self::ROME . ' ] ', $event['name'], $key);
            } elseif (str_starts_with($key, 'socaap_it_')) {
                ++$sora;
                self::assertStringStartsWith('[ ' . self::SORA . ' ] ', $event['name'], $key);
            } else {
                self::assertArrayHasKey($key, $nation['events'], "{$key} is neither national nor of a member");
            }
        }
        self::assertGreaterThan(10, $rome);
        self::assertGreaterThan(0, $sora);
        self::assertArrayHasKey('socaap_it_SantaRestituta', $group['events']);
        self::assertArrayHasKey('romamo_it_SanGaspareBufalo', $group['events']);

        self::assertSame('it-lazio', $group['settings']['diocesan_group'] ?? null);
        self::assertSame('IT', $group['settings']['national_calendar'] ?? null);
        self::assertArrayNotHasKey('diocesan_calendar', $group['settings']);
        self::assertSame($nation['settings']['epiphany'], $group['settings']['epiphany']);
        self::assertSame($nation['settings']['ascension'], $group['settings']['ascension']);
        self::assertSame($nation['settings']['corpus_christi'], $group['settings']['corpus_christi']);
    }

    /**
     * Sora's Feast of St Restituta (27 May) is added beside the optional memorial of St Augustine of Canterbury, which
     * stays; nothing a member brings is suppressed or suppresses anything.
     */
    public function testAGroupDisplacesNothing(): void
    {
        $nation = $this->calendar(['nation', 'IT', '2025']);
        $group  = $this->calendar(['group', 'it-lazio', '2025']);

        self::assertSame('2025-05-27', self::dateOf($group['events']['socaap_it_SantaRestituta']));
        self::assertSame(LitGrade::FEAST->value, $group['events']['socaap_it_SantaRestituta']['grade']);
        self::assertNotEmpty($nation['days']['2025-05-27']);
        foreach ($nation['days']['2025-05-27'] as $key) {
            self::assertContains($key, $group['days']['2025-05-27'], $key);
        }

        self::assertSame($nation['suppressed'], $group['suppressed']);
        foreach ($group['suppressed'] as $key) {
            self::assertStringStartsNotWith('romamo_it_', $key);
            self::assertStringStartsNotWith('socaap_it_', $key);
        }
    }

    /**
     * Rome makes Sts Peter and Paul its patronal Solemnity: in the group it is shown beside the Solemnity, labelled, and
     * the Solemnity keeps its national name. The same celebration is not a conflict, so there is no note.
     */
    public function testAMembersSolemnityOnANationalSolemnityIsShownBeside(): void
    {
        $nation = $this->calendar(['nation', 'IT', '2025']);
        $group  = $this->calendar(['group', 'it-lazio', '2025']);

        self::assertSame($nation['events']['StsPeterPaulAp']['name'], $group['events']['StsPeterPaulAp']['name']);
        self::assertArrayHasKey('romamo_it_StsPeterPaulAp', $group['events']);
        $patron = $group['events']['romamo_it_StsPeterPaulAp'];
        self::assertSame('2025-06-29', self::dateOf($patron));
        self::assertSame(LitGrade::SOLEMNITY->value, $patron['grade']);
        self::assertIsString($patron['name']);
        self::assertStringStartsWith('[ ' . self::ROME . ' ] ', $patron['name']);
        foreach ($group['messages'] as $message) {
            self::assertFalse(
                str_contains($message, 'romamo_it') && str_contains($message, 'coincides with the Sunday or Solemnity'),
                $message
            );
        }
    }

    /**
     * Haarlem and Utrecht both keep St Josemaría Escrivá on 26 June: two entries, each under its own key and label.
     */
    public function testTwoMembersWithTheSameCelebrationGiveTwoEntries(): void
    {
        $group = $this->calendar(['group', 'nl-test', '2025'], ['year_type' => 'CIVIL'], 'nl-NL');

        self::assertContains('haaams_nl_HJozefmariaEscrivapriester', $group['days']['2025-06-26']);
        self::assertContains('utrech_nl_HJozefmariaEscrivpriester', $group['days']['2025-06-26']);
        self::assertStringStartsWith('[ Haarlem–Amsterdam ] ', (string) $group['events']['haaams_nl_HJozefmariaEscrivapriester']['name']);
        self::assertStringStartsWith('[ Utrecht ] ', (string) $group['events']['utrech_nl_HJozefmariaEscrivpriester']['name']);
        self::assertSame('nl-test', $group['settings']['diocesan_group'] ?? null);
    }

    /**
     * The group follows the United States: Epiphany on Sunday 7 January 2024, the Baptism on Monday 8 January. Boston
     * keeps Epiphany on 6 January, so its Epiphany (Saturday) and its Baptism (Sunday 7 January) are shown beside, and
     * so are its Ascension on Thursday and its Corpus Christi on Thursday. Worcester, which follows the nation, adds
     * nothing.
     */
    public function testAMembersOverriddenEpiphanyIsShownBesideForThatMemberOnly(): void
    {
        $group = $this->calendar(['group', 'us-test', '2024']);

        self::assertSame('SUNDAY_JAN2_JAN8', $group['settings']['epiphany']);
        self::assertSame('2024-01-07', self::dateOf($group['events']['Epiphany']));
        self::assertSame('2024-01-08', self::dateOf($group['events']['BaptismLord']));

        self::assertArrayHasKey('boston_us_Epiphany', $group['events']);
        self::assertSame('2024-01-06', self::dateOf($group['events']['boston_us_Epiphany']));
        self::assertSame(
            '[ ' . self::BOSTON . ' ] ' . $group['events']['Epiphany']['name'],
            $group['events']['boston_us_Epiphany']['name']
        );
        self::assertArrayHasKey('boston_us_BaptismLord', $group['events']);
        self::assertSame('2024-01-07', self::dateOf($group['events']['boston_us_BaptismLord']));

        self::assertSame('2024-05-12', self::dateOf($group['events']['Ascension']));
        self::assertSame('2024-05-09', self::dateOf($group['events']['boston_us_Ascension']));
        self::assertArrayHasKey('boston_us_Easter7', $group['events']);
        self::assertSame('2024-05-30', self::dateOf($group['events']['boston_us_CorpusChristi']));

        // Only the celebrations that move: Christmas, Easter and the rest are not repeated
        self::assertArrayNotHasKey('boston_us_Christmas', $group['events']);
        self::assertArrayNotHasKey('boston_us_Easter', $group['events']);
        self::assertArrayNotHasKey('boston_us_Pentecost', $group['events']);

        foreach (array_keys($group['events']) as $key) {
            self::assertStringStartsNotWith('worces_us_Epiphany', $key);
            self::assertStringStartsNotWith('worces_us_BaptismLord', $key);
            self::assertStringStartsNotWith('worces_us_Ascension', $key);
        }
        self::assertArrayHasKey('worces_us_DedicationoftheCathedralofStPaul', $group['events']);
    }

    /**
     * A liturgical year: both civil years apply the members, and only the days of the liturgical year are kept (from
     * the First Sunday of Advent 2024 to the Saturday before the First Sunday of Advent 2025).
     */
    public function testALiturgicalYearGroupRequest(): void
    {
        $group = $this->calendar(['group', 'it-lazio', '2025'], ['year_type' => 'LITURGICAL']);

        self::assertSame('LITURGICAL', $group['settings']['year_type']);
        foreach (['romamo_it_SanVincenzoPallotti' => '2025-01-22', 'romamo_it_SanLeonardodaPortoMaurizio' => '2025-11-26'] as $key => $date) {
            $occurrences = array_values(array_filter(
                $group['body']['litcal'],
                static fn (mixed $e): bool => is_array($e) && $e['event_key'] === $key
            ));
            self::assertCount(1, $occurrences, $key);
            self::assertIsArray($occurrences[0]);
            self::assertSame($date, self::dateOf($occurrences[0]), $key);
        }
        self::assertSame('2025-06-29', self::dateOf($group['events']['romamo_it_StsPeterPaulAp']));
        foreach ($group['body']['litcal'] as $event) {
            self::assertIsArray($event);
            $date = self::dateOf($event);
            self::assertGreaterThanOrEqual('2024-11-30', $date, (string) $event['event_key']);
            self::assertLessThan('2025-11-30', $date, (string) $event['event_key']);
        }

        $us        = $this->calendar(['group', 'us-test', '2024'], ['year_type' => 'LITURGICAL']);
        $epiphanes = array_values(array_filter(
            $us['body']['litcal'],
            static fn (mixed $e): bool => is_array($e) && $e['event_key'] === 'boston_us_Epiphany'
        ));
        self::assertCount(1, $epiphanes);
        self::assertIsArray($epiphanes[0]);
        self::assertSame('2024-01-06', self::dateOf($epiphanes[0]));
    }

    public function testAnUnknownGroupIs404(): void
    {
        $this->expectException(NotFoundException::class);
        $this->respond(['group', 'it-nowhere', '2025']);
    }

    public function testAMalformedGroupIdIs404(): void
    {
        $this->expectException(NotFoundException::class);
        $this->respond(['group', 'Lazio', '2025']);
    }

    public function testAGroupUnderTheAmbrosianRiteIs400(): void
    {
        $this->expectException(ValidationException::class);
        $this->respond(['group', 'it-lazio', '2025'], [], '', 'application/json', Rite::AMBROSIAN);
    }

    /**
     * The group file decides who is served. `it-roma` lists Rome and a diocese that has no calendar; Sora names
     * `it-roma` in its own metadata but is not listed. Rome is served, Sora is not, the missing diocese is skipped, and
     * every disagreement is reported in a message, without failing the request.
     */
    public function testAGroupServesExactlyTheMembersItsFileLists(): void
    {
        $saved = Router::$apiFilePath;
        $root  = self::createShadowProjectRoot($saved, 'litcal-diocesan-group-broken');
        try {
            Router::$apiFilePath = $root . DIRECTORY_SEPARATOR;
            self::writeGroup('it-roma', 'IT', ['romamo_it', 'nonexi_it']);
            self::setMemberGroup('IT', 'socaap_it', self::SORA, 'it-roma');

            $group = $this->calendar(['group', 'it-roma', '2025']);
        } finally {
            Router::$apiFilePath = $saved;
            self::removeTree($root);
        }

        self::assertArrayHasKey('romamo_it_SanGaspareBufalo', $group['events']);
        foreach (array_keys($group['events']) as $key) {
            self::assertStringStartsNotWith('socaap_it_', $key);
            self::assertStringStartsNotWith('nonexi_it_', $key);
        }
        $messages = implode("\n", $group['messages']);
        self::assertStringContainsString('nonexi_it', $messages);
        self::assertStringContainsString('Member `romamo_it` of group `it-roma` names group `it-lazio`', $messages);
        self::assertStringContainsString('Diocese `romamo_it` is a member of both group `it-roma` and group `it-lazio`', $messages);
    }

    /**
     * English is not a language every member of it-lazio declares: the group's first shared locale is used.
     */
    public function testAnUnsupportedLanguageFallsBackToTheGroupsFirstLocale(): void
    {
        $group = $this->calendar(['group', 'it-lazio', '2025'], ['year_type' => 'CIVIL'], 'en-US');

        self::assertIsString($group['settings']['locale']);
        self::assertStringStartsWith('it', $group['settings']['locale']);
        self::assertStringStartsWith('[ ' . self::ROME . ' ] San Gaspare', (string) $group['events']['romamo_it_SanGaspareBufalo']['name']);
    }

    /**
     * A group response validates against `LitCal.json` and, as XML, against the XSD; as ICS every event has its own UID.
     */
    public function testGroupResponsesValidateAgainstLitCalJsonAndTheXsd(): void
    {
        // event_idx is a process-lifetime counter that the schema bounds (see CalendarHandlerXmlSchemaTest): a calendar
        // served in production starts it at 0, and the members calculated for the group give back what they take
        $index = new \ReflectionProperty(LiturgicalEvent::class, 'internal_index');
        foreach ([['group', 'it-lazio', '2025'], ['group', 'us-test', '2024']] as $path) {
            $index->setValue(null, 0);
            $response = $this->respond($path, ['year_type' => 'LITURGICAL']);
            self::assertSame(200, $response->getStatusCode());
            $body = json_decode((string) $response->getBody(), flags: JSON_THROW_ON_ERROR);
            self::assertInstanceOf(\stdClass::class, $body);
            Schema::import(LitSchema::LITCAL->path())->in($body);
            $this->addToAssertionCount(1);
        }

        $index->setValue(null, 0);
        $xml = $this->respond(['group', 'us-test', '2024'], [], '', 'application/xml');
        self::assertSame(200, $xml->getStatusCode());
        $previous = libxml_use_internal_errors(true);
        try {
            $dom = new \DOMDocument();
            self::assertTrue($dom->loadXML((string) $xml->getBody()));
            $valid  = $dom->schemaValidate(dirname(LitSchema::LITCAL->path()) . '/LiturgicalCalendar.xsd');
            $errors = implode("\n", array_unique(array_map(static fn (\LibXMLError $e): string => trim($e->message), libxml_get_errors())));
            self::assertTrue($valid, $errors);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $ics = (string) $this->respond(['group', 'it-lazio', '2025'], [], '', 'text/calendar')->getBody();
        self::assertSame(1, preg_match_all('/^BEGIN:VCALENDAR/m', $ics));
        preg_match_all('/^UID:(.+)$/m', $ics, $uids);
        self::assertNotEmpty($uids[1]);
        self::assertSame(count($uids[1]), count(array_unique($uids[1])));
    }

    /**
     * The group id is part of the engine cache key: a group and its nation never answer from each other's entry. A
     * member calculated for the group neither reads nor writes the cache.
     */
    public function testAGroupAndItsNationNeverShareAnEngineCacheEntry(): void
    {
        $_SERVER['SERVER_NAME'] = 'litcal.example.org';
        $purge                  = static function (): void {
            foreach (glob(EngineCache::DIRECTORY . '/v*/[0-9a-f]*.json') ?: [] as $entry) {
                unlink($entry);
            }
        };
        $purge();
        try {
            $generated = function (array $path): array {
                $response = $this->respond($path, ['year_type' => 'CIVIL']);
                self::assertSame(200, $response->getStatusCode());
                $settings = $this->decodeJsonBody($response)['settings'] ?? null;
                self::assertIsArray($settings);

                return [$response->getHeaderLine('X-LitCal-Generated'), $settings['diocesan_group'] ?? null];
            };

            self::assertSame(['Calculation', null], $generated(['nation', 'IT', '2025']));
            self::assertSame(['Calculation', 'it-lazio'], $generated(['group', 'it-lazio', '2025']));
            self::assertSame(['ServerCache', 'it-lazio'], $generated(['group', 'it-lazio', '2025']));
            self::assertSame(['ServerCache', null], $generated(['nation', 'IT', '2025']));

            // Boston is calculated on its own for the group: only the group's response is cached
            self::assertSame(['Calculation', 'us-test'], $generated(['group', 'us-test', '2024']));
            self::assertSame(['Calculation', null], $generated(['diocese', 'boston_us', '2024']));
            self::assertSame(['ServerCache', 'us-test'], $generated(['group', 'us-test', '2024']));
        } finally {
            $purge();
        }
    }
}
