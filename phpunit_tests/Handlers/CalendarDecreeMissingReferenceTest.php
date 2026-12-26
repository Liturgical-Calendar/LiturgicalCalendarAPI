<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use LiturgicalCalendar\Api\Http\Logs\LoggerFactory;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Tests\Support\ShadowProjectRootTrait;
use LiturgicalCalendar\Tests\Support\MessageTexts;

/**
 * A mobile decree whose celebration is relative to one the calendar does not have is reported, not dated: no day can
 * be calculated for it, and reading the day it does not have aborted the calendar (#1207).
 */
final class CalendarDecreeMissingReferenceTest extends AbstractHandlerTestCase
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

        self::$root          = self::createShadowProjectRoot(Router::$apiFilePath, 'litcal-decree-missing-reference');
        Router::$apiFilePath = self::$root . DIRECTORY_SEPARATOR;

        $file    = JsonData::DECREES_FILE->path();
        $decrees = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($decrees)) {
            throw new \RuntimeException("No decrees in {$file}");
        }
        $found = false;
        foreach ($decrees as &$decree) {
            if (is_array($decree) && ( $decree['decree_id'] ?? null ) === 'MaryMotherChurch_Create') {
                $decree['liturgical_event']['strtotime']['event_key'] = 'NoSuchCelebration';
                $found                                                = true;
            }
        }
        unset($decree);
        if (!$found) {
            throw new \RuntimeException('No MaryMotherChurch_Create decree to point elsewhere');
        }
        file_put_contents($file, json_encode($decrees, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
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

    public function testADecreeRelativeToAMissingCelebrationIsReported(): void
    {
        foreach (['CIVIL', 'LITURGICAL'] as $yearType) {
            $handler = new CalendarHandler(['2020']);
            $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
            $response = $handler->handle($this->requestFor('GET', "/calendar/2020?year_type={$yearType}", ['Accept' => 'application/json', 'Accept-Language' => 'en']));
            self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
            $body = $this->decodeJsonBody($response);
            self::assertIsArray($body['messages'] ?? null);
            $reported = array_filter(
                MessageTexts::of($body['messages']),
                static fn (mixed $m): bool => is_string($m) && str_contains($m, 'NoSuchCelebration')
            );
            self::assertNotSame([], $reported, "{$yearType}: no message names the missing celebration");
        }
    }
}
