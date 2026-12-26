<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Enum\MessageKind;
use LiturgicalCalendar\Api\Enum\Rite;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Handlers\EventsHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Every message of a `/calendar` response names the celebrations it is about in `event_keys` (#1303): the celebration
 * the message is about first, then the one that causes it, each by a key a client can find, in the calendar's `litcal`
 * or, for a celebration that is not in the calendar, in `/events`.
 *
 * The calendars are built from the real project root, translations included.
 */
#[CoversClass(CalendarHandler::class)]
final class CalendarMessageEventKeysTest extends AbstractHandlerTestCase
{
    /**
     * The calendars whose keys are checked, with the `/events` paths their keys are looked up in when they are not in
     * the calendar.
     *
     * @var array<string,array{pathParams:array<int,string>,uri:string,rite?:Rite,events:list<array<int,string>>}>
     */
    private const CALENDARS = [
        'general-2025'        => ['pathParams' => ['2025'], 'uri' => '/calendar/2025?year_type=CIVIL', 'events' => [[]]],
        'general-2025-litur'  => ['pathParams' => ['2025'], 'uri' => '/calendar/2025?year_type=LITURGICAL', 'events' => [[]]],
        'nation-IT-2025'      => ['pathParams' => ['nation', 'IT', '2025'], 'uri' => '/calendar/nation/IT/2025', 'events' => [['nation', 'IT']]],
        'diocese-boston-2025' => [
            'pathParams' => ['diocese', 'boston_us', '2025'],
            'uri'        => '/calendar/diocese/boston_us/2025',
            'events'     => [['diocese', 'boston_us']]
        ],
        // Its Saturday memorials of Our Lady are superseded by the diocese's own celebrations
        'diocese-romamo-2023' => [
            'pathParams' => ['diocese', 'romamo_it', '2023'],
            'uri'        => '/calendar/diocese/romamo_it/2023',
            'events'     => [['diocese', 'romamo_it']]
        ],
        'group-it-lazio-2025' => ['pathParams' => ['group', 'it-lazio', '2025'], 'uri' => '/calendar/group/it-lazio/2025', 'events' => []],
        'ambrosian-2025'      => [
            'pathParams' => ['2025'],
            'uri'        => '/calendar/ambrosian/2025?year_type=LITURGICAL',
            'rite'       => Rite::AMBROSIAN,
            'events'     => [[]]
        ],
    ];

    /**
     * The keys of the generated days, which are not in `/events` and leave `litcal` when a celebration supersedes
     * them; a message about one still names its key (the design's first exception). Each pattern admits only the
     * keys the code that builds them can produce: the English weekday names Monday to Saturday (a Sunday is never a
     * weekday), and the numbers in the ranges the calendar allows.
     *
     * Roman (`CalendarHandler`, the shapes `FerialEventNameGenerator::generateName()` recognises): Advent weeks 1-3
     * before 17 December and the days 17-24 December; the Octave days 29-31 December (26-28 are saints' feasts);
     * 2-7 January before an Epiphany on 8 January at the latest; 7-12 January after Epiphany, or the weekday when
     * Epiphany is on the Sunday between 2 and 8 January; the Lenten weeks 1-5; the Easter weeks 2-7 (the Octave has
     * keys of its own); the weeks of Ordinary Time 1-34; and the Saturday memorial of Our Lady (`SatMemBVM{n}`,
     * `CalendarHandler::calculateSaturdayMemorialBVM()`), numbered through the Saturdays of a year, 1-53.
     *
     * Ambrosian (`AmbrosianTemporale`): Advent ferie as `AdventWeekday{mmdd}`, from the Monday after Advent I (13-19
     * November) to 24 December; Christmas ferie as `ChristmasWeekday{mmdd}`, 26-31 December and 2 January up to the
     * day before the Baptism of the Lord, so 12 January at the latest (the Baptism is the Sunday after 6 January, and
     * on 13 January, when it falls then, that day is the Baptism itself, not a feria); the numbered Sundays (`synthesizeSunday()`) and their weeks,
     * after Epiphany (Sundays 2-9, weeks 2-10), after Pentecost (Sundays 1-16, weeks 1-17), after the Martyrdom (1-7)
     * and after the Dedication (Sundays 1-3, weeks 1-4); the Lenten weeks 1-6 (the sixth is the Settimana autentica);
     * and the Easter weeks 2-7.
     *
     * @var list<string>
     */
    private const GENERATED_DAYS = [
        // Roman
        '/^AdventWeekdayDec(1[7-9]|2[0-4])$/',
        '/^AdventWeekday[1-3](Monday|Tuesday|Wednesday|Thursday|Friday|Saturday)$/',
        '/^ChristmasWeekdayDec(29|3[01])$/',
        '/^ChristmasWeekdayJan[2-7]$/',
        '/^DayAfterEpiphanyJan([7-9]|1[0-2])$/',
        '/^DayAfterEpiphany(Monday|Tuesday|Wednesday|Thursday|Friday|Saturday)$/',
        '/^(Thursday|Friday|Saturday)AfterAshWednesday$/',
        '/^LentWeekday[1-5](Monday|Tuesday|Wednesday|Thursday|Friday|Saturday)$/',
        '/^(Mon|Tue|Wed|Thu|Fri|Sat)OctaveEaster$/',
        '/^EasterWeekday[2-7](Monday|Tuesday|Wednesday|Thursday|Friday|Saturday)$/',
        '/^OrdWeekday([1-9]|[12]\d|3[0-4])(Monday|Tuesday|Wednesday|Thursday|Friday|Saturday)$/',
        '/^(Mon|Tue|Wed)HolyWeek$/',
        '/^SatMemBVM([1-9]|[1-4]\d|5[0-3])$/',
        // Ambrosian
        '/^AdventWeekday(11(1[3-9]|2\d|30)|12([01]\d|2[0-4]))$/',
        '/^ChristmasWeekday(122[6-9]|123[01]|010[2-9]|011[0-2])$/',
        '/^AfterEpiphany[2-9]$/',
        '/^AfterEpiphanyWeekday([2-9]|10)(Monday|Tuesday|Wednesday|Thursday|Friday|Saturday)$/',
        '/^AfterPentecost([1-9]|1[0-6])$/',
        '/^AfterPentecostWeekday([1-9]|1[0-7])(Monday|Tuesday|Wednesday|Thursday|Friday|Saturday)$/',
        '/^AfterPentecostMartyrdom[1-7]$/',
        '/^AfterPentecostMartyrdomWeekday[1-7](Monday|Tuesday|Wednesday|Thursday|Friday|Saturday)$/',
        '/^AfterPentecostDedication[1-3]$/',
        '/^AfterPentecostDedicationWeekday[1-4](Monday|Tuesday|Wednesday|Thursday|Friday|Saturday)$/',
        '/^LentWeekday[1-6](Monday|Tuesday|Wednesday|Thursday|Friday|Saturday)$/',
        '/^EasterWeekday[2-7](Monday|Tuesday|Wednesday|Thursday|Friday|Saturday)$/',
    ];

    /** @var array<string,array<string,mixed>> */
    private static array $bodies = [];

    public static function tearDownAfterClass(): void
    {
        self::$bodies = [];
        parent::tearDownAfterClass();
    }

    protected function tearDown(): void
    {
        // EventsHandler::setLocale() sets the process locale (see EventsHandlerRiteRoutingTest::tearDown())
        setlocale(LC_ALL, 'C');
        parent::tearDown();
    }

    /**
     * The decoded response of a calendar, built here and now: localhost never reads or writes the engine cache.
     *
     * @param array<int,string> $pathParams
     * @return array<string,mixed>
     */
    private function calendar(array $pathParams, string $uri, string $language, Rite $rite = Rite::ROMAN): array
    {
        $id = $rite->value . ' ' . $uri . ' ' . $language;
        if (array_key_exists($id, self::$bodies)) {
            return self::$bodies[$id];
        }
        $serverAddress          = $_SERVER['SERVER_ADDR'] ?? null;
        $_SERVER['SERVER_ADDR'] = '127.0.0.1';
        try {
            parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
            $handler = new CalendarHandler($pathParams, $rite);
            $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
            $response = $handler->handle(
                $this->requestFor('GET', $uri, ['Accept' => 'application/json', 'Accept-Language' => $language])->withQueryParams($query)
            );
        } finally {
            if (null === $serverAddress) {
                unset($_SERVER['SERVER_ADDR']);
            } else {
                $_SERVER['SERVER_ADDR'] = $serverAddress;
            }
        }
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $body = $this->decodeJsonBody($response);
        self::assertIsArray($body['litcal'] ?? null);
        self::assertIsArray($body['messages'] ?? null);
        return self::$bodies[$id] = $body;
    }

    /**
     * @param array<string,mixed> $body
     * @return list<array{text:string,kind:string,date:?string,event_keys:list<string>}>
     */
    private static function messages(array $body): array
    {
        self::assertIsArray($body['messages']);
        $messages = [];
        foreach ($body['messages'] as $message) {
            self::assertIsArray($message);
            self::assertIsString($message['text'] ?? null);
            self::assertIsString($message['kind'] ?? null);
            self::assertIsArray($message['event_keys'] ?? null);
            $keys = array_values(array_filter($message['event_keys'], 'is_string'));
            self::assertCount(count($message['event_keys']), $keys, 'Every key is a string');
            $date = $message['date'] ?? null;
            self::assertTrue(null === $date || is_string($date));
            $messages[] = ['text' => strip_tags($message['text']), 'kind' => $message['kind'], 'date' => $date, 'event_keys' => $keys];
        }
        return $messages;
    }

    /**
     * @param array<string,mixed> $body
     * @return array<string,true>
     */
    private static function litcalKeys(array $body): array
    {
        self::assertIsArray($body['litcal']);
        $keys = [];
        foreach ($body['litcal'] as $event) {
            self::assertIsArray($event);
            self::assertIsString($event['event_key'] ?? null);
            $keys[$event['event_key']] = true;
        }
        return $keys;
    }

    /**
     * The keys of `/events` for a path.
     *
     * @param array<int,string> $pathParams
     * @return array<string,true>
     */
    private function eventsKeys(array $pathParams, Rite $rite): array
    {
        $handler  = new EventsHandler($pathParams, $rite);
        $uri      = '/events' . ( Rite::AMBROSIAN === $rite ? '/ambrosian' : '' ) . ( [] === $pathParams ? '' : '/' . implode('/', $pathParams) );
        $response = $handler->handle($this->requestFor('GET', $uri, ['Accept-Language' => Rite::AMBROSIAN === $rite ? 'it' : 'en']));
        self::assertSame(200, $response->getStatusCode(), $uri);
        $body = $this->decodeJsonBody($response);
        self::assertIsArray($body['litcal_events'] ?? null, $uri);
        $keys = [];
        foreach ($body['litcal_events'] as $event) {
            self::assertIsArray($event);
            self::assertIsString($event['event_key'] ?? null);
            $keys[$event['event_key']] = true;
        }
        return $keys;
    }

    /** @return array<string,array{0:string}> */
    public static function calendarProvider(): array
    {
        $cases = [];
        foreach (array_keys(self::CALENDARS) as $label) {
            $cases[$label] = [$label];
        }
        return $cases;
    }

    #[DataProvider('calendarProvider')]
    public function testEveryKeyCanBeFound(string $label): void
    {
        $case = self::CALENDARS[$label];
        $rite = $case['rite'] ?? Rite::ROMAN;
        $body = $this->calendar($case['pathParams'], $case['uri'], Rite::AMBROSIAN === $rite ? 'it' : 'en', $rite);

        $eventsPaths = $case['events'];
        $prefixes    = [];
        if ('group' === $case['pathParams'][0]) {
            $file = strtr(JsonData::DIOCESAN_GROUP_FILE->path(), ['{group_id}' => $case['pathParams'][1]]);
            $data = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            self::assertIsArray($data);
            self::assertIsString($data['nation'] ?? null);
            self::assertIsArray($data['dioceses'] ?? null);
            $eventsPaths[] = ['nation', $data['nation']];
            foreach ($data['dioceses'] as $dioceseId) {
                self::assertIsString($dioceseId);
                $eventsPaths[] = ['diocese', $dioceseId];
                $prefixes[]    = $dioceseId . '_';
            }
        }

        $known = self::litcalKeys($body);
        foreach ($eventsPaths as $path) {
            $known += $this->eventsKeys($path, $rite);
        }

        $messages = self::messages($body);
        self::assertNotSame([], $messages, $label);
        $lost = [];
        foreach ($messages as $message) {
            if (MessageKind::DATA_ISSUE->value === $message['kind']) {
                continue;
            }
            if ([] === $message['event_keys']) {
                if (MessageKind::SETTINGS->value !== $message['kind'] && MessageKind::INFO->value !== $message['kind']) {
                    $lost[] = "no keys ({$message['kind']}): {$message['text']}";
                }
                continue;
            }
            foreach ($message['event_keys'] as $key) {
                $bare = $key;
                foreach ($prefixes as $prefix) {
                    if (str_starts_with($key, $prefix)) {
                        $bare = substr($key, strlen($prefix));
                        break;
                    }
                }
                if (isset($known[$key]) || isset($known[$bare]) || array_any(self::GENERATED_DAYS, static fn (string $pattern): bool => 1 === preg_match($pattern, $key))) {
                    continue;
                }
                $lost[] = "{$key} ({$message['kind']}): {$message['text']}";
            }
        }
        self::assertSame([], $lost, "{$label}: keys a client cannot find");
    }

    /**
     * @param list<array{text:string,kind:string,date:?string,event_keys:list<string>}> $messages
     * @return array{text:string,kind:string,date:?string,event_keys:list<string>}
     */
    private static function theMessageWith(array $messages, string ...$needles): array
    {
        $found = array_values(array_filter(
            $messages,
            static fn (array $m): bool => array_all($needles, static fn (string $needle): bool => str_contains($m['text'], $needle))
        ));
        self::assertCount(1, $found, 'One message contains all of: ' . implode(' | ', $needles));
        return $found[0];
    }

    /**
     * The date of an entry of `litcal`.
     *
     * @param array<string,mixed> $body
     */
    private static function dateOf(array $body, string $key): string
    {
        self::assertIsArray($body['litcal']);
        $found = array_find($body['litcal'], static fn (mixed $e): bool => is_array($e) && ( $e['event_key'] ?? null ) === $key);
        self::assertIsArray($found, $key);
        self::assertIsString($found['date']);
        return $found['date'];
    }

    public function testATransferNamesTheCelebrationThenWhatItMakesRoomFor(): void
    {
        $body    = $this->calendar(['2023'], '/calendar/2023?year_type=CIVIL', 'en');
        $message = self::theMessageWith(self::messages($body), 'Joseph', 'transferred');

        self::assertSame(MessageKind::MOVED->value, $message['kind']);
        self::assertSame(['StJoseph', 'Lent4'], $message['event_keys']);
        self::assertSame('2023-03-20T00:00:00+00:00', $message['date']);
        self::assertSame('2023-03-19T00:00:00+00:00', self::dateOf($body, 'Lent4'));
    }

    public function testASupersededSundayNamesItselfThenTheFeast(): void
    {
        $body    = $this->calendar(['2023'], '/calendar/2023?year_type=CIVIL', 'en');
        $message = self::theMessageWith(self::messages($body), 'Eighteenth Sunday', 'Transfiguration');

        self::assertSame(MessageKind::SUPPRESSED->value, $message['kind']);
        self::assertSame(['OrdSunday18', 'Transfiguration'], $message['event_keys']);
        self::assertSame('2023-08-06T00:00:00+00:00', $message['date']);
    }

    public function testTheHolyFamilyOnDecember30IsDatedThatDay(): void
    {
        // Christmas 2022 is a Sunday, so the Holy Family is kept on 30 December
        $body    = $this->calendar(['2022'], '/calendar/2022?year_type=CIVIL', 'en');
        $message = self::theMessageWith(self::messages($body), 'rather than on the Sunday after Christmas');

        self::assertSame(MessageKind::MOVED->value, $message['kind']);
        self::assertSame(['HolyFamily', 'Christmas'], $message['event_keys']);
        self::assertSame('2022-12-30T00:00:00+00:00', $message['date']);
    }

    /**
     * @param array<string,mixed> $body
     */
    private static function locale(array $body): string
    {
        $settings = $body['settings'] ?? null;
        self::assertIsArray($settings);
        self::assertIsString($settings['locale'] ?? null);
        return $settings['locale'];
    }

    /**
     * The kind, the keys and the date of each message, in order.
     *
     * @param array<string,mixed> $body
     * @return list<array{0:string,1:list<string>,2:?string}>
     */
    private static function shape(array $body): array
    {
        return array_map(static fn (array $m): array => [$m['kind'], $m['event_keys'], $m['date']], self::messages($body));
    }

    public function testKindKeysAndDateDoNotDependOnTheLocale(): void
    {
        // Canada is kept in English and in French, so the two requests really are in two languages
        $enBody = $this->calendar(['nation', 'CA', '2025'], '/calendar/nation/CA/2025', 'en');
        $frBody = $this->calendar(['nation', 'CA', '2025'], '/calendar/nation/CA/2025', 'fr');
        self::assertNotSame(self::locale($enBody), self::locale($frBody), 'The two calendars are in different languages');
        self::assertNotSame(array_column(self::messages($enBody), 'text'), array_column(self::messages($frBody), 'text'), 'The texts are translated');
        $en = self::shape($enBody);
        $fr = self::shape($frBody);

        self::assertNotSame([], $en);
        self::assertSame($en, $fr);
        self::assertNotSame([], array_filter($en, static fn (array $m): bool => [] !== $m[1]), 'Some message names a celebration');
    }
}
