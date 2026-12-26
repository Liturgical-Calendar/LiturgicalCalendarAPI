<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Enum\MessageKind;
use LiturgicalCalendar\Api\Enum\Rite;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use LiturgicalCalendar\Api\Http\Logs\LoggerFactory;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Tests\Support\GoldenMaster;
use LiturgicalCalendar\Tests\Support\ShadowProjectRootTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Every message of a `/calendar` response says what kind of message it is (#1303), and the kind is the one its family
 * of messages has in the design's table.
 *
 * The calendars are built from a shadow copy of the project root with an empty `i18n/` folder, so every message is its
 * English msgid whatever the locale of the calendar, and the families can be told apart by their wording. The shadow
 * data is the real data, except that the Archdiocese of Boston has, in 2030 only, a mobile celebration whose `strtotime`
 * is not a date expression.
 */
#[CoversClass(CalendarHandler::class)]
final class CalendarMessageKindsTest extends AbstractHandlerTestCase
{
    use ShadowProjectRootTrait;

    private static string $root = '';

    private static string $realRoot = '';

    /**
     * Calendars outside the golden-master matrix, for the kinds that no calendar of the matrix gives: the Conversion of
     * St Paul reinstated in the Year of St Paul, and a Chrism Mass on another day than Holy Thursday.
     *
     * @var array<string,array{pathParams:array<int,string>,uri:string}>
     */
    private const MORE_CALENDARS = [
        'general-2009'                => ['pathParams' => ['2009'], 'uri' => '/calendar/2009?year_type=CIVIL'],
        'general-2025-chrism-tuesday' => ['pathParams' => ['2025'], 'uri' => '/calendar/2025?year_type=CIVIL&chrism_mass=HOLY_TUESDAY'],
    ];

    /** @var array<string,list<array<string,mixed>>> The messages of each calendar of the matrix, by label. */
    private static array $matrixMessages = [];

    /**
     * The families of the messages, in the order they are tried: the first pattern a message matches gives its kind.
     * A message that says what finally happens to a celebration has that kind: "would have been transferred …,
     * however it is suppressed" is a suppression, so the suppressions come before the transfers.
     *
     * @var list<array{0:string,1:MessageKind}>
     */
    private const FAMILIES = [
        ['/has not been reinstated/', MessageKind::SUPPRESSED],
        ['/would have been suppressed .* has been reinstated|it has been reinstated\./', MessageKind::REINSTATED],
        [
            '/could not be applied to the year|was not added to the calendar|but this could not take place|but cannot be applied in the year'
                . '|but the celebration is superseded on its day/',
            MessageKind::NOT_APPLIED
        ],
        [
            '/^Cannot create|tried to declare a new liturgical event|tried to modify the liturgical event|The override had no effect'
                . '|was skipped because a liturgical event with the same key|Could not find a sanctorale data file|could not be derived from the diocese ID'
                . '|does not agree with the calendars of its members|but has no calendar|has no translation in the locale'
                . '|We should be creating a new liturgical event|Could not interpret the \'strtotime\'|a patronage does not lower a celebration/',
            MessageKind::DATA_ISSUE
        ],
        ['/holy days of obligation differ|could not be calculated with its own settings|instead of Holy Thursday, as set by the calendar/', MessageKind::SETTINGS],
        ['/^The sanctorale for the year \d+ was taken from|In 2012, Pope Benedict XVI gave faculty/', MessageKind::INFO],
        ['/The name of .* has been changed to|has been declared a Doctor of the Church/', MessageKind::RENAMED],
        ['/The grade of .* has been changed to|has been raised to the rank of|has been lowered to the rank of|rank reduced to Commemoration/', MessageKind::GRADE_CHANGED],
        ['/it has been anticipated by one day/', MessageKind::MOVED],
        // The exemption for Italy keeps the Immaculate Conception on the Second Sunday of Advent, which gives way to it
        ['/viene fatta deroga alla regola del trasferimento/', MessageKind::SUPPRESSED],
        ['/the Bishops\' Conference or the diocesan Bishop determines which/', MessageKind::COINCIDING],
        [
            '/superseded by|suppressed by|is suppressed as a guard|is omitted in the year|omitted this year|is not kept on .* either|is replaced by/',
            MessageKind::SUPPRESSED
        ],
        ['/coincides with|are both of precept/', MessageKind::COINCIDING],
        ['/transferred|has been moved|anticipated|rather than on the Sunday after Christmas/', MessageKind::MOVED],
        ['/has been added on/', MessageKind::ADDED],
    ];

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

        self::$realRoot = Router::$apiFilePath;
        self::$root     = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'litcal-message-kinds-' . bin2hex(random_bytes(6));
        self::copyTree(self::$realRoot . 'jsondata', self::$root . DIRECTORY_SEPARATOR . 'jsondata');
        // No catalogues: every message is its English msgid
        mkdir(self::$root . DIRECTORY_SEPARATOR . 'i18n');
        Router::$apiFilePath = self::$root . DIRECTORY_SEPARATOR;

        $file     = strtr(JsonData::DIOCESAN_CALENDAR_FILE->path(), [
            '{nation}'       => 'US',
            '{diocese}'      => 'boston_us',
            '{diocese_name}' => 'Archdiocese of Boston (Massachusetts)'
        ]);
        $calendar = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($calendar) || !is_array($calendar['litcal'] ?? null)) {
            throw new \RuntimeException("No litcal in {$file}");
        }
        $calendar['litcal'][] = [
            'liturgical_event' => [
                'event_key' => 'TestBadStrtotime',
                'color'     => ['white'],
                'grade'     => 3,
                'common'    => ['Proper'],
                'strtotime' => 'not a date expression'
            ],
            'metadata'         => ['since_year' => 2030, 'until_year' => 2031]
        ];
        file_put_contents($file, json_encode($calendar, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        $i18nFile = dirname($file) . '/i18n/en_US.json';
        $i18n     = json_decode((string) file_get_contents($i18nFile), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($i18n)) {
            throw new \RuntimeException("No translations in {$i18nFile}");
        }
        $i18n['TestBadStrtotime'] = 'Test bad strtotime';
        file_put_contents($i18nFile, json_encode($i18n, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    public static function tearDownAfterClass(): void
    {
        Router::$apiFilePath = self::$realRoot;
        if (self::$root !== '') {
            self::removeTree(self::$root);
            self::$root = '';
        }
        self::$matrixMessages = [];
        parent::tearDownAfterClass();
    }

    /**
     * The calendar's response, built here and now: localhost never reads or writes the engine cache.
     *
     * @param array<int,string> $pathParams
     * @param array<string,string> $headers
     */
    private function respond(array $pathParams, string $uri, array $headers, Rite $rite = Rite::ROMAN): string
    {
        $serverAddress          = $_SERVER['SERVER_ADDR'] ?? null;
        $_SERVER['SERVER_ADDR'] = '127.0.0.1';
        try {
            $handler = new CalendarHandler($pathParams, $rite);
            $handler->setAllowedReturnTypes([ReturnTypeParam::JSON, ReturnTypeParam::YAML]);
            $response = $handler->handle($this->requestFor('GET', $uri, $headers));
        } finally {
            if (null === $serverAddress) {
                unset($_SERVER['SERVER_ADDR']);
            } else {
                $_SERVER['SERVER_ADDR'] = $serverAddress;
            }
        }
        $body = (string) $response->getBody();
        self::assertSame(200, $response->getStatusCode(), $body);
        return $body;
    }

    /**
     * @param array<int,string> $pathParams
     * @return list<array<string,mixed>>
     */
    private function messages(array $pathParams, string $uri, Rite $rite = Rite::ROMAN): array
    {
        // The Ambrosian rite has no English: its calendar is asked for in Italian, and is in English all the same
        $language = Rite::AMBROSIAN === $rite ? 'it' : 'en';
        $body     = json_decode($this->respond($pathParams, $uri, ['Accept' => 'application/json', 'Accept-Language' => $language], $rite), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertIsArray($body['messages'] ?? null);
        $messages = [];
        foreach ($body['messages'] as $message) {
            self::assertIsArray($message, 'A message is an object: ' . var_export($message, true));
            self::assertIsString($message['text'] ?? null);
            self::assertIsString($message['kind'] ?? null);
            self::assertIsArray($message['event_keys'] ?? null);
            $messages[] = $message;
        }
        return $messages;
    }

    /** @return list<array<string,mixed>> */
    private function matrixMessages(string $label): array
    {
        if (false === array_key_exists($label, self::$matrixMessages)) {
            $case = self::MORE_CALENDARS[$label] ?? array_find(GoldenMaster::MATRIX, static fn (array $c): bool => $c['label'] === $label);
            self::assertIsArray($case);
            self::$matrixMessages[$label] = $this->messages($case['pathParams'], $case['uri'], $case['rite'] ?? Rite::ROMAN);
        }
        return self::$matrixMessages[$label];
    }

    /** @return array<string,array{0:string}> */
    public static function matrixProvider(): array
    {
        $cases = [];
        foreach (GoldenMaster::MATRIX as $case) {
            $cases[$case['label']] = [$case['label']];
        }
        foreach (array_keys(self::MORE_CALENDARS) as $label) {
            $cases[$label] = [$label];
        }
        return $cases;
    }

    #[DataProvider('matrixProvider')]
    public function testEveryMessageOfTheMatrixHasTheKindOfItsFamily(string $label): void
    {
        $messages = $this->matrixMessages($label);
        self::assertNotSame([], $messages, $label);
        foreach ($messages as $message) {
            self::assertIsString($message['text']);
            $text   = strip_tags($message['text']);
            $family = array_find(self::FAMILIES, static fn (array $f): bool => 1 === preg_match($f[0], $text));
            self::assertIsArray($family, "{$label}: a message of no known family: {$text}");
            self::assertSame($family[1]->value, $message['kind'], "{$label}: {$text}");
        }
    }

    /**
     * Every message about a celebration names it (#1303): only settings, info and data-issue messages may name none.
     * Whether each key can be found is checked over a sample, by {@see CalendarMessageEventKeysTest}.
     */
    #[DataProvider('matrixProvider')]
    public function testEveryMessageOfTheMatrixNamesItsCelebrations(string $label): void
    {
        $exempt = [MessageKind::SETTINGS->value, MessageKind::INFO->value, MessageKind::DATA_ISSUE->value];
        foreach ($this->matrixMessages($label) as $message) {
            if (in_array($message['kind'], $exempt, true)) {
                continue;
            }
            self::assertIsString($message['text']);
            self::assertNotSame([], $message['event_keys'], "{$label}: " . strip_tags($message['text']));
        }
    }

    public function testEveryKindAppearsInTheCalendarsChecked(): void
    {
        $kinds = [];
        foreach (array_keys(self::matrixProvider()) as $label) {
            foreach ($this->matrixMessages($label) as $message) {
                self::assertIsString($message['kind']);
                $kinds[$message['kind']] = true;
            }
        }
        self::assertSame([], array_values(array_diff(MessageKind::values(), array_keys($kinds))), 'Kinds that no calendar checked gives');
    }

    public function testAnInvalidStrtotimeIsADataIssue(): void
    {
        $messages = array_values(array_filter(
            $this->messages(['diocese', 'boston_us', '2030'], '/calendar/diocese/boston_us/2030?year_type=CIVIL'),
            static fn (array $m): bool => is_string($m['text']) && str_contains($m['text'], 'not a date expression')
        ));
        self::assertCount(1, $messages);
        self::assertSame(MessageKind::DATA_ISSUE->value, $messages[0]['kind']);
        self::assertIsString($messages[0]['text']);
        self::assertStringContainsString('Test bad strtotime', $messages[0]['text']);
        // A data issue names the key the bad row declares
        self::assertSame(['TestBadStrtotime'], $messages[0]['event_keys']);
    }

    public function testALiturgicalYearKeepsEachMessageOnce(): void
    {
        $seen = [];
        foreach ($this->matrixMessages('general-2025-litur') as $message) {
            self::assertIsString($message['text']);
            $date = $message['date'] ?? '';
            self::assertIsString($date);
            $id = $date . ' ' . $message['text'];
            self::assertArrayNotHasKey($id, $seen, 'Given twice: ' . $id);
            $seen[$id] = true;
        }
    }

    public function testYamlMessagesEqualJsonMessages(): void
    {
        $json = json_decode($this->respond(['2025'], '/calendar/2025', ['Accept' => 'application/json', 'Accept-Language' => 'en']), true, 512, JSON_THROW_ON_ERROR);
        $yaml = yaml_parse($this->respond(['2025'], '/calendar/2025', ['Accept' => 'application/yaml', 'Accept-Language' => 'en']));
        self::assertIsArray($json);
        self::assertIsArray($yaml);
        self::assertNotSame([], $json['messages']);
        self::assertSame($json['messages'], $yaml['messages']);
    }
}
