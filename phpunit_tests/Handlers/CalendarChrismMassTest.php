<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\ChrismMass;
use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Enum\LitSchema;
use LiturgicalCalendar\Api\Enum\LitSeason;
use LiturgicalCalendar\Api\Enum\Rite;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use LiturgicalCalendar\Api\Http\Exception\ValidationException;
use LiturgicalCalendar\Api\Http\Logs\LoggerFactory;
use LiturgicalCalendar\Api\Models\Calendar\GroupMemberSettingsLayer;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Tests\Support\ShadowProjectRootTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ResponseInterface;
use Swaggest\JsonSchema\Schema;
use LiturgicalCalendar\Tests\Support\MessageTexts;

/**
 * The day of Holy Week on which the Chrism Mass is celebrated (`chrism_mass`, #1263).
 *
 * In 2026 Easter is on 5 April: Holy Thursday is 2 April, Wednesday 1 April, Tuesday 31 March, Monday 30 March.
 *
 * In a shadow copy of the project root, Italy keeps the Chrism Mass on Holy Tuesday; Rome overrides it with Holy
 * Wednesday (and had Holy Monday before 2026), Agrigento with Holy Thursday, and Sora follows the nation.
 */
#[CoversClass(CalendarHandler::class)]
#[CoversClass(ChrismMass::class)]
#[CoversClass(GroupMemberSettingsLayer::class)]
final class CalendarChrismMassTest extends AbstractHandlerTestCase
{
    use ShadowProjectRootTrait;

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

        self::$root          = self::createShadowProjectRoot(Router::$apiFilePath, 'litcal-chrism-mass');
        Router::$apiFilePath = self::$root . DIRECTORY_SEPARATOR;

