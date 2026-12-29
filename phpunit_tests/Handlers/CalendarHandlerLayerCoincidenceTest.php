<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Enum\LitGrade;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use LiturgicalCalendar\Api\Http\Logs\LoggerFactory;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Tests\Support\MessageTexts;
use LiturgicalCalendar\Tests\Support\ShadowProjectRootTrait;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The obligatory memorials of a layer that coincide are reduced once, after all its rows, and a row is not refused, nor
 * a memorial reduced, because of the grades the memorials have only until then (#1304).
 *
 * The calendars of 2027 are built from a shadow copy of the project root, whose data is the real data, except:
 *
 * - Canada gains:
 *   - on 8 February, grade rows raising St Jerome Emiliani and St Josephine Bakhita to memorials, then a new optional
 *     memorial; on 3 February, a grade row raising St Blase, the new optional memorial, then St Ansgar raised;
 *   - on 28 April, grade rows raising St Peter Chanel and St Louis Grignion de Montfort, then a row moving St Martin I
 *     there from 13 April; on 25 August, St Louis raised, St Rose of Lima moved there from 23 August, then St Joseph
 *     Calasanz raised;
 *   - on 2 August, St Eusebius raised, a new memorial on his day, then a row moving it to 3 August; on 13 July, St Henry
 *     raised, a new memorial on his day, then St Henry lowered back to an optional memorial; on 9 August, a new memorial,
 *     St Edith Stein raised, then the new memorial moved to 17 August;
 *   - on 22 June, a mobile optional memorial (the fourth Tuesday of June) after two memorials raised; on 28 September,
 *     an optional memorial with a conditional rule that does not apply, after two memorials raised; on 17 September, St
 *     Robert Bellarmine and St Hildegard lowered again after the Americas raise them and create an optional memorial; on
 *     9 June, St Ephrem raised, an optional memorial on his day, the same one on 10 June, two new memorials on 9 June,
 *     then St Ephrem lowered; a row moving St John Chrysostom to 13 September, his own day; St Justin, then St Charles
 *     Lwanga, moved to 8 June, and St Irenaeus, then St Barnabas, moved to 14 June; on 20 January, St Fabian and St
 *     Sebastian raised, a new optional memorial, then a grade row raising it to a Feast; on 23 April, a grade row on a
 *     new optional memorial, St George and St Adalbert raised, the new optional memorial, then a row raising it to a
 *     memorial;
 * - Charlottetown gains:
 *   - on 16 November, grade rows raising St Margaret of Scotland and St Gertrude, then a new optional memorial; on 20
 *     October, St Hedwig raised, a new optional memorial, then St Margaret Mary Alacoque raised;
 *   - on 14 October, St Callistus raised, a new memorial on his day, then St Callistus lowered back; on 5 July, a new
 *     memorial, St Anthony Zaccaria raised, then lowered back; on 16 June, two new memorials and a mobile optional
 *     memorial (the third Wednesday of June); on 25 May, St Bede and St Gregory VII raised, a new optional memorial, then
 *     a grade row on it; and a new memorial on 17 June, the same one created again on 18 June, then a new optional memorial
 *     on 17 June.
 */
#[CoversClass(CalendarHandler::class)]
final class CalendarHandlerLayerCoincidenceTest extends AbstractHandlerTestCase
{
    use ShadowProjectRootTrait;

    private const string DIOCESE = 'charlo_ca';

    private static string $root = '';

    /** @var array<mixed> */
    private static array $savedServer = [];

    /** @var array<string,array{days:array<string,list<string>>,events:array<string,array<mixed>>,messages:list<string>,suppressed:list<mixed>,reinstated:list<mixed>}> */
    private static array $calendars = [];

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

        self::$root          = self::createShadowProjectRoot(Router::$apiFilePath, 'litcal-layer-coincidence');
        Router::$apiFilePath = self::$root . DIRECTORY_SEPARATOR;

        $raise      = static fn (string $key): array => self::gradeRow($key, LitGrade::MEMORIAL);
        $lower      = static fn (string $key): array => self::gradeRow($key, LitGrade::MEMORIAL_OPT);
        $create     = static fn (string $key, LitGrade $grade, int $day, int $month): array => [
            'liturgical_event' => ['event_key' => $key, 'day' => $day, 'month' => $month, 'color' => ['white'], 'grade' => $grade->value, 'common' => ['Proper']],
            'metadata'         => ['action' => 'createNew', 'since_year' => 1970]
        ];
        $move       = static fn (string $key, int $day, int $month): array => [
            'liturgical_event' => ['event_key' => $key, 'day' => $day, 'month' => $month],
            'metadata'         => [
                'action'     => 'moveEvent',
                'since_year' => 1970,
                'reason'     => 'Test',
                'decree'     => ['authority' => 'bishops_conference', 'protocol' => 'T-1304/70']
            ]
        ];
        $mobile     = static fn (string $key, string $strtotime): array => [
            'liturgical_event' => ['event_key' => $key, 'strtotime' => $strtotime, 'color' => ['white'], 'grade' => LitGrade::MEMORIAL_OPT->value, 'common' => ['Proper']],
            'metadata'         => ['action' => 'createNew', 'since_year' => 1970]
        ];
        $nationFile = strtr(JsonData::NATIONAL_CALENDAR_FILE->path(), ['{nation}' => 'CA']);
        self::addRows($nationFile, [
            $raise('StJeromeEmiliani'),
            $raise('StJosephineBakhita'),
            $create('TestOptFeb8', LitGrade::MEMORIAL_OPT, 8, 2),
            $raise('StBlase'),
            $create('TestOptFeb3', LitGrade::MEMORIAL_OPT, 3, 2),
            $raise('StAnsgar'),
            $raise('StPeterChanel'),
            $raise('StLouisGrignionMontfort'),
            $move('StMartinPope', 28, 4),
            $raise('StLouis'),
            $move('StRoseLima', 25, 8),
            $raise('StJosephCalasanz'),
            $raise('StEusebius'),
            $create('TestMemAug2', LitGrade::MEMORIAL, 2, 8),
            $move('TestMemAug2', 3, 8),
            $raise('StHenry'),
            $create('TestMemJul13', LitGrade::MEMORIAL, 13, 7),
            $lower('StHenry'),
            $create('TestMemAug9', LitGrade::MEMORIAL, 9, 8),
            $raise('StEdithStein'),
            $move('TestMemAug9', 17, 8),
            // Review of #1329
            $raise('StChristopherMagallanes'),
            $create('TestMemMay21', LitGrade::MEMORIAL, 21, 5),
            $move('StFrancisPaola', 21, 5),
            $move('StAgatha', 12, 5),
            $raise('StsNereusAchilleus'),
            $raise('StPancras'),
            $raise('StBruno'),
            $raise('BlMarieRoseDurocher'),
            $move('StJohnBaptistDeLaSalle', 6, 10),
            $raise('StClementIPope'),
            $raise('StColumban'),
            $create('TestOptNov23', LitGrade::MEMORIAL_OPT, 23, 11),
            $create('TestOptNov23', LitGrade::MEMORIAL_OPT, 26, 11),
            $raise('DedicationStMaryMajor'),
            $raise('BlFredericJanssoone'),
            $create('StCamillusDeLellis', LitGrade::MEMORIAL_OPT, 5, 8),
            // Second review of #1329
            $raise('StPaulinusNola'),
            $raise('StsJohnFisherThomasMore'),
            $mobile('TestMobJun22', 'fourth tuesday of june'),
            $raise('StWenceslaus'),
            $raise('StsLawrenceRuiz'),
            [...$create('TestRuleSep28', LitGrade::MEMORIAL_OPT, 28, 9), 'metadata' => ['action' => 'createNew', 'since_year' => 1970, 'rules' => [['condition' => ['if_weekday' => 'sunday'], 'then' => ['move' => '-P1D']]]]],
            $lower('StRobertBellarmine'),
            $lower('StHildegardBingen'),
            $raise('StEphrem'),
            $create('TestOptJun9', LitGrade::MEMORIAL_OPT, 9, 6),
            $create('TestOptJun9', LitGrade::MEMORIAL_OPT, 10, 6),
            $create('TestMemJun9a', LitGrade::MEMORIAL, 9, 6),
            $create('TestMemJun9b', LitGrade::MEMORIAL, 9, 6),
            $lower('StEphrem'),
            $move('StJohnChrysostom', 13, 9),
            // Third review of #1329
            $move('StJustinMartyr', 8, 6),
            $move('StsCharlesLwanga', 8, 6),
            $move('StIrenaeus', 14, 6),
            $move('StBarnabasAp', 14, 6),
            // Fourth review of #1329
            $raise('StFabianPope'),
            $raise('StSebastian'),
            $create('TestOptJan20', LitGrade::MEMORIAL_OPT, 20, 1),
            self::gradeRow('TestOptJan20', LitGrade::FEAST),
            $lower('TestOptApr23'),
            $raise('StGeorge'),
            $raise('StAdalbert'),
            $create('TestOptApr23', LitGrade::MEMORIAL_OPT, 23, 4),
            $raise('TestOptApr23'),
        ]);
        self::addNames(
            strtr(JsonData::NATIONAL_CALENDAR_I18N_FILE->path(), ['{nation}' => 'CA', '{locale}' => '{locale}']),
            [
                'TestOptFeb8',
                'TestOptFeb3',
                'TestMemAug2',
                'TestMemJul13',
                'TestMemAug9',
                'TestMemMay21',
                'TestOptNov23',
                'StCamillusDeLellis',
                'TestMobJun22',
                'TestRuleSep28',
                'TestOptJun9',
                'TestMemJun9a',
                'TestMemJun9b',
                'TestOptJan20',
                'TestOptApr23',
            ]
        );

        // A wider region raises two memorials and creates an optional memorial on their day; the nation lowers them again
        self::addRows(strtr(JsonData::WIDER_REGION_FILE->path(), ['{wider_region}' => 'americas']), [
            $raise('StRobertBellarmine'),
            $raise('StHildegardBingen'),
            $create('TestOptSep17', LitGrade::MEMORIAL_OPT, 17, 9),
        ]);
        self::addNames(strtr(JsonData::WIDER_REGION_I18N_FILE->path(), ['{wider_region}' => 'americas', '{locale}' => '{locale}']), ['TestOptSep17']);

        $dioceseCreate = static fn (string $key, LitGrade $grade, int $day, int $month): array => [
            'liturgical_event' => ['event_key' => $key, 'day' => $day, 'month' => $month, 'color' => ['white'], 'grade' => $grade->value, 'common' => ['Proper']],
            'metadata'         => ['since_year' => 1970]
        ];
        $dioceseFile   = strtr(JsonData::DIOCESAN_CALENDAR_FILE->path(), ['{nation}' => 'CA', '{diocese}' => self::DIOCESE, '{diocese_name}' => 'Charlottetown']);
        self::addRows($dioceseFile, [
            $raise('StMargaretScotland'),
            $raise('StGertrudeGreat'),
            $dioceseCreate('TestOptNov16', LitGrade::MEMORIAL_OPT, 16, 11),
            $raise('StHedwig'),
            $dioceseCreate('TestOptOct20', LitGrade::MEMORIAL_OPT, 20, 10),
            $raise('StMargaretAlacoque'),
            $raise('StCallistusIPope'),
            $dioceseCreate('TestMemOct14', LitGrade::MEMORIAL, 14, 10),
            $lower('StCallistusIPope'),
            $dioceseCreate('TestMemJul5', LitGrade::MEMORIAL, 5, 7),
            $raise('StAnthonyZaccaria'),
            $lower('StAnthonyZaccaria'),
            $dioceseCreate('TestMemJun16a', LitGrade::MEMORIAL, 16, 6),
            $dioceseCreate('TestMemJun16b', LitGrade::MEMORIAL, 16, 6),
            [
                'liturgical_event' => ['event_key' => 'TestMobJun16', 'strtotime' => 'third wednesday of june', 'color' => ['white'], 'grade' => LitGrade::MEMORIAL_OPT->value, 'common' => ['Proper']],
                'metadata'         => ['since_year' => 1970]
            ],
            $raise('StBedeVenerable'),
            $raise('StGregoryVII'),
            $dioceseCreate('TestOptMay25', LitGrade::MEMORIAL_OPT, 25, 5),
            $lower('TestOptMay25'),
            $dioceseCreate('TestMemJun17', LitGrade::MEMORIAL, 17, 6),
            $dioceseCreate('TestMemJun17', LitGrade::MEMORIAL_OPT, 18, 6),
            $dioceseCreate('TestOptJun17', LitGrade::MEMORIAL_OPT, 17, 6),
        ]);
        self::addNames(
            strtr(JsonData::DIOCESAN_CALENDAR_I18N_FILE->path(), ['{nation}' => 'CA', '{diocese}' => self::DIOCESE, '{locale}' => '{locale}']),
            ['TestOptNov16', 'TestOptOct20', 'TestMemOct14', 'TestMemJul5', 'TestMemJun16a', 'TestMemJun16b', 'TestMobJun16', 'TestOptMay25', 'TestMemJun17', 'TestOptJun17']
        );
    }

    /**
     * @return array<string,mixed>
     */
    private static function gradeRow(string $key, LitGrade $grade): array
    {
        return [
            'liturgical_event' => ['event_key' => $key, 'grade' => $grade->value],
            'metadata'         => ['action' => 'setProperty', 'property' => 'grade', 'since_year' => 1970, 'reason' => 'Test row.']
        ];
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

    /**
     * @param string $pattern The i18n file, with `{locale}` left in it.
     * @param list<string> $keys
     */
    private static function addNames(string $pattern, array $keys): void
    {
        foreach (['en_CA', 'fr_CA'] as $locale) {
            $i18nFile = strtr($pattern, ['{locale}' => $locale]);
            $i18n     = json_decode((string) file_get_contents($i18nFile), true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($i18n)) {
                throw new \RuntimeException("No translations in {$i18nFile}");
            }
            foreach ($keys as $key) {
                $i18n[$key] = 'Test ' . $key;
            }
            file_put_contents($i18nFile, json_encode($i18n, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$root !== '') {
            self::removeTree(self::$root);
            self::$root = '';
        }
        self::$calendars = [];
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
     * @param string $path `nation/CA` or `diocese/charlo_ca`
     * @return array{days:array<string,list<string>>,events:array<string,array<mixed>>,messages:list<string>,suppressed:list<mixed>,reinstated:list<mixed>}
     */
    private function calendar(string $path): array
    {
        if (isset(self::$calendars[$path])) {
            return self::$calendars[$path];
        }
        $handler = new CalendarHandler([...explode('/', $path), '2027']);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
        $response = $handler->handle(
            $this->requestFor('GET', "/calendar/{$path}/2027", ['Accept' => 'application/json', 'Accept-Language' => 'en-CA'])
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
        $metadata = $body['metadata'] ?? null;
        self::assertIsArray($metadata);
        $suppressed = $metadata['suppressed_events_keys'] ?? [];
        $reinstated = $metadata['reinstated_events_keys'] ?? [];
        self::assertIsArray($suppressed);
        self::assertIsArray($reinstated);
        return self::$calendars[$path] = [
            'days'       => $days,
            'events'     => $events,
            'messages'   => $messages,
            'suppressed' => array_values($suppressed),
            'reinstated' => array_values($reinstated)
        ];
    }

    /**
     * @param array{days:array<string,list<string>>,events:array<string,array<mixed>>,messages:list<string>,suppressed:list<mixed>,reinstated:list<mixed>} $calendar
     */
    private static function assertOnDayWithGrade(array $calendar, string $key, string $date, LitGrade $grade): void
    {
        self::assertContains($key, $calendar['days'][$date] ?? [], "{$key} on {$date}: " . implode(', ', $calendar['days'][$date] ?? []));
        self::assertSame($grade->value, $calendar['events'][$key]['grade'] ?? null, $key);
    }

    /**
     * @param array{days:array<string,list<string>>,events:array<string,array<mixed>>,messages:list<string>,suppressed:list<mixed>,reinstated:list<mixed>} $calendar
     */
    private static function assertNoMessageWith(array $calendar, string ...$needles): void
    {
        $found = array_filter($calendar['messages'], static function (string $m) use ($needles): bool {
            foreach ($needles as $needle) {
                if (!str_contains($m, $needle)) {
                    return false;
                }
            }
            return true;
        });
        self::assertSame([], array_values($found));
    }

    /**
     * Case 1: an optional memorial created on a day whose memorials the layer's grade rows make obligatory, and so
     * reduce to optional, is added beside them, whether it comes after both rows or between them.
     *
     * @return array<string,array{string,string,string,list<string>}>
     */
    public static function optionalMemorialCases(): array
    {
        return [
            'national, after both rows'  => ['nation/CA', 'TestOptFeb8', '2027-02-08', ['StJeromeEmiliani', 'StJosephineBakhita']],
            'national, between the rows' => ['nation/CA', 'TestOptFeb3', '2027-02-03', ['StBlase', 'StAnsgar']],
            'diocesan, after both rows'  => ['diocese/' . self::DIOCESE, self::DIOCESE . '_TestOptNov16', '2027-11-16', ['StMargaretScotland', 'StGertrudeGreat']],
            'diocesan, between the rows' => ['diocese/' . self::DIOCESE, self::DIOCESE . '_TestOptOct20', '2027-10-20', ['StHedwig', 'StMargaretAlacoque']],
            'national, mobile'           => ['nation/CA', 'TestMobJun22', '2027-06-22', ['StPaulinusNola', 'StsJohnFisherThomasMore']],
            'national, with a rule'      => ['nation/CA', 'TestRuleSep28', '2027-09-28', ['StWenceslaus', 'StsLawrenceRuiz']],
            'diocesan, mobile'           => ['diocese/' . self::DIOCESE, self::DIOCESE . '_TestMobJun16', '2027-06-16', [self::DIOCESE . '_TestMemJun16a', self::DIOCESE . '_TestMemJun16b']],
        ];
    }

    /**
     * @param list<string> $raised
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('optionalMemorialCases')]
    public function testAnOptionalMemorialIsAddedBesideMemorialsTheLayerReduces(string $path, string $key, string $date, array $raised): void
    {
        $calendar = $this->calendar($path);

        self::assertOnDayWithGrade($calendar, $key, $date, LitGrade::MEMORIAL_OPT);
        foreach ($raised as $raisedKey) {
            self::assertOnDayWithGrade($calendar, $raisedKey, $date, LitGrade::MEMORIAL_OPT);
        }
        $name = 'Test ' . ( str_starts_with($key, self::DIOCESE . '_') ? substr($key, strlen(self::DIOCESE) + 1) : $key );
        self::assertNoMessageWith($calendar, $name, 'not added');
        self::assertNoMessageWith($calendar, $name, 'suppressed');
    }

    /**
     * Case 2: a celebration moved onto a day whose memorials the layer's grade rows make obligatory, and so reduce to
     * optional, is moved there, not removed, whether the move comes after both rows or between them.
     *
     * @return array<string,array{string,string,list<string>}>
     */
    public static function moveCases(): array
    {
        return [
            'after both rows'  => ['StMartinPope', '2027-04-28', ['StPeterChanel', 'StLouisGrignionMontfort']],
            'between the rows' => ['StRoseLima', '2027-08-25', ['StLouis', 'StJosephCalasanz']],
        ];
    }

    /**
     * @param list<string> $raised
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('moveCases')]
    public function testACelebrationIsMovedOntoMemorialsTheLayerReduces(string $key, string $date, array $raised): void
    {
        $calendar = $this->calendar('nation/CA');

        self::assertOnDayWithGrade($calendar, $key, $date, LitGrade::MEMORIAL_OPT);
        foreach ($raised as $raisedKey) {
            self::assertOnDayWithGrade($calendar, $raisedKey, $date, LitGrade::MEMORIAL_OPT);
        }
        self::assertNoMessageWith($calendar, "'{$key}'", 'could not take place');
    }

    /**
     * Case 3: a memorial created on the day of a memorial a grade row raised is not reduced with it when a later row
     * separates them, by moving the new one away or lowering the raised one, nor when it comes before the grade row.
     *
     * @return array<string,array{string,string,string,?string}>
     */
    public static function separatedMemorialCases(): array
    {
        return [
            'national, moved away'         => ['nation/CA', 'TestMemAug2', '2027-08-03', 'StEusebius'],
            'national, raised one lowered' => ['nation/CA', 'TestMemJul13', '2027-07-13', null],
            'national, created first'      => ['nation/CA', 'TestMemAug9', '2027-08-17', 'StEdithStein'],
            'diocesan, raised one lowered' => ['diocese/' . self::DIOCESE, self::DIOCESE . '_TestMemOct14', '2027-10-14', null],
            'diocesan, created first'      => ['diocese/' . self::DIOCESE, self::DIOCESE . '_TestMemJul5', '2027-07-05', null],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('separatedMemorialCases')]
    public function testAMemorialALaterRowSeparatesIsNotReduced(string $path, string $key, string $date, ?string $raised): void
    {
        $calendar = $this->calendar($path);

        self::assertOnDayWithGrade($calendar, $key, $date, LitGrade::MEMORIAL);
        if (null !== $raised) {
            self::assertSame(LitGrade::MEMORIAL->value, $calendar['events'][$raised]['grade'] ?? null, $raised);
        }
        $name = (string) ( $calendar['events'][$key]['name'] ?? $key );
        self::assertNoMessageWith($calendar, $name, 'optional memorials');
    }

    /**
     * A celebration already suppressed this year, St Francis of Paola (in the Octave of Easter), moved to a day whose
     * memorials the layer reduces, 21 May, is brought back there, as when the memorials were reduced at once.
     */
    public function testASuppressedCelebrationIsMovedOntoMemorialsTheLayerReduces(): void
    {
        $calendar = $this->calendar('nation/CA');

        self::assertOnDayWithGrade($calendar, 'StFrancisPaola', '2027-05-21', LitGrade::MEMORIAL_OPT);
        self::assertOnDayWithGrade($calendar, 'StChristopherMagallanes', '2027-05-21', LitGrade::MEMORIAL_OPT);
        self::assertOnDayWithGrade($calendar, 'TestMemMay21', '2027-05-21', LitGrade::MEMORIAL_OPT);
    }

    /**
     * An obligatory memorial moved to a day whose memorials the layer reduces is reduced with them, whether the move
     * comes before the grade rows (St Agatha to 12 May) or after them (St John Baptist de La Salle to 6 October).
     *
     * @return array<string,array{string,string,list<string>}>
     */
    public static function obligatoryMoveCases(): array
    {
        return [
            'move first' => ['StAgatha', '2027-05-12', ['StsNereusAchilleus', 'StPancras']],
            'move last'  => ['StJohnBaptistDeLaSalle', '2027-10-06', ['StBruno', 'BlMarieRoseDurocher']],
        ];
    }

    /**
     * @param list<string> $raised
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('obligatoryMoveCases')]
    public function testAnObligatoryMemorialMovedOntoMemorialsTheLayerReducesIsReducedWithThem(string $key, string $date, array $raised): void
    {
        $calendar = $this->calendar('nation/CA');

        self::assertOnDayWithGrade($calendar, $key, $date, LitGrade::MEMORIAL_OPT);
        foreach ($raised as $raisedKey) {
            self::assertOnDayWithGrade($calendar, $raisedKey, $date, LitGrade::MEMORIAL_OPT);
        }
        $name  = (string) ( $calendar['events'][$key]['name'] ?? $key );
        $found = array_filter($calendar['messages'], static fn (string $m): bool => str_contains($m, $name) && str_contains($m, 'optional memorials'));
        self::assertCount(1, $found);
    }

    /**
     * A row refused on a day whose memorials the layer reduces is not applied again when a later row has decided about
     * the same celebration: the optional memorial created on 26 November stays there, not on 23 November.
     */
    public function testALaterRowOnTheSameCelebrationKeepsItsPlace(): void
    {
        $calendar = $this->calendar('nation/CA');

        self::assertOnDayWithGrade($calendar, 'TestOptNov23', '2027-11-26', LitGrade::MEMORIAL_OPT);
        self::assertNotContains('TestOptNov23', $calendar['days']['2027-11-23'] ?? []);
    }

    /**
     * A celebration of the General Roman Calendar, St Camillus de Lellis (14 July), created on a day whose memorials the
     * layer reduces, 5 August, is moved there as though it had never been refused: it is neither suppressed nor
     * reinstated.
     */
    public function testACelebrationCreatedAgainIsNeitherSuppressedNorReinstated(): void
    {
        $calendar = $this->calendar('nation/CA');

        self::assertOnDayWithGrade($calendar, 'StCamillusDeLellis', '2027-08-05', LitGrade::MEMORIAL_OPT);
        self::assertNotContains('StCamillusDeLellis', $calendar['suppressed']);
        self::assertNotContains('StCamillusDeLellis', $calendar['reinstated']);
        self::assertNoMessageWith($calendar, 'Test StCamillusDeLellis', 'not kept');
    }

    /**
     * An optional memorial that a wider region refuses on a day whose memorials its grade rows made obligatory is added
     * when the nation lowers them again, though no memorials of that day are then left to reduce.
     */
    public function testAnOptionalMemorialIsAddedWhenLaterRowsLowerTheMemorialsOfItsDay(): void
    {
        $calendar = $this->calendar('nation/CA');

        self::assertOnDayWithGrade($calendar, 'TestOptSep17', '2027-09-17', LitGrade::MEMORIAL_OPT);
        self::assertOnDayWithGrade($calendar, 'StRobertBellarmine', '2027-09-17', LitGrade::MEMORIAL_OPT);
        self::assertOnDayWithGrade($calendar, 'StHildegardBingen', '2027-09-17', LitGrade::MEMORIAL_OPT);
        self::assertNoMessageWith($calendar, 'Test TestOptSep17', 'not added');
    }

    /**
     * A row refused while a later row of the layer acts on the same celebration is not postponed past that row: the
     * optional memorial a later row creates on 10 June stays there, though the day first asked for, 9 June, is freed
     * of St Ephrem afterwards and its new memorials are reduced.
     */
    public function testARefusedRowIsNotPostponedPastALaterRowOnTheSameCelebration(): void
    {
        $calendar = $this->calendar('nation/CA');

        self::assertOnDayWithGrade($calendar, 'TestOptJun9', '2027-06-10', LitGrade::MEMORIAL_OPT);
        self::assertNotContains('TestOptJun9', $calendar['days']['2027-06-09'] ?? []);
    }

    /**
     * A row moving a memorial to the day it already has leaves it there: it does not count as its own obstacle.
     */
    public function testAMoveToTheDayACelebrationAlreadyHasLeavesItThere(): void
    {
        $calendar = $this->calendar('nation/CA');

        self::assertOnDayWithGrade($calendar, 'StJohnChrysostom', '2027-09-13', LitGrade::MEMORIAL);
        self::assertNoMessageWith($calendar, "'StJohnChrysostom'", 'could not take place');
    }

    /**
     * Two obligatory memorials moved to the same day are both kept there, and reduced to optional memorials, whichever
     * row comes first.
     *
     * @return array<string,array{string,list<string>}>
     */
    public static function coincidingMoveCases(): array
    {
        return [
            'St Justin first'   => ['2027-06-08', ['StJustinMartyr', 'StsCharlesLwanga']],
            'St Irenaeus first' => ['2027-06-14', ['StIrenaeus', 'StBarnabasAp']],
        ];
    }

    /**
     * @param list<string> $moved
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('coincidingMoveCases')]
    public function testObligatoryMemorialsMovedToTheSameDayAreBothReduced(string $date, array $moved): void
    {
        $calendar = $this->calendar('nation/CA');

        foreach ($moved as $key) {
            self::assertOnDayWithGrade($calendar, $key, $date, LitGrade::MEMORIAL_OPT);
            self::assertNoMessageWith($calendar, "'{$key}'", 'could not take place');
        }
    }

    /**
     * A grade row on an optional memorial refused for memorials the layer then reduces does not drop the refusal: the
     * memorial is added, whether the row comes after the row that creates it or before. A row after it is applied once
     * it is added, before the memorials of its day are reduced, and says nothing about a celebration not found: raised
     * to a Feast it stays one, raised to a memorial it is reduced with the others.
     *
     * @return array<string,array{string,string,string,LitGrade,list<string>,bool}>
     */
    public static function propertyRowCases(): array
    {
        return [
            'national, raised to a Feast after' => ['nation/CA', 'TestOptJan20', '2027-01-20', LitGrade::FEAST, [], true],
            'national, before and raised after' => ['nation/CA', 'TestOptApr23', '2027-04-23', LitGrade::MEMORIAL_OPT, ['StGeorge', 'StAdalbert'], false],
            // A diocesan grade row names the bare key, never the diocese's own: the refusal is kept, and the row still finds nothing
            'diocesan, grade row after'         => ['diocese/' . self::DIOCESE, self::DIOCESE . '_TestOptMay25', '2027-05-25', LitGrade::MEMORIAL_OPT, [], false],
        ];
    }

    /**
     * @param list<string> $reducedBeside The memorials of the day, reduced beside it.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('propertyRowCases')]
    public function testAGradeRowOnARefusedOptionalMemorialIsAppliedOnceItIsAdded(string $path, string $key, string $date, LitGrade $grade, array $reducedBeside, bool $rowAfterOnly): void
    {
        $calendar = $this->calendar($path);

        self::assertOnDayWithGrade($calendar, $key, $date, $grade);
        foreach ($reducedBeside as $memorial) {
            self::assertOnDayWithGrade($calendar, $memorial, $date, LitGrade::MEMORIAL_OPT);
        }
        if ($rowAfterOnly) {
            self::assertNoMessageWith($calendar, $key, 'the celebration was not found');
        }
    }

    /**
     * A diocesan celebration created again on another day, as an optional memorial, leaves its first day free: an
     * optional memorial created there later is added.
     */
    public function testADiocesanCelebrationCreatedAgainLeavesItsFirstDayFree(): void
    {
        $calendar = $this->calendar('diocese/' . self::DIOCESE);

        self::assertOnDayWithGrade($calendar, self::DIOCESE . '_TestMemJun17', '2027-06-18', LitGrade::MEMORIAL_OPT);
        self::assertOnDayWithGrade($calendar, self::DIOCESE . '_TestOptJun17', '2027-06-17', LitGrade::MEMORIAL_OPT);
    }
}
