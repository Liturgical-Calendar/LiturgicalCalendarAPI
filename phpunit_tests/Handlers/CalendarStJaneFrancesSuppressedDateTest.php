<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Enum\LitGrade;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use LiturgicalCalendar\Api\Http\Logs\LoggerFactory;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Tests\Support\ShadowProjectRootTrait;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * St Jane Frances de Chantal moves to 12 August with the 2002 edition, from 22 June 2000 (#1325). In 2001, 12 August is
 * a Sunday, so she is suppressed there; the celebration kept on record for her is on 12 August, not on 12 December.
 *
 * A shadow copy of the project root gives the diocese of Charlottetown (Canada) a row making her its patron, a
 * Solemnity: a patron the calendar has suppressed is restored on the day it was kept on record for.
 */
#[CoversClass(CalendarHandler::class)]
final class CalendarStJaneFrancesSuppressedDateTest extends AbstractHandlerTestCase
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

        self::$root          = self::createShadowProjectRoot(Router::$apiFilePath, 'litcal-jane-frances-suppressed');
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
            'liturgical_event' => ['event_key' => 'StJaneFrancesDeChantal', 'grade' => LitGrade::SOLEMNITY->value],
            'metadata'         => ['action' => 'makePatron', 'since_year' => 1970, 'form_rownum' => 99]
        ];
        file_put_contents($dioceseFile, json_encode($diocese, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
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

    public function testThePatronSuppressedIn2001IsRestoredOnTwelveAugust(): void
    {
        $handler = new CalendarHandler(['diocese', 'charlo_ca', '2001']);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
        $response = $handler->handle(
            $this->requestFor('GET', '/calendar/diocese/charlo_ca/2001?year_type=CIVIL', ['Accept' => 'application/json', 'Accept-Language' => 'en-CA'])
                ->withQueryParams(['year_type' => 'CIVIL'])
        );
        self::assertSame(200, $response->getStatusCode());
        $body = $this->decodeJsonBody($response);
        self::assertIsArray($body['litcal'] ?? null);

        $dates = [];
        foreach ($body['litcal'] as $event) {
            self::assertIsArray($event);
            if ('StJaneFrancesDeChantal' === ( $event['event_key'] ?? null )) {
                self::assertIsString($event['date']);
                $dates[] = substr($event['date'], 0, 10);
            }
        }
        self::assertSame(['2001-08-12'], $dates);
    }
}