        self::editCalendar(strtr(JsonData::NATIONAL_CALENDAR_FILE->path(), ['{nation}' => 'IT']), static function (array $calendar): array {
            $calendar['settings']['chrism_mass'] = 'HOLY_TUESDAY';
            return $calendar;
        });
        self::editCalendar(self::dioceseFile('romamo_it', 'Diocesi di Roma'), static function (array $calendar): array {
            $calendar['settings']         = ['chrism_mass' => 'HOLY_WEDNESDAY'];
            $calendar['settings_history'] = [['until_year' => 2026, 'chrism_mass' => 'HOLY_MONDAY']];
            return $calendar;
        });
        // Sora keeps its own day (Holy Wednesday): here it follows the nation
        self::editCalendar(self::dioceseFile('socaap_it', 'Diocesi di Sora - Cassino - Aquino - Pontecorvo'), static function (array $calendar): array {
            unset($calendar['settings'], $calendar['settings_history']);
            return $calendar;
        });
        self::editCalendar(self::dioceseFile('agrige_it', 'Arcidiocesi di Agrigento'), static function (array $calendar): array {
            $calendar['settings']['chrism_mass'] = 'HOLY_THURSDAY';
            return $calendar;
        });
    }

    private static function dioceseFile(string $id, string $name): string
    {
        return strtr(JsonData::DIOCESAN_CALENDAR_FILE->path(), ['{nation}' => 'IT', '{diocese}' => $id, '{diocese_name}' => $name]);
    }

    /**
     * @param callable(array<mixed>):array<mixed> $edit
     */
    private static function editCalendar(string $file, callable $edit): void
    {
        $calendar = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($calendar)) {
            throw new \RuntimeException("No calendar in {$file}");
        }
        file_put_contents($file, json_encode($edit($calendar), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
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
        // Router::isLocalhost() bypasses the engine cache, which hashes source data but not PHP.
        self::$savedServer      = $_SERVER;
        $_SERVER['SERVER_NAME'] = 'localhost';
    }

    protected function tearDown(): void
    {
        $_SERVER = self::$savedServer;
        parent::tearDown();
    }

    /**
     * @param list<string> $path
     * @param array<string,string> $query
     */
    private function respond(array $path, array $query = [], Rite $rite = Rite::ROMAN, ReturnTypeParam $returnType = ReturnTypeParam::JSON): ResponseInterface
    {
        $handler = new CalendarHandler($path, $rite);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON, ReturnTypeParam::XML]);
        $query  += ['return_type' => $returnType->value];
        $uri     = '/calendar/' . implode('/', $path) . '?' . http_build_query($query);
        $request = $this->requestFor('GET', $uri, ['Accept' => 'application/json'])->withQueryParams($query);
        return $handler->handle($request);
    }

    /**
     * @param list<string> $path
     * @param array<string,string> $query
     * @return array{settings:array<string,mixed>,days:array<string,list<string>>,events:array<string,array<string,mixed>>,messages:list<string>}
     */
    private function calendar(array $path, array $query = [], Rite $rite = Rite::ROMAN): array
    {
        $response = $this->respond($path, $query + ['year_type' => 'CIVIL'], $rite);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $body = $this->decodeJsonBody($response);
        self::assertIsArray($body['litcal'] ?? null);
        self::assertIsArray($body['settings'] ?? null);
        self::assertIsArray($body['messages'] ?? null);
        $days = $events = [];
        foreach ($body['litcal'] as $event) {
            self::assertIsArray($event);
            self::assertIsString($event['event_key']);
            self::assertIsString($event['date']);
            $events[$event['event_key']]           = $event;
            $days[substr($event['date'], 0, 10)][] = $event['event_key'];
        }
        return [
            'settings' => $body['settings'],
            'days'     => $days,
            'events'   => $events,
            'messages' => MessageTexts::of($body['messages'])
        ];
    }

    /**
     * The messages about the Chrism Mass of a calendar.
     *
     * @param array{events:array<string,array<string,mixed>>,messages:list<string>} $calendar
     * @return list<string>
     */
    private static function chrismMassMessages(array $calendar): array
    {
        $name = $calendar['events']['HolyThursChrism']['name'] ?? null;
        self::assertIsString($name);
        return array_values(array_filter($calendar['messages'], static fn (string $message): bool => str_contains($message, "'{$name}'")));
    }

    /**
     * The Chrism Mass is on its day beside the weekday of Holy Week, which keeps its own entry and rank, in Lent.
     *
     * @param array{days:array<string,list<string>>,events:array<string,array<string,mixed>>} $calendar
     */
    private static function assertChrismMassBeside(array $calendar, string $date, string $weekdayKey): void
    {
        self::assertSame($date, substr((string) ( $calendar['events']['HolyThursChrism']['date'] ?? '' ), 0, 10));
        self::assertSame([$weekdayKey, 'HolyThursChrism'], array_values(array_intersect($calendar['days'][$date] ?? [], [$weekdayKey, 'HolyThursChrism'])));
        self::assertSame($calendar['events']['HolyThursChrism']['grade'], $calendar['events'][$weekdayKey]['grade'], 'the weekday keeps its rank');
        self::assertSame(LitSeason::LENT->value, $calendar['events']['HolyThursChrism']['liturgical_season'] ?? null);
        self::assertSame(LitSeason::LENT->value, $calendar['events'][$weekdayKey]['liturgical_season'] ?? null);
        self::assertSame('2026-04-02', substr((string) ( $calendar['events']['HolyThurs']['date'] ?? '' ), 0, 10), 'the Evening Mass stays on Holy Thursday');
        // Moved, it is still the Mass of Holy Thursday: the same readings in every cycle, and no Vigil Mass.
        foreach (['liturgical_year', 'has_vigil_mass', 'has_vesper_i'] as $property) {
            self::assertArrayNotHasKey($property, $calendar['events']['HolyThursChrism'], "the moved Chrism Mass has no {$property}, as on Holy Thursday");
        }
    }

    public function testByDefaultTheChrismMassIsOnHolyThursday(): void
    {
        $calendar = $this->calendar(['2026'], ['locale' => 'en']);

        self::assertArrayNotHasKey('chrism_mass', $calendar['settings']);
        self::assertSame(['HolyThursChrism', 'HolyThurs'], $calendar['days']['2026-04-02']);
        self::assertSame(LitSeason::LENT->value, $calendar['events']['HolyThursChrism']['liturgical_season'] ?? null);
        self::assertSame([], self::chrismMassMessages($calendar));
    }

    /** @return array<string,array{string,string,string}> The setting, the day, the weekday of Holy Week. */
    public static function earlierDays(): array
    {
        return [
            'Holy Wednesday' => ['HOLY_WEDNESDAY', '2026-04-01', 'WedHolyWeek'],
            'Holy Tuesday'   => ['HOLY_TUESDAY', '2026-03-31', 'TueHolyWeek'],
            'Holy Monday'    => ['HOLY_MONDAY', '2026-03-30', 'MonHolyWeek']
        ];
    }

    #[DataProvider('earlierDays')]
    public function testTheRequestCanMoveTheChrismMassToAnEarlierDayOfHolyWeek(string $chrismMass, string $date, string $weekdayKey): void
    {
        $calendar = $this->calendar(['2026'], ['locale' => 'en', 'chrism_mass' => $chrismMass]);

        self::assertSame($chrismMass, $calendar['settings']['chrism_mass'] ?? null);
        self::assertChrismMassBeside($calendar, $date, $weekdayKey);
        self::assertSame(['HolyThurs'], $calendar['days']['2026-04-02']);
        self::assertSame('The Chrism Mass', $calendar['events']['HolyThursChrism']['name'], 'the name is unchanged');

        $messages = self::chrismMassMessages($calendar);
        self::assertCount(1, $messages);
        self::assertStringContainsString($calendar['events'][$weekdayKey]['name'], $messages[0]);
        self::assertStringContainsString('2026', $messages[0]);
    }

    public function testTheMessageNamesTheDay(): void
    {
        $calendar = $this->calendar(['2026'], ['locale' => 'en', 'chrism_mass' => 'HOLY_TUESDAY']);

        self::assertSame(
            ["'The Chrism Mass' is celebrated on Tuesday of Holy Week (March 31st) in the year 2026, instead of Holy Thursday, as set by the calendar."],
            self::chrismMassMessages($calendar)
        );
    }

    public function testHolyThursdayRequestedSaysNothing(): void
    {
        $calendar = $this->calendar(['2026'], ['locale' => 'en', 'chrism_mass' => 'HOLY_THURSDAY']);

        self::assertSame('HOLY_THURSDAY', $calendar['settings']['chrism_mass'] ?? null);
        self::assertSame(['HolyThursChrism', 'HolyThurs'], $calendar['days']['2026-04-02']);
        self::assertSame([], self::chrismMassMessages($calendar));
    }

    public function testADayOutsideHolyWeekIsRejected(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('parameter `chrism_mass`');
        $this->respond(['2026'], ['chrism_mass' => 'HOLY_FRIDAY']);
    }

    public function testALiturgicalYearSaysItOnce(): void
    {
        $calendar = $this->calendar(['2026'], ['locale' => 'en', 'chrism_mass' => 'HOLY_MONDAY', 'year_type' => 'LITURGICAL']);

        self::assertChrismMassBeside($calendar, '2026-03-30', 'MonHolyWeek');
        self::assertCount(1, self::chrismMassMessages($calendar));
    }

    public function testANationalCalendarSetsTheDayForItsDioceses(): void
    {
        $nation = $this->calendar(['nation', 'IT', '2026']);
        self::assertSame('HOLY_TUESDAY', $nation['settings']['chrism_mass'] ?? null);
        self::assertChrismMassBeside($nation, '2026-03-31', 'TueHolyWeek');
        self::assertCount(1, self::chrismMassMessages($nation));

        // The national calendar's setting is the nation's, whatever the request says
        $requested = $this->calendar(['nation', 'IT', '2026'], ['chrism_mass' => 'HOLY_MONDAY']);
        self::assertSame('HOLY_TUESDAY', $requested['settings']['chrism_mass'] ?? null);

        $sora = $this->calendar(['diocese', 'socaap_it', '2026']);
        self::assertSame('HOLY_TUESDAY', $sora['settings']['chrism_mass'] ?? null);
        self::assertChrismMassBeside($sora, '2026-03-31', 'TueHolyWeek');
    }

    public function testADiocesanCalendarOverridesTheNation(): void
    {
        $rome = $this->calendar(['diocese', 'romamo_it', '2026']);
        self::assertSame('HOLY_WEDNESDAY', $rome['settings']['chrism_mass'] ?? null);
        self::assertChrismMassBeside($rome, '2026-04-01', 'WedHolyWeek');
        self::assertCount(1, self::chrismMassMessages($rome));

        $before = $this->calendar(['diocese', 'romamo_it', '2025']);
        self::assertSame('HOLY_MONDAY', $before['settings']['chrism_mass'] ?? null);
        self::assertSame('2025-04-14', substr((string) ( $before['events']['HolyThursChrism']['date'] ?? '' ), 0, 10));

        $agrigento = $this->calendar(['diocese', 'agrige_it', '2026']);
        self::assertSame('HOLY_THURSDAY', $agrigento['settings']['chrism_mass'] ?? null);
        self::assertSame(['HolyThursChrism', 'HolyThurs'], $agrigento['days']['2026-04-02']);
        self::assertSame([], self::chrismMassMessages($agrigento));
    }

    /**
     * A group is calculated with the nation's day; a member keeping another day has its Chrism Mass beside the others.
     */
    public function testAGroupMemberWithAnotherDayHasItsChrismMassBeside(): void
    {
        $group = $this->calendar(['group', 'it-lazio', '2026']);

        self::assertSame('HOLY_TUESDAY', $group['settings']['chrism_mass'] ?? null);
        self::assertChrismMassBeside($group, '2026-03-31', 'TueHolyWeek');
        self::assertContains('romamo_it_HolyThursChrism', $group['days']['2026-04-01']);
        self::assertArrayNotHasKey('socaap_it_HolyThursChrism', $group['events']);
    }

    public function testTheSettingIsValidInJsonAndXml(): void
    {
        foreach ([[['diocese', 'romamo_it', '2026'], []], [['2026'], ['chrism_mass' => 'HOLY_MONDAY']]] as [$path, $query]) {
            $response = $this->respond($path, $query + ['year_type' => 'CIVIL']);
            $body     = json_decode((string) $response->getBody(), false, 512, JSON_THROW_ON_ERROR);
            self::assertInstanceOf(\stdClass::class, $body);
            Schema::import(LitSchema::LITCAL->path() . '#/properties/settings')->in($body->settings);
        }

        $xml = new \DOMDocument();
        self::assertTrue($xml->loadXML((string) $this->respond(['diocese', 'romamo_it', '2026'], ['year_type' => 'CIVIL'], Rite::ROMAN, ReturnTypeParam::XML)->getBody()));
        self::assertTrue($xml->schemaValidate(JsonData::SCHEMAS_FOLDER->path() . '/LiturgicalCalendar.xsd'));
        self::assertSame('HOLY_WEDNESDAY', $xml->getElementsByTagName('ChrismMass')->item(0)?->textContent);
    }

    /**
     * The Ambrosian temporale has no Chrism Mass: the setting is ignored, and not echoed.
     */
    public function testTheAmbrosianRiteIgnoresTheSetting(): void
    {
        $calendar = $this->calendar(['2026'], ['chrism_mass' => 'HOLY_MONDAY'], Rite::AMBROSIAN);

        self::assertArrayNotHasKey('chrism_mass', $calendar['settings']);
        self::assertArrayNotHasKey('HolyThursChrism', $calendar['events']);
    }
}
