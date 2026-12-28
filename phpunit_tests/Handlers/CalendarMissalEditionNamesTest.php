<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Api\Services\EngineCache\EngineCache;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Italian calendars dated before the First Sunday of Advent 2020 carry the names of the 1983 Italian Missal where they
 * differ from the current wording (#1262); from that day on, and everywhere else, the current names apply.
 */
#[CoversClass(CalendarHandler::class)]
final class CalendarMissalEditionNamesTest extends AbstractHandlerTestCase
{
    private const string MIKI_1983    = 'San Paolo Miki e compagni, martiri';
    private const string MIKI_CURRENT = 'Santi Paolo Miki e compagni, martiri';

    private string $savedApiFilePath;
    private ?string $shadowRoot = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedApiFilePath = Router::$apiFilePath;
        self::purgeEngineCache();
    }

    protected function tearDown(): void
    {
        Router::$apiFilePath = $this->savedApiFilePath;
        if ($this->shadowRoot !== null) {
            self::removeTree($this->shadowRoot);
        }
        // The engine cache lives under the working directory whatever the data root, and its key does not see the
        // shadow tree: a calendar cached from it must not be served to a later test
        self::purgeEngineCache();
        parent::tearDown();
    }

    public function testItalyBefore2020UsesThe1983Name(): void
    {
        self::assertSame(self::MIKI_1983, $this->nameOf('/calendar/nation/IT/2019', ['nation', 'IT', '2019'], 'StsPaulMiki'));
    }

    public function testItalyFromEaster2021UsesTheCurrentName(): void
    {
        self::assertSame(self::MIKI_CURRENT, $this->nameOf('/calendar/nation/IT/2023', ['nation', 'IT', '2023'], 'StsPaulMiki'));
    }

    public function testItalyBeforeEaster2021KeepsThe1983Names(): void
    {
        // 6 February 2021 is before 4 April 2021, the day the 2020 edition became obligatory (#1325)
        self::assertSame(self::MIKI_1983, $this->nameOf('/calendar/nation/IT/2021', ['nation', 'IT', '2021'], 'StsPaulMiki'));
    }

    public function testThe2021CivilYearSwitchesAtEaster(): void
    {
        $events = $this->events('/calendar/nation/IT/2021?year_type=CIVIL', ['nation', 'IT', '2021']);
        // 6 February 2021, before the switch
        self::assertSame(self::MIKI_1983, self::nameIn($events, 'StsPaulMiki', 2021));
        // 3 December 2021, after it
        self::assertSame('San Francesco Saverio, presbitero', self::nameIn($events, 'StFrancisXavier', 2021));
    }

    public function testLiturgicalYear2021SwitchesAtEaster2021(): void
    {
        $events = $this->events('/calendar/nation/IT/2021?year_type=LITURGICAL', ['nation', 'IT', '2021']);
        self::assertSame('San Francesco Saverio, sacerdote', self::nameIn($events, 'StFrancisXavier', 2020));
        self::assertSame(self::MIKI_1983, self::nameIn($events, 'StsPaulMiki', 2021));
    }

    public function testLiturgicalYear2020UsesThe1983NamesBeforeAdvent2020(): void
    {
        $events = $this->events('/calendar/nation/IT/2020?year_type=LITURGICAL', ['nation', 'IT', '2020']);
        self::assertSame('San Francesco Saverio, sacerdote', self::nameIn($events, 'StFrancisXavier', 2019));
        self::assertSame(self::MIKI_1983, self::nameIn($events, 'StsPaulMiki', 2020));
    }

    public function testDioceseOfItalyFollowsTheNation(): void
    {
        self::assertSame(self::MIKI_1983, $this->nameOf('/calendar/diocese/romamo_it/2019', ['diocese', 'romamo_it', '2019'], 'StsPaulMiki'));
        self::assertSame(self::MIKI_1983, $this->nameOf('/calendar/diocese/romamo_it/2021', ['diocese', 'romamo_it', '2021'], 'StsPaulMiki'));
    }

    public function testGeneralCalendarInItalianIsUnchanged(): void
    {
        self::assertSame(self::MIKI_CURRENT, $this->nameOf('/calendar/2019', ['2019'], 'StsPaulMiki', ['Accept-Language' => 'it']));
    }

    public function testNationWithoutOverridesIsUnchanged(): void
    {
        self::assertSame(
            $this->nameOf('/calendar/nation/US/2021', ['nation', 'US', '2021'], 'StIgnatiusLoyola'),
            $this->nameOf('/calendar/nation/US/2019', ['nation', 'US', '2019'], 'StIgnatiusLoyola')
        );
    }

    public function testDecreeStillWins(): void
    {
        // St Teresa of Jesus is declared a Doctor by decree (1970); an override of hers must not undo the decree's name
        $this->useOverrides(['StTeresaJesus' => 'PROVA Teresa 1983', 'StJohnBosco' => 'PROVA Bosco 1983']);
        $events = $this->events('/calendar/nation/IT/2019', ['nation', 'IT', '2019']);
        self::assertSame('PROVA Bosco 1983', self::nameIn($events, 'StJohnBosco', 2019), 'the shadow overrides must be read');
        self::assertStringContainsString('dottore della Chiesa', self::nameIn($events, 'StTeresaJesus', 2019));
    }

    /**
     * In 2016 the Annunciation fell in Holy Week and was kept on Monday 4 April (#1309): a cut-off between 25 March and
     * 4 April must give the celebration the name in force on 4 April.
     */
    public function testACutOffBeforeTheTransferredDateGivesTheLaterName(): void
    {
        $current = $this->nameOf('/calendar/nation/IT/2016', ['nation', 'IT', '2016'], 'Annunciation');
        $this->useOverrides(['Annunciation' => ['name' => 'PROVA Annunciazione 1983', 'until' => '2016-03-30']]);
        // the cache key does not see the shadow tree, so the calendar read above must not be served again
        self::purgeEngineCache();
        $events = $this->events('/calendar/nation/IT/2016', ['nation', 'IT', '2016']);
        self::assertSame('2016-04-04', substr(self::dateOf($events, 'Annunciation', 2016), 0, 10), 'the Annunciation must be transferred');
        self::assertSame($current, self::nameIn($events, 'Annunciation', 2016));
    }

    public function testACutOffAfterTheTransferredDateKeepsTheEarlierName(): void
    {
        $this->useOverrides(['Annunciation' => ['name' => 'PROVA Annunciazione 1983', 'until' => '2016-04-10']]);
        $events = $this->events('/calendar/nation/IT/2016', ['nation', 'IT', '2016']);
        self::assertSame('PROVA Annunciazione 1983', self::nameIn($events, 'Annunciation', 2016));
    }

    public function testAGroupMembersPatronalCelebrationTakesTheSettledName(): void
    {
        $current = $this->nameOf('/calendar/nation/IT/2016', ['nation', 'IT', '2016'], 'Annunciation');
        $this->useOverrides(['Annunciation' => ['name' => 'PROVA Annunciazione 1983', 'until' => '2016-03-30']], $this->soraPatronOfTheAnnunciation());
        self::purgeEngineCache();
        $events = $this->events('/calendar/group/it-lazio/2016', ['group', 'it-lazio', '2016']);
        self::assertSame('2016-04-04', substr(self::dateOf($events, 'socaap_it_Annunciation', 2016), 0, 10), 'the patronal celebration must be beside the transferred one');
        self::assertSame($current, self::nameIn($events, 'Annunciation', 2016));
        self::assertStringEndsWith('] ' . $current, self::nameIn($events, 'socaap_it_Annunciation', 2016));
    }

    public function testAGroupMembersPatronalCelebrationKeepsAnOverrideStillInForce(): void
    {
        $this->useOverrides(['Annunciation' => ['name' => 'PROVA Annunciazione 1983', 'until' => '2016-04-10']], $this->soraPatronOfTheAnnunciation());
        self::purgeEngineCache();
        $events = $this->events('/calendar/group/it-lazio/2016', ['group', 'it-lazio', '2016']);
        self::assertStringEndsWith('] PROVA Annunciazione 1983', self::nameIn($events, 'socaap_it_Annunciation', 2016));
    }

    /**
     * Points the API at a copy of its tree, made of symbolic links, whose IT_1983 name overrides are the given ones.
     *
     * @param array<string,string|array{name:string,until:string}> $overrides
     * @param array<string,string> $files more files of the copy, by their path from the root, with their content
     */
    private function useOverrides(array $overrides, array $files = []): void
    {
        $real             = rtrim($this->savedApiFilePath, DIRECTORY_SEPARATOR);
        $this->shadowRoot = sys_get_temp_dir() . '/litcal-edition-names-' . bin2hex(random_bytes(4));
        $overridesFile    = JsonData::MISSAL_EDITIONS_FOLDER->value . '/IT_1983/name_overrides/it_IT.json';
        $files            = [$overridesFile => (string) json_encode($overrides, JSON_UNESCAPED_UNICODE)] + $files;
        foreach ($files as $path => $content) {
            $parts = explode('/', $path);
            // each folder on the way down to the file is a real one holding links to its other entries
            for ($depth = 0; $depth < count($parts); $depth++) {
                $relative = implode('/', array_slice($parts, 0, $depth));
                $source   = $relative === '' ? $real : $real . '/' . $relative;
                $target   = $relative === '' ? $this->shadowRoot : $this->shadowRoot . '/' . $relative;
                if (is_link($target)) {
                    unlink($target);
                }
                if (is_dir($target)) {
                    continue;
                }
                mkdir($target, 0777, true);
                foreach (is_dir($source) ? scandir($source) ?: [] : [] as $entry) {
                    if (in_array($entry, ['.', '..', EngineCache::DIRECTORY], true)) {
                        continue;
                    }
                    symlink($source . '/' . $entry, $target . '/' . $entry);
                }
            }
            $file = $this->shadowRoot . '/' . $path;
            if (is_link($file)) {
                unlink($file);
            }
            file_put_contents($file, $content);
        }
        Router::$apiFilePath = $this->shadowRoot . DIRECTORY_SEPARATOR;
    }

    /**
     * Sora's calendar with one more row, which makes the Annunciation its patronal celebration without a name of its own.
     *
     * @return array<string,string>
     */
    private function soraPatronOfTheAnnunciation(): array
    {
        $path     = strtr(JsonData::DIOCESAN_CALENDAR_FILE->path(), [
            Router::$apiFilePath => '',
            '{nation}'           => 'IT',
            '{diocese}'          => 'socaap_it',
            '{diocese_name}'     => 'Diocesi di Sora - Cassino - Aquino - Pontecorvo',
        ]);
        $calendar = json_decode((string) file_get_contents($this->savedApiFilePath . $path), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($calendar);
        self::assertIsArray($calendar['litcal']);
        $calendar['litcal'][] = [
            'liturgical_event' => ['event_key' => 'Annunciation', 'grade' => 6],
            'metadata'         => ['action' => 'makePatron', 'since_year' => 1970, 'form_rownum' => count($calendar['litcal'])],
        ];
        return [$path => (string) json_encode($calendar, JSON_UNESCAPED_UNICODE)];
    }

    private static function purgeEngineCache(): void
    {
        foreach (glob(EngineCache::DIRECTORY . '/v*/[0-9a-f]*.json') ?: [] as $cached) {
            unlink($cached);
        }
    }

    private static function removeTree(string $dir): void
    {
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            if (is_link($path) || is_file($path)) {
                unlink($path);
            } else {
                self::removeTree($path);
            }
        }
        rmdir($dir);
    }

    /**
     * @param list<string> $pathParams
     * @param array<string,string> $headers
     * @return list<array<string,mixed>>
     */
    private function events(string $uri, array $pathParams, array $headers = []): array
    {
        $handler = new CalendarHandler($pathParams);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON, ReturnTypeParam::YAML, ReturnTypeParam::XML, ReturnTypeParam::ICS]);
        $response = $handler->handle($this->requestFor('GET', $uri, ['Accept' => 'application/json'] + $headers));
        self::assertSame(200, $response->getStatusCode(), $uri);
        /** @var list<array<string,mixed>> $litcal */
        $litcal = $this->decodeJsonBody($response)['litcal'];
        return $litcal;
    }

    /**
     * @param list<string> $pathParams
     * @param array<string,string> $headers
     */
    private function nameOf(string $uri, array $pathParams, string $eventKey, array $headers = []): string
    {
        $events = $this->events($uri, $pathParams, $headers);
        return self::nameIn($events, $eventKey, (int) end($pathParams));
    }

    /**
     * @param list<array<string,mixed>> $events
     */
    private static function nameIn(array $events, string $eventKey, int $year): string
    {
        foreach ($events as $event) {
            if ($event['event_key'] === $eventKey && is_string($event['date']) && str_starts_with($event['date'], (string) $year)) {
                self::assertIsString($event['name']);
                return $event['name'];
            }
        }
        self::fail("No {$eventKey} in {$year}");
    }

    /**
     * @param list<array<string,mixed>> $events
     */
    private static function dateOf(array $events, string $eventKey, int $year): string
    {
        foreach ($events as $event) {
            if ($event['event_key'] === $eventKey && is_string($event['date']) && str_starts_with($event['date'], (string) $year)) {
                return $event['date'];
            }
        }
        self::fail("No {$eventKey} in {$year}");
    }
}
