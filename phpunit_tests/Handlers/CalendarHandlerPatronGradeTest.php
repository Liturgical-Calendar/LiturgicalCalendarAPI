<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Enum\LitGrade;
use LiturgicalCalendar\Api\Enum\MessageKind;
use LiturgicalCalendar\Api\Enum\Rite;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Handlers\EventsHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use LiturgicalCalendar\Api\Http\Logs\LoggerFactory;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Tests\Support\MessageTexts;
use LiturgicalCalendar\Tests\Support\ShadowProjectRootTrait;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A patronage never lowers a celebration, and a Roman diocese changes a grade with a grade row (#1256).
 *
 * A `makePatron` row says that a celebration is a patron of the calendar: a principal patron is kept as a Solemnity, a
 * secondary patron as a Feast, and a celebration that already has a higher grade keeps it (*Normae circa Patronos
 * constituendos*, 1973). A row giving a lower grade leaves the grade as it is, and a message names the row. A change
 * of grade that is not a patronage is a `setProperty` row with `property: grade`, which a Roman diocese can now give.
 *
 * The calendars are built from a shadow copy of the project root, whose data is the real data, except:
 *
 * - Canada gains a row making St Andrew (30 November, a Feast) a patron at the grade of a memorial, one making St
 *   Matthew (21 September, a Feast) a patron Solemnity, which takes the place of a Sunday in 2025, and a grade row
 *   raising St Eusebius of Vercelli (2 August, an optional memorial) to a Feast, which suppresses St Peter Julian
 *   Eymard on the same day, a new Feast on 11 August, which suppresses the memorial of St Clare, a grade row raising
 *   St Fabian (20 January) to a memorial beside a new Feast on his day, which suppresses him and the optional memorial
 *   of St Sebastian, grade rows raising St George and St Adalbert (23 April) to memorials, and grade rows raising St
 *   Denis and St John Leonardi (9 October) to memorials, followed by a row moving St John Leonardi to 8 October;
 * - Charlottetown gains a row making St Lawrence (10 August, a Feast) a patron at the grade of a memorial, and grade
 *   rows lowering St Matthew back to a Feast, St Eusebius back to an optional memorial, the Feasts of 11 August and 20
 *   January to memorials, and St Bartholomew
 *   (24 August, a Feast, on a Monday in 2026) to an optional memorial, and raising St John Eudes (19 August, an
 *   optional memorial, on a Wednesday in 2026) to a memorial and the Immaculate Heart of Mary, a celebration of the
 *   temporale, to a Feast, and grade rows raising St Wenceslaus and Sts Lawrence Ruiz and companions (28 September)
 *   and the three optional memorials of 25 May to memorials;
 * - a group `ca-grade-test` has Charlottetown as its member.
 */
#[CoversClass(CalendarHandler::class)]
#[CoversClass(EventsHandler::class)]
final class CalendarHandlerPatronGradeTest extends AbstractHandlerTestCase
{
    use ShadowProjectRootTrait;

    private static string $root = '';

    /** @var array<mixed> */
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

        self::$root          = self::createShadowProjectRoot(Router::$apiFilePath, 'litcal-patron-grade');
        Router::$apiFilePath = self::$root . DIRECTORY_SEPARATOR;

        // An Ambrosian grade row needs no name either: Bergamo's row for Sts Protase and Gervase loses its translations
        foreach (['it_IT', 'la_VA'] as $locale) {
            $i18nFile = strtr(JsonData::AMBROSIAN_DIOCESAN_CALENDAR_I18N_FILE->path(), ['{nation}' => 'IT', '{diocese}' => 'bergam_it', '{locale}' => $locale]);
            /** @var array<string,string> $names */
            $names = json_decode((string) file_get_contents($i18nFile), true, 512, JSON_THROW_ON_ERROR);
            unset($names['StsProtaseGervase']);
            file_put_contents($i18nFile, json_encode($names, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        }

        $nationFile = strtr(JsonData::NATIONAL_CALENDAR_FILE->path(), ['{nation}' => 'CA']);
        self::addRows($nationFile, [
            [
                'liturgical_event' => ['event_key' => 'StAndrewAp', 'grade' => LitGrade::MEMORIAL->value],
                'metadata'         => ['action' => 'makePatron', 'since_year' => 1970, 'reason' => 'Test row.']
            ],
            [
                'liturgical_event' => ['event_key' => 'StMatthewEvangelist', 'grade' => LitGrade::SOLEMNITY->value],
                'metadata'         => ['action' => 'makePatron', 'since_year' => 1970, 'reason' => 'Test row.']
            ],
            [
                'liturgical_event' => ['event_key' => 'StEusebius', 'grade' => LitGrade::FEAST->value],
                'metadata'         => ['action' => 'setProperty', 'property' => 'grade', 'since_year' => 1970, 'reason' => 'Test row.']
            ],
            [
                'liturgical_event' => ['event_key' => 'TestFeastAug11', 'day' => 11, 'month' => 8, 'color' => ['white'], 'grade' => LitGrade::FEAST->value, 'common' => []],
                'metadata'         => ['action' => 'createNew', 'since_year' => 1970]
            ],
            [
                'liturgical_event' => ['event_key' => 'StFabianPope', 'grade' => LitGrade::MEMORIAL->value],
                'metadata'         => ['action' => 'setProperty', 'property' => 'grade', 'since_year' => 1970, 'reason' => 'Test row.']
            ],
            [
                'liturgical_event' => ['event_key' => 'TestFeastJan20', 'day' => 20, 'month' => 1, 'color' => ['white'], 'grade' => LitGrade::FEAST->value, 'common' => []],
                'metadata'         => ['action' => 'createNew', 'since_year' => 1970]
            ],
            [
                'liturgical_event' => ['event_key' => 'StGeorge', 'grade' => LitGrade::MEMORIAL->value],
                'metadata'         => ['action' => 'setProperty', 'property' => 'grade', 'since_year' => 1970, 'reason' => 'Test row.']
            ],
            [
                'liturgical_event' => ['event_key' => 'StAdalbert', 'grade' => LitGrade::MEMORIAL->value],
                'metadata'         => ['action' => 'setProperty', 'property' => 'grade', 'since_year' => 1970, 'reason' => 'Test row.']
            ],
            [
                'liturgical_event' => ['event_key' => 'StDenis', 'grade' => LitGrade::MEMORIAL->value],
                'metadata'         => ['action' => 'setProperty', 'property' => 'grade', 'since_year' => 1970, 'reason' => 'Test row.']
            ],
            [
                'liturgical_event' => ['event_key' => 'StJohnLeonardi', 'grade' => LitGrade::MEMORIAL->value],
                'metadata'         => ['action' => 'setProperty', 'property' => 'grade', 'since_year' => 1970, 'reason' => 'Test row.']
            ],
            [
                'liturgical_event' => ['event_key' => 'StJohnLeonardi', 'day' => 8, 'month' => 10],
                'metadata'         => [
                    'action'     => 'moveEvent',
                    'since_year' => 1970,
                    'reason'     => 'St Denis and companions',
                    'decree'     => ['authority' => 'bishops_conference', 'protocol' => 'T-2/70']
                ]
            ]
        ]);

        foreach (['en_CA', 'fr_CA'] as $locale) {
            $i18nFile = strtr(JsonData::NATIONAL_CALENDAR_I18N_FILE->path(), ['{nation}' => 'CA', '{locale}' => $locale]);
            $i18n     = json_decode((string) file_get_contents($i18nFile), true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($i18n)) {
                throw new \RuntimeException("No translations in {$i18nFile}");
            }
            $i18n['StAndrewAp']          = 'Test patron St Andrew';
            $i18n['StMatthewEvangelist'] = 'Test patron St Matthew';
            $i18n['TestFeastAug11']      = 'Test feast of 11 August';
            $i18n['TestFeastJan20']      = 'Test feast of 20 January';
            file_put_contents($i18nFile, json_encode($i18n, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        }

        $dioceseFile = strtr(
            JsonData::DIOCESAN_CALENDAR_FILE->path(),
            ['{nation}' => 'CA', '{diocese}' => 'charlo_ca', '{diocese_name}' => 'Charlottetown']
        );
        self::addRows($dioceseFile, [
            [
                'liturgical_event' => ['event_key' => 'StLawrenceDeacon', 'grade' => LitGrade::MEMORIAL->value],
                'metadata'         => ['action' => 'makePatron', 'since_year' => 1970, 'form_rownum' => 99, 'reason' => 'Test row.']
            ],
            [
                'liturgical_event' => ['event_key' => 'StMatthewEvangelist', 'grade' => LitGrade::FEAST->value],
                'metadata'         => ['action' => 'setProperty', 'property' => 'grade', 'since_year' => 1970, 'reason' => 'Test row.']
            ],
            [
                'liturgical_event' => ['event_key' => 'StBartholomewAp', 'grade' => LitGrade::MEMORIAL_OPT->value],
                'metadata'         => ['action' => 'setProperty', 'property' => 'grade', 'since_year' => 1970, 'reason' => 'Test row.']
            ],
            [
                'liturgical_event' => ['event_key' => 'StEusebius', 'grade' => LitGrade::MEMORIAL_OPT->value],
                'metadata'         => ['action' => 'setProperty', 'property' => 'grade', 'since_year' => 1970, 'reason' => 'Test row.']
            ],
            [
                'liturgical_event' => ['event_key' => 'TestFeastAug11', 'grade' => LitGrade::MEMORIAL->value],
                'metadata'         => ['action' => 'setProperty', 'property' => 'grade', 'since_year' => 1970, 'reason' => 'Test row.']
            ],
            [
                'liturgical_event' => ['event_key' => 'TestFeastJan20', 'grade' => LitGrade::MEMORIAL->value],
                'metadata'         => ['action' => 'setProperty', 'property' => 'grade', 'since_year' => 1970, 'reason' => 'Test row.']
            ],
            [
                'liturgical_event' => ['event_key' => 'StBenedict', 'grade' => LitGrade::MEMORIAL_OPT->value],
                'metadata'         => ['action' => 'setProperty', 'property' => 'grade', 'since_year' => 1970, 'reason' => 'Test row.']
            ],
            [
                'liturgical_event' => ['event_key' => 'StJohnEudes', 'grade' => LitGrade::MEMORIAL->value],
                'metadata'         => [
                    'action'     => 'setProperty',
                    'property'   => 'grade',
                    'since_year' => 1970,
                    'reason'     => 'Test row.',
                    'decree'     => ['authority' => 'local_ordinary', 'protocol' => 'T-1/70']
                ]
            ],
            [
                'liturgical_event' => ['event_key' => 'ImmaculateHeart', 'grade' => LitGrade::FEAST->value],
                'metadata'         => ['action' => 'setProperty', 'property' => 'grade', 'since_year' => 1970, 'reason' => 'Test row.']
            ],
            [
                'liturgical_event' => ['event_key' => 'StWenceslaus', 'grade' => LitGrade::MEMORIAL->value],
                'metadata'         => ['action' => 'setProperty', 'property' => 'grade', 'since_year' => 1970, 'reason' => 'Test row.']
            ],
            [
                'liturgical_event' => ['event_key' => 'StsLawrenceRuiz', 'grade' => LitGrade::MEMORIAL->value],
                'metadata'         => ['action' => 'setProperty', 'property' => 'grade', 'since_year' => 1970, 'reason' => 'Test row.']
            ],
            [
                'liturgical_event' => ['event_key' => 'StBedeVenerable', 'grade' => LitGrade::MEMORIAL->value],
                'metadata'         => ['action' => 'setProperty', 'property' => 'grade', 'since_year' => 1970, 'reason' => 'Test row.']
            ],
            [
                'liturgical_event' => ['event_key' => 'StGregoryVII', 'grade' => LitGrade::MEMORIAL->value],
                'metadata'         => ['action' => 'setProperty', 'property' => 'grade', 'since_year' => 1970, 'reason' => 'Test row.']
            ],
            [
                'liturgical_event' => ['event_key' => 'StMaryMagdalenePazzi', 'grade' => LitGrade::MEMORIAL->value],
                'metadata'         => ['action' => 'setProperty', 'property' => 'grade', 'since_year' => 1970, 'reason' => 'Test row.']
            ]
        ]);

        $file = strtr(JsonData::DIOCESAN_CALENDAR_FILE->path(), ['{nation}' => 'CA', '{diocese}' => 'charlo_ca', '{diocese_name}' => 'Charlottetown']);
        $data = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($data) || !is_array($data['metadata'] ?? null)) {
            throw new \RuntimeException("No metadata in {$file}");
        }
        $data['metadata']['group'] = 'ca-grade-test';
        file_put_contents($file, json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        file_put_contents(
            strtr(JsonData::DIOCESAN_GROUP_FILE->path(), ['{group_id}' => 'ca-grade-test']),
            json_encode(['id' => 'ca-grade-test', 'nation' => 'CA', 'labels' => ['en' => 'Test group'], 'dioceses' => ['charlo_ca']], JSON_THROW_ON_ERROR)
        );
    }

    /**
     * @param list<array<string,mixed>> $rows
     */
    private static function addRows(string $file, array $rows): void
    {
        $data = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($data) || !is_array($data['litcal'] ?? null)) {
            throw new \RuntimeException("No litcal in {$file}");
        }
        foreach ($rows as $row) {
            $data['litcal'][] = $row;
        }
        file_put_contents($file, json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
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
     * @param string $path e.g. `nation/CA`, `diocese/charlo_ca` or `group/ca-grade-test`
     * @return array{days:array<string,list<string>>,events:array<string,array<mixed>>,messages:list<string>,suppressed:list<string>,objects:list<array<mixed>>}
     */
    private function calendar(string $path, int $year, string $yearType = 'CIVIL'): array
    {
        $handler = new CalendarHandler([...explode('/', $path), (string) $year]);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
        $response = $handler->handle(
            $this->requestFor('GET', "/calendar/{$path}/{$year}?year_type={$yearType}", ['Accept' => 'application/json', 'Accept-Language' => 'en-CA'])
                ->withQueryParams(['year_type' => $yearType])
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
        $messages = [];
        foreach (MessageTexts::of($body['messages']) as $message) {
            if (is_string($message)) {
                $messages[] = strip_tags($message);
            }
        }
        /** @var list<array<mixed>> $objects */
        $objects  = array_values($body['messages']);
        $metadata = $body['metadata'] ?? null;
        self::assertIsArray($metadata);
        self::assertIsArray($metadata['suppressed_events_keys'] ?? null);
        /** @var list<string> $suppressed */
        $suppressed = array_values(array_filter($metadata['suppressed_events_keys'], 'is_string'));
        return ['days' => $days, 'events' => $events, 'messages' => $messages, 'suppressed' => $suppressed, 'objects' => $objects];
    }

    /**
     * @param list<string> $messages
     * @return list<string>
     */
    private static function messagesWith(array $messages, string ...$needles): array
    {
        return array_values(array_filter(
            $messages,
            static function (string $m) use ($needles): bool {
                foreach ($needles as $needle) {
                    if (!str_contains($m, $needle)) {
                        return false;
                    }
                }
                return true;
            }
        ));
    }

    public function testANationalPatronRowDoesNotLowerAFeast(): void
    {
        $calendar = $this->calendar('nation/CA', 2026);

        self::assertSame(LitGrade::FEAST->value, $calendar['events']['StAndrewAp']['grade']);
        self::assertSame('Test patron St Andrew', $calendar['events']['StAndrewAp']['name'], 'the patronage still names it');
        self::assertCount(1, self::messagesWith($calendar['messages'], 'Test patron St Andrew', 'patronage does not lower'), implode("\n", $calendar['messages']));
    }

    public function testADiocesanPatronRowDoesNotLowerAFeast(): void
    {
        $calendar = $this->calendar('diocese/charlo_ca', 2026);

        self::assertSame(LitGrade::FEAST->value, $calendar['events']['StLawrenceDeacon']['grade']);
        self::assertCount(1, self::messagesWith($calendar['messages'], 'Lawrence', 'patronage does not lower'), implode("\n", $calendar['messages']));
    }

    public function testAPatronRowInAGroupIsShownBesideAtTheCelebrationsOwnGrade(): void
    {
        $calendar = $this->calendar('group/ca-grade-test', 2026);

        self::assertSame(LitGrade::FEAST->value, $calendar['events']['StLawrenceDeacon']['grade']);
        self::assertSame(LitGrade::FEAST->value, $calendar['events']['charlo_ca_StLawrenceDeacon']['grade'] ?? null);
        self::assertCount(1, self::messagesWith($calendar['messages'], 'Lawrence', 'patronage does not lower'), implode("\n", $calendar['messages']));
    }

    public function testADiocesanGradeRowRaisesACelebrationAndCitesItsDecree(): void
    {
        $calendar = $this->calendar('diocese/charlo_ca', 2026);

        self::assertSame(LitGrade::MEMORIAL->value, $calendar['events']['StJohnEudes']['grade']);
        self::assertSame(['StJohnEudes'], $calendar['days']['2026-08-19'], 'a memorial leaves no weekday beside it');
        self::assertCount(1, self::messagesWith($calendar['messages'], 'John Eudes', 'Charlottetown', 'T-1/70'), implode("\n", $calendar['messages']));
    }

    /**
     * St Bartholomew, lowered to an optional memorial on Monday 24 August 2026, leaves the weekday of Ordinary Time
     * beside him.
     */
    public function testADiocesanGradeRowLoweringAFeastGivesBackTheWeekday(): void
    {
        $calendar = $this->calendar('diocese/charlo_ca', 2026);

        self::assertSame(LitGrade::MEMORIAL_OPT->value, $calendar['events']['StBartholomewAp']['grade']);
        self::assertCount(2, $calendar['days']['2026-08-24'], implode(', ', $calendar['days']['2026-08-24']));
        $weekdays = array_filter($calendar['days']['2026-08-24'], static fn (string $key): bool => str_starts_with($key, 'OrdWeekday'));
        self::assertCount(1, $weekdays);
        self::assertNotContains(array_values($weekdays)[0], $calendar['suppressed']);
    }

    /**
     * St Eusebius, raised by the nation to a Feast on Monday 2 August 2027, suppresses the optional memorial of St Peter
     * Julian Eymard; the diocese lowers him back to an optional memorial, so its calendar has the day as it would be had
     * the nation never raised him: both optional memorials and the weekday, and no message of the suppression.
     */
    public function testADiocesanGradeRowLoweringAFeastGivesBackTheMemorialsItSuppressed(): void
    {
        $nation = $this->calendar('nation/CA', 2027);
        self::assertSame(['StEusebius'], $nation['days']['2027-08-02']);

        $calendar = $this->calendar('diocese/charlo_ca', 2027);

        $day = $calendar['days']['2027-08-02'];
        self::assertContains('StEusebius', $day);
        self::assertContains('StPeterJulianEymard', $day);
        self::assertSame(LitGrade::MEMORIAL_OPT->value, $calendar['events']['StPeterJulianEymard']['grade']);
        self::assertCount(1, array_filter($day, static fn (string $key): bool => str_starts_with($key, 'OrdWeekday')), implode(', ', $day));
        self::assertSame([], self::messagesWith($calendar['messages'], 'Eymard', 'suppressed'));
        self::assertNotContains('StPeterJulianEymard', $calendar['suppressed']);
    }

    /**
     * A Feast of the nation on Wednesday 20 January 2027 suppresses the memorial of St Fabian and the optional memorial
     * of St Sebastian; the diocese lowers it to a memorial, so both are given back and, as when a memorial is created on
     * the day of another, the lowered Feast and St Fabian are reduced to optional memorials, and the day keeps its
     * weekday.
     */
    public function testADiocesanGradeRowLoweringAFeastToAMemorialReducesEveryMemorialItGivesBack(): void
    {
        $nation = $this->calendar('nation/CA', 2027);
        self::assertSame(['TestFeastJan20'], $nation['days']['2027-01-20']);

        $calendar = $this->calendar('diocese/charlo_ca', 2027);

        $day = $calendar['days']['2027-01-20'];
        foreach (['TestFeastJan20', 'StFabianPope', 'StSebastian'] as $key) {
            self::assertContains($key, $day);
            self::assertSame(LitGrade::MEMORIAL_OPT->value, $calendar['events'][$key]['grade'], $key);
            self::assertNotContains($key, $calendar['suppressed']);
        }
        self::assertCount(1, array_filter($day, static fn (string $key): bool => str_starts_with($key, 'OrdWeekday')), implode(', ', $day));
    }

    /**
     * Two optional memorials of one day, St Wenceslaus and Sts Lawrence Ruiz and companions on 28 September, both raised
     * to obligatory memorials by the diocese's grade rows, are both reduced to optional memorials, as when a memorial is
     * created on the day of another, and the weekday stays.
     */
    public function testTwoDiocesanGradeRowsRaisingMemorialsOfOneDayReduceBothToOptional(): void
    {
        $calendar = $this->calendar('diocese/charlo_ca', 2027);

        self::assertObligatoryMemorialsOfOneDayReduced($calendar, '2027-09-28', 'StWenceslaus', 'StsLawrenceRuiz');
    }

    /**
     * Three grade rows raising the three optional memorials of 25 May (St Bede, St Gregory VII and St Mary Magdalene de'
     * Pazzi) leave all three optional memorials, whatever their order, and the weekday stays.
     */
    public function testThreeDiocesanGradeRowsRaisingMemorialsOfOneDayReduceAllToOptional(): void
    {
        $calendar = $this->calendar('diocese/charlo_ca', 2027);

        self::assertObligatoryMemorialsOfOneDayReduced($calendar, '2027-05-25', 'StBedeVenerable', 'StGregoryVII', 'StMaryMagdalenePazzi');
    }

    /**
     * A nation raises St Denis and St John Leonardi (9 October) to memorials, then moves St John Leonardi to 8 October:
     * they no longer meet, so both keep the obligatory memorial their rows give them.
     */
    public function testMemorialsThatALaterMoveSeparatesKeepTheirGrade(): void
    {
        $calendar = $this->calendar('nation/CA', 2027);

        self::assertContains('StDenis', $calendar['days']['2027-10-09']);
        self::assertContains('StJohnLeonardi', $calendar['days']['2027-10-08']);
        self::assertSame(LitGrade::MEMORIAL->value, $calendar['events']['StDenis']['grade']);
        self::assertSame(LitGrade::MEMORIAL->value, $calendar['events']['StJohnLeonardi']['grade']);
        self::assertSame([], self::messagesWith($calendar['messages'], 'Denis', 'optional memorials'));
    }

    /**
     * The same, for two grade rows of a nation: St George and St Adalbert on 23 April.
     */
    public function testTwoNationalGradeRowsRaisingMemorialsOfOneDayReduceBothToOptional(): void
    {
        $calendar = $this->calendar('nation/CA', 2027);

        self::assertObligatoryMemorialsOfOneDayReduced($calendar, '2027-04-23', 'StGeorge', 'StAdalbert');
    }

    /**
     * Each reduction message is about both memorials, the first and the one reduced with it, in that order, and about
     * their day (#1303).
     *
     * @param array{days:array<string,list<string>>,events:array<string,array<string,mixed>>,messages:list<string>,suppressed:list<string>,objects:list<array<mixed>>} $calendar
     */
    private static function assertObligatoryMemorialsOfOneDayReduced(array $calendar, string $date, string ...$keys): void
    {
        $day = $calendar['days'][$date];
        foreach ($keys as $key) {
            self::assertContains($key, $day);
            self::assertSame(LitGrade::MEMORIAL_OPT->value, $calendar['events'][$key]['grade'], $key);
        }
        self::assertCount(1, array_filter($day, static fn (string $key): bool => !in_array($key, $keys, true)), implode(', ', $day));
        // One message for each memorial reduced with the first
        $first = (string) $calendar['events'][$keys[0]]['name'];
        foreach (array_slice($keys, 1) as $key) {
            $name = (string) $calendar['events'][$key]['name'];
            self::assertCount(1, self::messagesWith($calendar['messages'], 'optional memorials', $first, $name), $key);
            $found = array_values(array_filter(
                $calendar['objects'],
                static fn (array $m): bool => is_string($m['text'] ?? null) && str_contains($m['text'], 'optional memorials')
                    && str_contains($m['text'], $first) && str_contains($m['text'], $name)
            ));
            self::assertCount(1, $found, $key);
            self::assertSame(MessageKind::COINCIDING->value, $found[0]['kind'] ?? null, $key);
            self::assertSame([$keys[0], $key], $found[0]['event_keys'] ?? null, $key);
            self::assertSame($date . 'T00:00:00+00:00', $found[0]['date'] ?? null, $key);
        }
    }

    /**
     * The same on Wednesday 11 August 2027, where the Feast suppresses the memorial of St Clare alone, with one message.
     */
    public function testADiocesanGradeRowLoweringAFeastToAMemorialReducesTheMemorialItGivesBack(): void
    {
        $nation = $this->calendar('nation/CA', 2027);
        self::assertSame(['TestFeastAug11'], $nation['days']['2027-08-11']);

        $calendar = $this->calendar('diocese/charlo_ca', 2027);

        $day = $calendar['days']['2027-08-11'];
        self::assertContains('StClare', $day);
        self::assertContains('TestFeastAug11', $day);
        self::assertSame(LitGrade::MEMORIAL_OPT->value, $calendar['events']['StClare']['grade']);
        self::assertSame(LitGrade::MEMORIAL_OPT->value, $calendar['events']['TestFeastAug11']['grade']);
        self::assertCount(1, array_filter($day, static fn (string $key): bool => str_starts_with($key, 'OrdWeekday')), implode(', ', $day));
        self::assertNotContains('StClare', $calendar['suppressed']);
        self::assertCount(1, self::messagesWith($calendar['messages'], 'Test feast of 11 August', 'Clare', 'optional memorials'));
    }

    /**
     * St Matthew, a patron Solemnity of the nation in the place of the Twenty-fifth Sunday in Ordinary Time on 21
     * September 2025, lowered by the diocese to a Feast, gives way to the Sunday, which is no longer listed as
     * suppressed (the finding of #1250).
     */
    public function testADiocesanGradeRowLoweringANationalSolemnityGivesBackTheSunday(): void
    {
        $nation = $this->calendar('nation/CA', 2025);
        self::assertSame(['StMatthewEvangelist'], $nation['days']['2025-09-21'] ?? [], 'the nation\'s Solemnity takes the place of the Sunday');
        self::assertContains('OrdSunday25', $nation['suppressed']);

        $calendar = $this->calendar('diocese/charlo_ca', 2025);

        self::assertSame(['OrdSunday25'], $calendar['days']['2025-09-21'] ?? []);
        self::assertNotContains('OrdSunday25', $calendar['suppressed']);
    }

    /**
     * In a group, a grade row that raises a celebration is shown beside it at the row's grade; one that lowers a
     * celebration shows nothing, since a group displaces nothing.
     */
    public function testAGradeRowInAGroupIsShownBesideOnlyWhenItRaises(): void
    {
        $calendar = $this->calendar('group/ca-grade-test', 2026);

        self::assertSame(LitGrade::MEMORIAL_OPT->value, $calendar['events']['StJohnEudes']['grade']);
        self::assertSame(LitGrade::MEMORIAL->value, $calendar['events']['charlo_ca_StJohnEudes']['grade'] ?? null);
        self::assertSame(LitGrade::FEAST->value, $calendar['events']['StBartholomewAp']['grade']);
        self::assertArrayNotHasKey('charlo_ca_StBartholomewAp', $calendar['events']);
    }

    /**
     * Haarlem–Amsterdam kept 1 October as St Bavo or St Thérèse of the Child Jesus from 1979 (Supplement to the
     * Altaarmissaal, 2020, p. 61), so both are optional memorials there. From 2022 St Bavo is an obligatory memorial on
     * 3 October (Prot. 136/21, 14 April 2021; the Directorium for 2021-2022, #1205), and St Thérèse keeps her memorial
     * on 1 October.
     */
    public function testHaarlemAmsterdamKeepsStThereseAndStBavoOnTheirDays(): void
    {
        $before = $this->calendar('diocese/haaams_nl', 2020);
        self::assertSame(LitGrade::MEMORIAL_OPT->value, $before['events']['StThereseChildJesus']['grade']);
        self::assertContains('haaams_nl_HBavo', $before['days']['2020-10-01']);
        self::assertCount(1, array_filter($before['days']['2020-10-01'], static fn (string $key): bool => str_starts_with($key, 'OrdWeekday')), 'the weekday is beside two optional memorials');

        // The Directorium for the liturgical year 2021-2022 is the first to give St Bavo on 3 October (#1205)
        $lastYear = $this->calendar('diocese/haaams_nl', 2021);
        self::assertSame(LitGrade::MEMORIAL_OPT->value, $lastYear['events']['StThereseChildJesus']['grade']);
        self::assertContains('haaams_nl_HBavo', $lastYear['days']['2021-10-01']);

        $after = $this->calendar('diocese/haaams_nl', 2022);
        self::assertSame(LitGrade::MEMORIAL->value, $after['events']['StThereseChildJesus']['grade']);
        self::assertSame(LitGrade::MEMORIAL->value, $after['events']['haaams_nl_HBavo']['grade'], 'an obligatory memorial on 3 October');
        self::assertContains('StThereseChildJesus', $after['days']['2022-10-01']);
        self::assertNotContains('haaams_nl_HBavo', $after['days']['2022-10-01']);
        self::assertContains('haaams_nl_HBavo', $after['days']['2022-10-03']);
        self::assertCount(0, self::messagesWith($after['messages'], 'patronage does not lower'));
    }

    /**
     * The liturgical year 2024 of Rome is built from the civil years 2023 and 2024. In 2023 Rome's grade row for St John
     * Paul II applies, but 22 October 2023 is a Sunday and his memorial is not kept: the message saying so is about a day
     * outside the part of 2023 that the liturgical year gives (from Advent), so it is cropped with that day.
     */
    public function testAGradeRowMessageIsCroppedWithItsDay(): void
    {
        // Rome's only locale is it_IT, so the message names him in Italian
        $civil = $this->calendar('diocese/romamo_it', 2023);
        self::assertCount(1, self::messagesWith($civil['messages'], 'Giovanni Paolo II', 'Diocesi di Roma', '2023'), implode("\n", $civil['messages']));

        $calendar = $this->calendar('diocese/romamo_it', 2024, 'LITURGICAL');
        self::assertCount(0, self::messagesWith($calendar['messages'], 'Giovanni Paolo II', 'Diocesi di Roma', '2023'), implode("\n", $calendar['messages']));
    }

    /**
     * St Benedict, lowered to an optional memorial on Saturday 11 July 2026, an Saturday of Ordinary Time, leaves the
     * day without an obligatory memorial: the Saturday memorial of the Blessed Virgin Mary is offered beside him, as it
     * is on a Saturday a diocese never gave a memorial.
     */
    public function testLoweringASaturdayMemorialOffersTheSaturdayMemorialOfOurLady(): void
    {
        $calendar = $this->calendar('diocese/charlo_ca', 2026);
        self::assertSame(LitGrade::MEMORIAL_OPT->value, $calendar['events']['StBenedict']['grade']);
        $bvm = array_values(array_filter($calendar['days']['2026-07-11'], static fn (string $key): bool => str_starts_with($key, 'SatMemBVM')));
        self::assertCount(1, $bvm, implode(', ', $calendar['days']['2026-07-11']));

        // Every Saturday memorial of the nation is still there, on its day, beside the one added: none was overwritten.
        // Only 13 June loses it: the Immaculate Heart, an optional memorial with St Anthony that year, is a Feast here
        $nation   = $this->calendar('nation/CA', 2026);
        $expected = array_values(array_diff(self::saturdayMemorialDays($nation), ['2026-06-13']));
        self::assertSame(self::sortedDays([...$expected, '2026-07-11']), self::saturdayMemorialDays($calendar));
    }

    /**
     * In Haarlem–Amsterdam in 2011, the Saturday memorial of Our Lady of 25 June is suppressed by a celebration of the
     * diocese, and St Thérèse, lowered to an optional memorial, leaves Saturday 1 October free for one: the memorial
     * added there takes a key that names no other occurrence, active or suppressed.
     */
    public function testASaturdayMemorialAddedAfterTheDioceseTakesAKeyNotUsedBySuppressedOnes(): void
    {
        $calendar = $this->calendar('diocese/haaams_nl', 2011);
        $bvm      = array_values(array_filter($calendar['days']['2011-10-01'], static fn (string $key): bool => str_starts_with($key, 'SatMemBVM')));
        self::assertCount(1, $bvm, implode(', ', $calendar['days']['2011-10-01']));
        self::assertNotEmpty(array_filter($calendar['suppressed'], static fn (string $key): bool => str_starts_with($key, 'SatMemBVM')), 'a Saturday memorial is suppressed in 2011');
        self::assertNotContains($bvm[0], $calendar['suppressed']);
    }

    /**
     * @param array{days:array<string,list<string>>} $calendar
     * @return list<string>
     */
    private static function saturdayMemorialDays(array $calendar): array
    {
        $days = [];
        foreach ($calendar['days'] as $day => $keys) {
            foreach ($keys as $key) {
                if (str_starts_with($key, 'SatMemBVM')) {
                    $days[] = $day;
                }
            }
        }
        return self::sortedDays($days);
    }

    /**
     * @param list<string> $days
     * @return list<string>
     */
    private static function sortedDays(array $days): array
    {
        sort($days);
        return $days;
    }

    /**
     * The Ambrosian catalog of a diocese reads a translation only for the rows that use it: Bergamo's grade row, with
     * none, still raises Sts Protase and Gervase to an obligatory memorial.
     */
    public function testTheAmbrosianEventCatalogNeedsNoNameForAGradeRow(): void
    {
        // As the error middleware does over HTTP, where the warning of a missing name is a 500
        set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
            throw new \ErrorException($message, 0, $severity, $file, $line);
        });
        try {
            $response = ( new EventsHandler(['diocese', 'bergam_it'], Rite::AMBROSIAN) )->handle(
                $this->requestFor('GET', '/events/ambrosian/diocese/bergam_it', ['Accept-Language' => 'it'])
            );
        } finally {
            restore_error_handler();
        }
        self::assertSame(200, $response->getStatusCode());
        $body = $this->decodeJsonBody($response);
        self::assertIsArray($body['litcal_events'] ?? null);
        $grades = [];
        foreach ($body['litcal_events'] as $event) {
            self::assertIsArray($event);
            self::assertIsString($event['event_key']);
            $grades[$event['event_key']] = $event['grade'] ?? null;
        }
        self::assertSame(LitGrade::MEMORIAL->value, $grades['StsProtaseGervase'] ?? null);
    }

    public function testTheEventCatalogOfADioceseAppliesItsGradeRowsAndNeverLowersAPatron(): void
    {
        $response = ( new EventsHandler(['diocese', 'charlo_ca']) )->handle(
            $this->requestFor('GET', '/events/diocese/charlo_ca', ['Accept-Language' => 'en-CA'])
        );
        self::assertSame(200, $response->getStatusCode());
        $body = $this->decodeJsonBody($response);
        self::assertIsArray($body['litcal_events'] ?? null);
        $grades = [];
        foreach ($body['litcal_events'] as $event) {
            self::assertIsArray($event);
            self::assertIsString($event['event_key']);
            $grades[$event['event_key']] = $event['grade'] ?? null;
        }

        self::assertSame(LitGrade::MEMORIAL->value, $grades['StJohnEudes'] ?? null);
        self::assertSame(LitGrade::MEMORIAL_OPT->value, $grades['StBartholomewAp'] ?? null);
        self::assertSame(LitGrade::FEAST->value, $grades['StLawrenceDeacon'] ?? null);
        self::assertSame(LitGrade::FEAST->value, $grades['ImmaculateHeart'] ?? null, 'a grade row reaches a celebration of the temporale too');
    }
}
