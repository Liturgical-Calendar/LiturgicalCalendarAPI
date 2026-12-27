<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\Rite;
use LiturgicalCalendar\Api\Handlers\EventsHandler;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Tests\Support\ShadowProjectRootTrait;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * An Ambrosian diocese's own celebrations keep their bare keys in `/events` (#1313), so a `createNew` row could name
 * a key the comune Ambrosian catalog already holds. `/calendar` skips such a row, with a message; `/events` must skip
 * it too, rather than replace the comune event with the diocese's.
 */
#[CoversClass(EventsHandler::class)]
final class AmbrosianDiocesanEventKeyCollisionTest extends AbstractHandlerTestCase
{
    use ShadowProjectRootTrait;

    private const string DIOCESE_FOLDER = 'jsondata/sourcedata/rite/ambrosian/calendars/dioceses/CH/lugano_ch/';

    private static string $realRoot    = '';
    private static string $fixtureRoot = '';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$realRoot      = Router::$apiFilePath;
        self::$fixtureRoot   = self::createShadowProjectRoot(self::$realRoot, 'litcal-ambrosian-key-collision');
        Router::$apiFilePath = self::$fixtureRoot . DIRECTORY_SEPARATOR;

        // Lugano's own Blessed Manfredo Settala is redeclared under the key of a comune celebration.
        $files = glob(Router::$apiFilePath . self::DIOCESE_FOLDER . '*.json');
        if (!is_array($files) || count($files) !== 1) {
            throw new \RuntimeException('expected one source file for lugano_ch');
        }
        $source = (string) file_get_contents($files[0]);
        file_put_contents($files[0], str_replace('"BeatoManfredoSettala"', '"DedicationDuomo"', $source));
        foreach (['it_IT', 'la_VA'] as $locale) {
            $i18nFile = Router::$apiFilePath . self::DIOCESE_FOLDER . "i18n/$locale.json";
            $i18n     = json_decode((string) file_get_contents($i18nFile), true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($i18n)) {
                throw new \RuntimeException("unreadable $i18nFile");
            }
            $i18n['DedicationDuomo'] = $i18n['BeatoManfredoSettala'];
            file_put_contents($i18nFile, json_encode($i18n, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        }
    }

    public static function tearDownAfterClass(): void
    {
        if ('' !== self::$fixtureRoot) {
            self::removeTree(self::$fixtureRoot);
            self::$fixtureRoot = '';
        }
        Router::$apiFilePath = self::$realRoot;
        parent::tearDownAfterClass();
    }

    protected function tearDown(): void
    {
        // EventsHandler::setLocale() sets the process-wide locale; see EventsHandlerRiteRoutingTest::tearDown().
        setlocale(LC_ALL, 'C');
        parent::tearDown();
    }

    /**
     * @param string[] $pathParts
     * @return array<string, array<string, mixed>>
     */
    private function eventsByKey(array $pathParts, string $uri): array
    {
        $handler  = new EventsHandler($pathParts, Rite::AMBROSIAN);
        $response = $handler->handle($this->requestFor('GET', $uri, ['Accept-Language' => 'it']));
        self::assertSame(200, $response->getStatusCode());
        $body = $this->decodeJsonBody($response);
        self::assertIsArray($body['litcal_events']);
        $byKey = [];
        foreach ($body['litcal_events'] as $event) {
            self::assertIsArray($event);
            self::assertIsString($event['event_key']);
            $byKey[$event['event_key']] = $event;
        }
        return $byKey;
    }

    public function testACreateNewRowWithAComuneKeyLeavesTheComuneEventInPlace(): void
    {
        $comune  = $this->eventsByKey([], '/events/ambrosian');
        $diocese = $this->eventsByKey(['diocese', 'lugano_ch'], '/events/ambrosian/diocese/lugano_ch');

        self::assertArrayHasKey('DedicationDuomo', $comune);
        self::assertArrayHasKey('DedicationDuomo', $diocese);
        self::assertSame($comune['DedicationDuomo']['name'], $diocese['DedicationDuomo']['name']);
        self::assertSame($comune['DedicationDuomo']['grade'], $diocese['DedicationDuomo']['grade']);
        self::assertSame($comune['DedicationDuomo']['month'] ?? null, $diocese['DedicationDuomo']['month'] ?? null);
        self::assertSame($comune['DedicationDuomo']['day'] ?? null, $diocese['DedicationDuomo']['day'] ?? null);
    }
}
